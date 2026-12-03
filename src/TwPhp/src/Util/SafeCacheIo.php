<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/**
 * The only way persistent cache and state files are read and written (SECURITY, CWE-59, CWE-377, CWE-400).
 *
 * Reads never follow a symlink, accept regular files only, and take at most `$maxBytes` (a file over the budget is a miss
 * before a single byte is read). Writes go to an exclusively created (`x`), unpredictably named, 0600 temporary file in the
 * target's directory and are renamed into place; a target that is a symlink or not a regular file is refused. A cache that
 * cannot be read or written is simply not used: nothing here throws.
 */
final class SafeCacheIo
{
    /** Default `json_decode` depth for cache and state files (their formats nest at most a few levels). */
    public const JSON_DEPTH = 4;

    /** @return string|null the file's bytes, or null when missing, a link, not a regular file, unreadable or over budget */
    public static function read(string $file, int $maxBytes): ?string
    {
        if ($file === '' || strpos($file, "\0") !== false || $maxBytes < 0) {
            return null;
        }
        clearstatcache(true, $file);
        $lst = @lstat($file);
        if ($lst === false || ($lst['mode'] & 0170000) !== 0100000 || $lst['size'] > $maxBytes || $lst['nlink'] > 1) {
            return null; // missing, symlink, device, FIFO, directory, too large, or a hard link (a link to a foreign file is not ours)
        }
        $fh = @fopen($file, 'rb');
        if ($fh === false) {
            return null;
        }
        try {
            // The path may have been swapped for a link between lstat() and fopen(): the opened file must be the one inspected.
            $st = @fstat($fh);
            if ($st === false || $st['ino'] !== $lst['ino'] || $st['dev'] !== $lst['dev'] || ($st['mode'] & 0170000) !== 0100000) {
                return null;
            }
            $data = @fread($fh, $maxBytes + 1);
        } finally {
            fclose($fh);
        }
        if (!is_string($data) || strlen($data) > $maxBytes) {
            return null;
        }
        return $data;
    }

    /**
     * Reads a JSON document and decodes it with a small depth limit.
     *
     * @return array<mixed>|null
     */
    public static function readJson(string $file, int $maxBytes, int $depth = self::JSON_DEPTH): ?array
    {
        $raw = self::read($file, $maxBytes);
        if ($raw === null) {
            return null;
        }
        $d = json_decode($raw, true, max(1, $depth));
        return is_array($d) ? $d : null;
    }

    /** Atomically replaces `$file` with `$data`; false when refused (link, over budget) or on any I/O failure. */
    public static function write(string $file, string $data, int $maxBytes): bool
    {
        if ($file === '' || strpos($file, "\0") !== false || strlen($data) > $maxBytes) {
            return false;
        }
        clearstatcache(true, $file);
        if (is_link($file) || (file_exists($file) && !is_file($file))) {
            return false;
        }
        try {
            $tmp = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
        } catch (\Throwable $e) {
            return false; // no secure randomness: do not fall back to a predictable name
        }
        // exclusive: never opens an existing file or follows a planted link; created 0600 (no window in which another user can read it)
        $previousMask = umask(0177);
        try {
            $fh = @fopen($tmp, 'xb');
        } finally {
            umask($previousMask);
        }
        if ($fh === false) {
            return false;
        }
        $ok = false;
        try {
            $len = strlen($data);
            $ok = ($len === 0 || @fwrite($fh, $data) === $len) && @fflush($fh);
        } finally {
            fclose($fh);
        }
        if ($ok) {
            @chmod($tmp, 0600);
            $ok = @rename($tmp, $file);
        }
        if (!$ok) {
            @unlink($tmp);
        }
        return $ok;
    }
}
