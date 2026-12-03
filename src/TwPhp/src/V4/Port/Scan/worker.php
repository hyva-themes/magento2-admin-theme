<?php

declare(strict_types=1);

// Worker process of Hyva\TwPhp\V4\Port\Scan\ParallelExtract. Protocol: the parent sends chunks of jobs, one JSON array per line, each
// job being [path, extension, cssVars, signature]; after finishing a chunk the worker writes one "\x01" byte. At end of
// input it prints the union of all candidates it found, one per line (candidates never contain "\n"), and exits.
// With a cache directory (first argument) it also writes the per-file cache entries. The second argument is the maximum
// file size (0 = unlimited). It only ever reads the files the parent scanner discovered; not a general entry point.

if (PHP_SAPI !== 'cli') {
    exit(2);
}
require __DIR__ . '/../../../../autoload.php';

use Hyva\TwPhp\V4\Port\Scan\CandidateCache;
use Hyva\TwPhp\V4\Port\Scan\Extractor;

$cacheDir = isset($argv[1]) && $argv[1] !== '' ? $argv[1] : null;
$cache = $cacheDir !== null ? new CandidateCache($cacheDir) : null;
$maxBytes = isset($argv[2]) ? (int) $argv[2] : 0;
$x = new Extractor();
$union = [];
while (($line = fgets(STDIN)) !== false) {
    $line = rtrim($line, "\n");
    if ($line === '') {
        continue;
    }
    $jobs = json_decode($line, true);
    if (!is_array($jobs)) {
        exit(4);
    }
    foreach ($jobs as $job) {
        if (!is_array($job) || count($job) < 4 || !is_string($job[0]) || !is_string($job[1])) {
            exit(4);
        }
        $raw = @file_get_contents($job[0]);
        if ($raw === false || ($maxBytes > 0 && strlen($raw) > $maxBytes)) {
            continue;
        }
        $c = $job[2] ? Extractor::extractCssVariables($raw) : $x->extractFile($raw, $job[1]);
        unset($raw);
        if ($cache !== null) {
            $cache->put($job[0] . '|' . $job[1] . '|' . ($job[2] ? 'v' : 'c'), (string) $job[3], $c);
        }
        foreach ($c as $cand) {
            $union[$cand] = true;
        }
    }
    fwrite(STDOUT, "\x01");
    fflush(STDOUT);
}
foreach (array_chunk(array_keys($union), 20000) as $chunk) {
    fwrite(STDOUT, implode("\n", array_map('strval', $chunk)) . "\n");
}
exit(0);
