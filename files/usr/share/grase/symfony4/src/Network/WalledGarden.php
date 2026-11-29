<?php

namespace App\Network;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * The walled garden: sites hotspot customers can open before they log in.
 *
 * Saved in the database (Setting::WALLED_GARDEN) and applied to CoovaChilli by
 * /usr/local/sbin/ht-hotspot-walled-garden through sudo. CoovaChilli picks up
 * new sites on a reload, without logging anyone out; it only forgets a removed
 * site when it restarts, which logs everyone out, so that is a separate step.
 */
class WalledGarden
{
    /** CoovaChilli's default build takes 32 domains in all; 3 are the payment providers' */
    public const MAX_ENTRIES = 25;
    public const HELPER = '/usr/local/sbin/ht-hotspot-walled-garden';

    /**
     * Test hook: replaces running the helper. Receives the helper's arguments and
     * stdin; returns [exit code, output].
     *
     * @var null|callable(array<string>, string): array{0: int, 1: string}
     */
    public static $runner = null;

    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    /**
     * The sites added by the admin
     *
     * @return string[]
     */
    public function entries(): array
    {
        $value = $this->settings->getSettingValue(Setting::WALLED_GARDEN);

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * Sites that are always reachable (set up by setup-lab.sh), shown for information
     *
     * @return array<string, string> entry => what it is for (translation key)
     */
    public function builtIn(): array
    {
        return [
            'paystack.com'    => 'walled_garden.builtin.payments',
            'paystack.co'     => 'walled_garden.builtin.payments',
            'flutterwave.com' => 'walled_garden.builtin.payments',
        ];
    }

    public function restartPending(): bool
    {
        return (bool) $this->settings->getSettingValue(Setting::WALLED_GARDEN_RESTART_PENDING);
    }

    /**
     * Turn what an admin typed (a URL, "*.example.com", "Example.com") into an
     * entry: a domain, an IPv4 address or an IPv4 network. Null when it is none.
     */
    public static function normalise(string $input): ?string
    {
        $entry = strtolower(trim($input));
        $entry = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $entry); // scheme
        $entry = preg_replace('#[/?\#].*$#', '', $entry) ?? '';         // path, query
        $entry = preg_replace('#^[^@]*@#', '', $entry) ?? '';           // user@
        if (1 === preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#', trim($input), $m)) {
            $entry = $m[1] . '/' . $m[2];                                  // keep a CIDR's prefix
        } else {
            $entry = preg_replace('#:\d+$#', '', $entry) ?? '';            // port
        }
        $entry = preg_replace('#^\*?\.#', '', $entry) ?? '';               // *.example.com, .example.com
        $entry = rtrim($entry, '.');

        if (1 === preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})(?:/(\d{1,2}))?$#', $entry, $m)) {
            if (false === filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return null;
            }
            if (isset($m[2]) && ((int) $m[2] < 8 || (int) $m[2] > 32)) {
                return null;
            }

            return $entry;
        }
        if (strlen($entry) <= 253
            && 1 === preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $entry)) {
            return $entry;
        }

        return null;
    }

    /**
     * @return array{ok: bool, error?: string, entry?: string}
     */
    public function add(string $input): array
    {
        $entry = self::normalise($input);
        if (null === $entry) {
            return ['ok' => false, 'error' => 'walled_garden.error.invalid'];
        }
        $entries = $this->entries();
        if (in_array($entry, $entries, true) || array_key_exists($entry, $this->builtIn())) {
            return ['ok' => false, 'error' => 'walled_garden.error.duplicate', 'entry' => $entry];
        }
        $entries[] = $entry;
        // The settings table holds at most 2000 characters per value
        if (count($entries) > self::MAX_ENTRIES || strlen((string) json_encode($entries)) > 1990) {
            return ['ok' => false, 'error' => 'walled_garden.error.full'];
        }
        if (!$this->apply($entries)) {
            return ['ok' => false, 'error' => 'walled_garden.error.apply', 'entry' => $entry];
        }
        $this->save($entries, $this->restartPending());
        $this->auditLogger->info('walled_garden.added', ['entry' => $entry]);

        return ['ok' => true, 'entry' => $entry];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function remove(string $entry): array
    {
        $entries = $this->entries();
        if (!in_array($entry, $entries, true)) {
            return ['ok' => false, 'error' => 'walled_garden.error.missing'];
        }
        $entries = array_values(array_filter($entries, static fn (string $e) => $e !== $entry));
        if (!$this->apply($entries)) {
            return ['ok' => false, 'error' => 'walled_garden.error.apply'];
        }
        // CoovaChilli keeps the addresses it already learnt until it restarts
        $this->save($entries, true);
        $this->auditLogger->info('walled_garden.removed', ['entry' => $entry]);

        return ['ok' => true];
    }

    /**
     * Restart CoovaChilli so removed sites stop working (logs everyone out)
     */
    public function restartGateway(): bool
    {
        [$code] = $this->run(['restart'], '');
        if (0 !== $code) {
            return false;
        }
        $this->save($this->entries(), false);
        $this->auditLogger->info('walled_garden.restarted', []);

        return true;
    }

    /**
     * @param string[] $entries
     */
    private function apply(array $entries): bool
    {
        [$code] = $this->run(['set'], implode("\n", $entries) . "\n");

        return 0 === $code;
    }

    /**
     * @param string[] $entries
     */
    private function save(array $entries, bool $restartPending): void
    {
        $this->settings->setSettingValue(Setting::WALLED_GARDEN, array_values($entries));
        $this->settings->setSettingValue(Setting::WALLED_GARDEN_RESTART_PENDING, $restartPending);
        $this->em->flush();
    }

    /**
     * @param string[] $args
     *
     * @return array{0: int, 1: string}
     */
    private function run(array $args, string $stdin): array
    {
        if (null !== self::$runner) {
            return (self::$runner)($args, $stdin);
        }
        $process = proc_open(
            array_merge(['sudo', '-n', self::HELPER], $args),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            return [127, 'could not start ' . self::HELPER];
        }
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), (string) $output];
    }
}
