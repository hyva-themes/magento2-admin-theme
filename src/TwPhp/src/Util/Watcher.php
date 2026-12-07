<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/**
 * Poll-based rebuild loop (`tw-php --watch`, and the Magento adapter's watch command): builds once, then rebuilds whenever one of the
 * files of the last build changed (modification time or size) or the optional tree signature of the last result changed (files added
 * or removed). A build that throws is reported and the previous file list stays in force.
 */
final class Watcher
{
    /** @var int */
    private $intervalMicros;

    public function __construct(int $intervalMs = 400)
    {
        $this->intervalMicros = max(50, $intervalMs) * 1000;
    }

    /** A fingerprint of the modification times and sizes of the files (a missing file counts as 0). @param list<string> $files */
    public static function signature(array $files): string
    {
        clearstatcache();
        $parts = [];
        foreach ($files as $f) {
            $parts[] = $f . ':' . (@filemtime($f) ?: 0) . ':' . (@filesize($f) ?: 0);
        }
        return md5(implode('|', $parts));
    }

    /**
     * @param callable():mixed $build builds and returns the result of the build
     * @param callable(mixed):list<string> $filesOf the files a result depends on
     * @param callable(mixed):void $onBuilt called with every successful result
     * @param callable(\Throwable):void $onError called when a build throws
     * @param list<string> $initialFiles files to watch until a build succeeded
     * @param (callable():bool)|null $shouldStop polled every cycle; the loop returns when it says true
     * @param (callable(mixed):string)|null $treeSignature polled every cycle with the last successful result; a different string than after the build means files were added or removed
     */
    public function run(callable $build, callable $filesOf, callable $onBuilt, callable $onError, array $initialFiles = [], ?callable $shouldStop = null, ?callable $treeSignature = null): void
    {
        $files = $initialFiles;
        $first = true;
        $last = '';
        $result = null;
        $tree = '';
        while (true) {
            if ($shouldStop !== null && $shouldStop()) {
                return;
            }
            if ($first || self::signature($files) !== $last || ($treeSignature !== null && $result !== null && $treeSignature($result) !== $tree)) {
                try {
                    $result = $build();
                    $files = $filesOf($result);
                    $last = self::signature($files);
                    $tree = $treeSignature !== null ? $treeSignature($result) : '';
                    $first = false;
                    $onBuilt($result);
                } catch (\Throwable $e) {
                    $first = false;
                    $last = self::signature($files);
                    $tree = $treeSignature !== null && $result !== null ? $treeSignature($result) : '';
                    $onError($e);
                }
            }
            usleep($this->intervalMicros);
        }
    }
}
