<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * Extracts the candidates of many files in several worker processes (`php worker.php`, started with proc_open and an
 * argument array: nothing is ever passed through a shell). Returns null when processes cannot be used; the caller then
 * extracts in-process. Jobs of a failed worker are returned so the caller can redo them.
 */
final class ParallelExtract
{
    public const MAX_WORKERS = 8;

    /** @var int|null */
    private static $cpus;
    /** @var list<array{0:int,1:int,2:float}> per worker of the last run: jobs, bytes, seconds until its output ended (profiling) */
    public static $lastStats = [];

    public static function cpuCount(): int
    {
        if (self::$cpus !== null) {
            return self::$cpus;
        }
        $n = 0;
        $env = getenv('NUMBER_OF_PROCESSORS');
        if (is_string($env) && ctype_digit($env)) {
            $n = (int) $env;
        }
        if ($n < 1 && is_readable('/proc/cpuinfo')) {
            $info = (string) @file_get_contents('/proc/cpuinfo');
            $n = preg_match_all('/^processor\s*:/m', $info);
        }
        if ($n < 1 && DIRECTORY_SEPARATOR === '/' && PHP_OS_FAMILY !== 'Linux') {
            $n = (int) trim(self::capture(['sysctl', '-n', 'hw.ncpu']));
            if ($n < 1) {
                $n = (int) trim(self::capture(['getconf', '_NPROCESSORS_ONLN']));
            }
        }
        if ($n < 1) {
            $n = (int) trim(self::capture(['nproc']));
        }
        if ($n < 1) {
            $n = 1;
        }
        // container CPU limits (cgroup v2, then v1)
        $quota = null;
        $max = @file_get_contents('/sys/fs/cgroup/cpu.max');
        if (is_string($max) && preg_match('/^(\d+)\s+(\d+)/', $max, $m) === 1 && (int) $m[2] > 0) {
            $quota = (int) ceil((int) $m[1] / (int) $m[2]);
        } else {
            $q = @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_quota_us');
            $pd = @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_period_us');
            if (is_string($q) && is_string($pd) && (int) $q > 0 && (int) $pd > 0) {
                $quota = (int) ceil((int) $q / (int) $pd);
            }
        }
        if ($quota !== null && $quota >= 1) {
            $n = min($n, $quota);
        }

        return self::$cpus = max(1, $n);
    }

    /** @param list<string> $cmd */
    private static function capture(array $cmd): string
    {
        if (!function_exists('proc_open')) {
            return '';
        }
        $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) {
            return '';
        }
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($p);

        return $out;
    }

    private static function phpBinary(): ?string
    {
        if (PHP_SAPI === 'cli' && PHP_BINARY !== '' && is_executable(PHP_BINARY)) {
            return PHP_BINARY;
        }
        foreach (['php', 'php-cli'] as $name) {
            $f = PHP_BINDIR . '/' . $name;
            if (is_file($f) && is_executable($f)) {
                return $f;
            }
        }

        return null;
    }

    public static function available(): bool
    {
        return function_exists('proc_open') && self::phpBinary() !== null && is_file(__DIR__ . '/worker.php');
    }

    /**
     * @param list<array{0:string,1:string,2:bool,3:string,4:string,5:int}> $jobs path, ext, css vars, cache key, signature, size
     * @param array<string,bool>                                           $union candidates are added here
     *
     * @return list<array{0:string,1:string,2:bool,3:string,4:string,5:int}>|null jobs that still have to be done in-process, null if nothing ran
     */
    public static function run(array $jobs, ?string $cacheDir, int $workers, int $maxFileSize, array &$union): ?array
    {
        $php = self::phpBinary();
        if ($php === null || !function_exists('proc_open') || $workers < 2 || count($jobs) < 2) {
            return null;
        }
        $workers = min($workers, self::MAX_WORKERS, count($jobs));

        // Chunks of similar cost, biggest files first; workers pull the next chunk when they finish one.
        usort($jobs, static function (array $a, array $b): int {
            return $b[5] <=> $a[5];
        });
        $total = 0;
        foreach ($jobs as $j) {
            $total += $j[5] + 3000;
        }
        $target = max(60000, intdiv($total, $workers * 12));
        $chunks = [];
        $cur = [];
        $curBytes = 0;
        $curPath = 0;
        foreach ($jobs as $j) {
            $cur[] = $j;
            $curBytes += $j[5] + 3000;
            $curPath += strlen($j[0]) * 2 + 64;
            if ($curBytes >= $target || count($cur) >= 100 || $curPath > 24000) {
                $curPath = 0;
                $chunks[] = $cur;
                $cur = [];
                $curBytes = 0;
            }
        }
        if ($cur) {
            $chunks[] = $cur;
        }
        $encode = static function (array $chunk): string {
            $rows = [];
            foreach ($chunk as $j) {
                $rows[] = [$j[0], $j[1], $j[2], $j[4]];
            }

            return (string) json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        };

        $cmd = [$php, '-n', '-d', 'memory_limit=1024M', '-d', 'display_errors=0', __DIR__ . '/worker.php', $cacheDir ?? '', (string) $maxFileSize];
        $t0 = microtime(true);
        $procs = [];
        for ($i = 0; $i < $workers; $i++) {
            $pipes = [];
            $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($proc)) {
                break;
            }
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $procs[$i] = ['proc' => $proc, 'in' => $pipes[0], 'out' => $pipes[1], 'err' => $pipes[2], 'buf' => '',
                'sent' => [], 'acked' => 0, 'closed' => false, 'bad' => false, 'eof' => false, 'done' => 0.0];
        }
        if (!$procs) {
            return null;
        }
        self::$lastStats = ['spawn' => round(microtime(true) - $t0, 3)];

        $next = 0;
        $nChunks = count($chunks);
        // prime every worker with two chunks so it never idles waiting for the parent
        $send = static function (array &$p) use (&$next, $nChunks, $chunks, $encode): void {
            if ($p['closed']) {
                return;
            }
            if ($next < $nChunks) {
                $idx = $next++;
                $p['sent'][] = $idx;
                $line = $encode($chunks[$idx]);
                // chunk lines are small (< pipe buffer); a failed write marks the worker as bad
                if (@fwrite($p['in'], $line) === false) {
                    $p['bad'] = true;
                }
            }
            if ($next >= $nChunks && $p['acked'] >= count($p['sent']) - 0 && count($p['sent']) === $p['acked']) {
                fclose($p['in']);
                $p['closed'] = true;
            }
        };
        foreach ($procs as $i => &$p) {
            $send($p);
            $send($p);
        }
        unset($p);

        $deadline = microtime(true) + 900.0;
        while (true) {
            $read = [];
            foreach ($procs as $i => $p) {
                if (!$p['eof']) {
                    $read[] = $p['out'];
                    $read[] = $p['err'];
                }
            }
            if (!$read) {
                break;
            }
            $w = null;
            $e = null;
            if (@stream_select($read, $w, $e, 1, 0) === false) {
                break;
            }
            foreach ($procs as $i => &$p) {
                if ($p['eof']) {
                    continue;
                }
                $chunk = fread($p['out'], 262144);
                if ($chunk !== false && $chunk !== '') {
                    if ($p['closed']) {
                        $p['buf'] .= $chunk;
                    } else {
                        // before the input is closed the worker only sends acknowledgement bytes
                        if (strspn($chunk, "\x01") !== strlen($chunk)) {
                            $p['bad'] = true;
                        }
                        $acks = strlen($chunk);
                        for ($k = 0; $k < $acks; $k++) {
                            $p['acked']++;
                            $send($p);
                        }
                    }
                }
                fread($p['err'], 65536); // drained and ignored
                if (($chunk === '' || $chunk === false) && feof($p['out'])) {
                    $p['eof'] = true;
                    $p['done'] = round(microtime(true) - $t0, 3);
                    self::$lastStats[$i] = [count($p['sent']), $p['done']];
                }
            }
            unset($p);
            if (microtime(true) > $deadline) {
                break;
            }
        }

        $redo = [];
        $ranAny = false;
        $handled = [];
        foreach ($procs as $i => $p) {
            if (!$p['closed']) {
                @fclose($p['in']);
            }
            if (!$p['eof']) {
                proc_terminate($p['proc']);
            }
            fclose($p['out']);
            fclose($p['err']);
            $code = proc_close($p['proc']);
            if ($code !== 0 || !$p['eof'] || $p['bad'] || count($p['sent']) !== $p['acked']) {
                foreach ($p['sent'] as $idx) {
                    foreach ($chunks[$idx] as $j) {
                        $redo[] = $j;
                    }
                }
                continue;
            }
            $ranAny = true;
            foreach ($p['sent'] as $idx) {
                $handled[$idx] = true;
            }
            foreach (explode("\n", $p['buf']) as $c) {
                if ($c !== '') {
                    $union[$c] = true;
                }
            }
        }
        // chunks nobody took (all workers died early)
        for ($idx = 0; $idx < $nChunks; $idx++) {
            $taken = false;
            foreach ($procs as $p) {
                if (in_array($idx, $p['sent'], true)) {
                    $taken = true;
                    break;
                }
            }
            if (!$taken) {
                foreach ($chunks[$idx] as $j) {
                    $redo[] = $j;
                }
            }
        }

        return $ranAny ? $redo : null;
    }
}
