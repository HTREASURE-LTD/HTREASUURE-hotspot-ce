<?php

namespace App\Network;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Blocked sites: domains (and their subdomains) hotspot customers cannot open.
 *
 * Kept in the blocked_site table and applied to the hotspot DNS (dnsmasq,
 * ht-hotspot-dns) by /usr/local/sbin/ht-hotspot-blocklist through sudo: a
 * blocked name resolves to the gateway, which shows a "blocked" page for plain
 * HTTP sites (HTTPS sites cannot show it and simply fail to open).
 */
class BlockedSites
{
    public const MAX_ENTRIES = 2000;
    public const HELPER = '/usr/local/sbin/ht-hotspot-blocklist';

    /**
     * Ready-made lists. Adult and malware sites are already filtered by the
     * default DNS servers (Cloudflare for Families, 1.1.1.3 / 1.0.0.3).
     */
    public const PRESETS = [
        'betting' => [
            'bet9ja.com', 'sportybet.com', 'betking.com', 'nairabet.com', '1xbet.com', 'msport.com',
            'betway.com.ng', 'merrybet.com', 'accessbet.com', 'bangbet.com',
        ],
        'video' => [
            'youtube.com', 'googlevideo.com', 'ytimg.com', 'netflix.com', 'nflxvideo.net', 'tiktok.com',
            'tiktokv.com', 'tiktokcdn.com', 'primevideo.com', 'showmax.com',
        ],
        'updates' => [
            'windowsupdate.com', 'update.microsoft.com', 'delivery.mp.microsoft.com',
            'swcdn.apple.com', 'swdist.apple.com', 'mesu.apple.com', 'updates.cdn-apple.com',
        ],
    ];

    /** Never blocked: paid access must keep working */
    private const PROTECTED = ['paystack.com', 'paystack.co', 'flutterwave.com'];

    /**
     * Test hook: replaces running the helper. Receives its arguments and stdin;
     * returns [exit code, output].
     *
     * @var null|callable(array<string>, string): array{0: int, 1: string}
     */
    public static $runner = null;

    public function __construct(
        private readonly Connection $db,
        private readonly WalledGarden $garden,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    /**
     * @return array<int, array{domain: string, category: ?string, created_at: string, created_by: ?string}>
     */
    public function all(?string $search = null): array
    {
        if (null !== $search && '' !== trim($search)) {
            return $this->db->fetchAllAssociative(
                'SELECT domain, category, created_at, created_by FROM blocked_site WHERE domain LIKE ? ORDER BY domain',
                ['%' . addcslashes(strtolower(trim($search)), '%_\\') . '%']
            );
        }

        return $this->db->fetchAllAssociative('SELECT domain, category, created_at, created_by FROM blocked_site ORDER BY domain');
    }

    public function count(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM blocked_site');
    }

    /**
     * @return array<string, int> category => how many of its domains are blocked
     */
    public function presetCounts(): array
    {
        $blocked = array_flip($this->db->fetchFirstColumn('SELECT domain FROM blocked_site'));
        $counts = [];
        foreach (self::PRESETS as $key => $domains) {
            $counts[$key] = count(array_filter($domains, static fn (string $d) => isset($blocked[$d])));
        }

        return $counts;
    }

    /**
     * A domain only (no IPs): what an admin typed, cleaned up, or null
     */
    public static function normalise(string $input): ?string
    {
        $entry = WalledGarden::normalise($input);

        return null !== $entry && 1 !== preg_match('#^[0-9./]+$#', $entry) ? $entry : null;
    }

    private function isProtected(string $domain): bool
    {
        $protected = array_merge(self::PROTECTED, $this->garden->entries());
        foreach ($protected as $p) {
            // Blocking a protected site, one of its subdomains, or a parent of it
            if ($domain === $p || str_ends_with($domain, '.' . $p) || str_ends_with($p, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Add one or more domains (one per line, or a preset's list)
     *
     * @param string[] $inputs
     *
     * @return array{ok: bool, added: string[], invalid: string[], protected: string[], duplicate: string[], error?: string}
     */
    public function add(array $inputs, ?string $category, ?string $by): array
    {
        $result = ['ok' => true, 'added' => [], 'invalid' => [], 'protected' => [], 'duplicate' => []];
        $existing = array_flip($this->db->fetchFirstColumn('SELECT domain FROM blocked_site'));
        $new = [];
        foreach ($inputs as $input) {
            if ('' === trim($input)) {
                continue;
            }
            $domain = self::normalise($input);
            if (null === $domain) {
                $result['invalid'][] = mb_substr(trim($input), 0, 80);
            } elseif ($this->isProtected($domain)) {
                $result['protected'][] = $domain;
            } elseif (isset($existing[$domain]) || isset($new[$domain])) {
                $result['duplicate'][] = $domain;
            } else {
                $new[$domain] = true;
            }
        }
        if ([] === $new) {
            return $result;
        }
        if (count($existing) + count($new) > self::MAX_ENTRIES) {
            return ['error' => 'blocked_sites.error.full', 'ok' => false] + $result;
        }
        $all = array_merge(array_keys($existing), array_keys($new));
        if (!$this->apply($all)) {
            return ['error' => 'blocked_sites.error.apply', 'ok' => false] + $result;
        }
        $now = date('Y-m-d H:i:s');
        foreach (array_keys($new) as $domain) {
            $this->db->insert('blocked_site', ['domain' => $domain, 'category' => $category, 'created_at' => $now, 'created_by' => $by]);
        }
        $result['added'] = array_keys($new);
        $this->auditLogger->info('blocked_sites.added_audit', ['count' => count($new), 'domains' => implode(', ', array_slice($result['added'], 0, 20))]);

        return $result;
    }

    /**
     * @param string[] $domains
     *
     * @return array{ok: bool, removed: int, error?: string}
     */
    public function remove(array $domains): array
    {
        $existing = $this->db->fetchFirstColumn('SELECT domain FROM blocked_site');
        $remove = array_values(array_intersect($existing, $domains));
        if ([] === $remove) {
            return ['ok' => true, 'removed' => 0];
        }
        if (!$this->apply(array_values(array_diff($existing, $remove)))) {
            return ['ok' => false, 'removed' => 0, 'error' => 'blocked_sites.error.apply'];
        }
        $this->db->executeStatement('DELETE FROM blocked_site WHERE domain IN (?)', [$remove], [\Doctrine\DBAL\ArrayParameterType::STRING]);
        $this->auditLogger->info('blocked_sites.removed_audit', ['count' => count($remove), 'domains' => implode(', ', array_slice($remove, 0, 20))]);

        return ['ok' => true, 'removed' => count($remove)];
    }

    /**
     * @param string[] $domains
     */
    private function apply(array $domains): bool
    {
        sort($domains);
        [$code] = $this->run(['set'], [] === $domains ? '' : implode("\n", $domains) . "\n");

        return 0 === $code;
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
