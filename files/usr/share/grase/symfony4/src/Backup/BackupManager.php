<?php

namespace App\Backup;

/**
 * The machine's backups (nightly, and those upgrade.sh makes first), through
 * /usr/local/sbin/ht-hotspot-backup-admin run with sudo: backups are root-only.
 */
class BackupManager
{
    public const HELPER = '/usr/local/sbin/ht-hotspot-backup-admin';
    public const KINDS = ['nightly', 'upgrade'];

    /**
     * Test hook: replaces running the helper. Receives the arguments, returns
     * [exit code, stdout, stderr].
     *
     * @var null|callable(array<string>): array{0: int, 1: string, 2: string}
     */
    public static $runner = null;

    public static function validName(string $name): bool
    {
        return 1 === preg_match('/^20\d{6}-\d{6}$/', $name);
    }

    /**
     * @return list<array{kind: string, name: string, bytes: int, restorable: bool, time: \DateTimeImmutable}>|null null when the helper failed
     */
    public function list(): ?array
    {
        [$code, $out] = $this->run(['list']);
        if (0 !== $code) {
            return null;
        }
        $backups = [];
        foreach (preg_split('/\R/', trim($out)) ?: [] as $line) {
            if (1 !== preg_match('/^(nightly|upgrade) (20\d{6}-\d{6}) (\d+) ([01])$/', $line, $m)) {
                continue;
            }
            $time = \DateTimeImmutable::createFromFormat('!Ymd-His', $m[2]);
            if (false === $time) {
                continue;
            }
            $backups[] = ['kind' => $m[1], 'name' => $m[2], 'bytes' => (int) $m[3], 'restorable' => '1' === $m[4], 'time' => $time];
        }

        return $backups;
    }

    /**
     * Make a backup now
     *
     * @return string|null null when done, otherwise why not
     */
    public function backupNow(): ?string
    {
        [$code, , $err] = $this->run(['run']);
        if (0 === $code) {
            return null;
        }
        $err = trim(str_replace('ht-hotspot-backup: ', '', $err));

        return '' !== $err ? mb_substr($err, 0, 300) : 'exit code ' . $code;
    }

    /**
     * Stream the backup as a tar archive to $output
     *
     * @param resource $output
     */
    public function download(string $kind, string $name, $output): bool
    {
        if (!in_array($kind, self::KINDS, true) || !self::validName($name)) {
            return false;
        }
        if (null !== self::$runner) {
            [$code, $out] = (self::$runner)(['download', $kind, $name]);
            fwrite($output, $out);

            return 0 === $code;
        }
        // stderr is not needed (the helper only fails on a bad name, checked already)
        $process = proc_open(['sudo', '-n', self::HELPER, 'download', $kind, $name], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) {
            return false;
        }
        // Copy in chunks: a backup can be large, and php://output is not a file descriptor
        while (!feof($pipes[1])) {
            $chunk = fread($pipes[1], 65536);
            if (false === $chunk) {
                break;
            }
            fwrite($output, $chunk);
            if (function_exists('flush')) {
                flush();
            }
        }
        fclose($pipes[1]);

        return 0 === proc_close($process);
    }

    /**
     * @param string[] $args
     *
     * @return array{0: int, 1: string, 2: string}
     */
    private function run(array $args): array
    {
        if (null !== self::$runner) {
            return (self::$runner)($args);
        }
        $process = proc_open(array_merge(['sudo', '-n', self::HELPER], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return [127, '', 'could not start ' . self::HELPER];
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), (string) $out, (string) $err];
    }
}
