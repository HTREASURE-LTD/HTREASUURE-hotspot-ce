<?php

namespace App\Network;

/**
 * Live CoovaChilli sessions and changing a session's speed, through
 * `sudo chilli_query` (allowed by the sudoers file setup-lab.sh writes).
 *
 * `chilli_query update` replaces ALL of a session's limits, so a speed change
 * always sends the session's time, idle and data limits back as they are
 * (otherwise the customer would get unlimited time or data).
 */
class ChilliControl
{
    public const CHILLI_QUERY = '/usr/sbin/chilli_query';
    /** chilli.conf definteriminterval: accounting updates once a minute */
    public const INTERIM_INTERVAL = 60;

    /**
     * Test hook: replaces running chilli_query. Receives the arguments, returns
     * [exit code, stdout].
     *
     * @var null|callable(array<string>): array{0: int, 1: string}
     */
    public static $runner = null;

    /**
     * Logged-in sessions
     *
     * @return list<array{ip: string, mac: string, sessionId: string, username: string, bytes: int,
     *   sessionTimeout: int, idleTimeout: int, maxTotalOctets: int, maxInputOctets: int, maxOutputOctets: int}>|null
     *   null when chilli_query failed
     */
    public function sessions(): ?array
    {
        [$code, $out] = $this->run(['-json', 'list']);
        $data = 0 === $code ? json_decode($out, true) : null;
        if (!is_array($data) || !is_array($data['sessions'] ?? null)) {
            return null;
        }
        $sessions = [];
        foreach ($data['sessions'] as $s) {
            $session = $s['session'] ?? null;
            $acct = $s['accounting'] ?? [];
            $ip = (string) ($s['ipAddress'] ?? '');
            if (1 !== (int) ($s['clientState'] ?? 0) || !is_array($session) || false === filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                continue;
            }
            $sessions[] = [
                'ip'              => $ip,
                'mac'             => strtoupper((string) ($s['macAddress'] ?? '')),
                'sessionId'       => (string) ($session['sessionId'] ?? ''),
                'username'        => (string) ($session['userName'] ?? ''),
                'bytes'           => (int) ($acct['inputOctets'] ?? 0) + (int) ($acct['outputOctets'] ?? 0)
                    + ((int) ($acct['inputGigawords'] ?? 0) + (int) ($acct['outputGigawords'] ?? 0)) * 4294967296,
                'sessionTimeout'  => (int) ($session['sessionTimeout'] ?? 0),
                'idleTimeout'     => (int) ($session['idleTimeout'] ?? 0),
                'maxTotalOctets'  => (int) ($session['maxTotalOctets'] ?? 0),
                'maxInputOctets'  => (int) ($session['maxInputOctets'] ?? 0),
                'maxOutputOctets' => (int) ($session['maxOutputOctets'] ?? 0),
            ];
        }

        return $sessions;
    }

    /**
     * Set a session's speed (bits per second; 0 = no limit), keeping its other limits
     */
    public function setBandwidth(array $session, int $downBps, int $upBps): bool
    {
        $args = ['update', 'ip', $session['ip'],
            'sessiontimeout', (string) max(0, $session['sessionTimeout']),
            'idletimeout', (string) max(0, $session['idleTimeout']),
            'interiminterval', (string) self::INTERIM_INTERVAL,
            'maxbwdown', (string) max(0, $downBps),
            'maxbwup', (string) max(0, $upBps),
        ];
        foreach (['maxTotalOctets' => 'maxoctets', 'maxInputOctets' => 'maxinputoctets', 'maxOutputOctets' => 'maxoutputoctets'] as $key => $arg) {
            if ($session[$key] > 0) {
                array_push($args, $arg, (string) $session[$key]);
            }
        }
        [$code] = $this->run($args);

        return 0 === $code;
    }

    /**
     * @param string[] $args
     *
     * @return array{0: int, 1: string}
     */
    private function run(array $args): array
    {
        if (null !== self::$runner) {
            return (self::$runner)($args);
        }
        $process = proc_open(array_merge(['sudo', '-n', self::CHILLI_QUERY], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return [127, ''];
        }
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out];
    }
}
