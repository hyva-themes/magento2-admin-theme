<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/**
 * Reads a stylesheet or other input file with a hard size limit that does not trust `filesize()` (security audit F-07,
 * CWE-400/CWE-367): a file that reports size 0 but yields data without end (`/proc/*`, `/sys/*`, a FIFO or device reached
 * through a link) is refused instead of read without bound. Symbolic links to regular files are followed (npm and Composer
 * link packages into the project).
 */
final class BoundedFile
{
    /**
     * @return string the content
     * @throws \LengthException when the file has more than `$maxBytes` bytes
     * @throws \RuntimeException when the path is not a readable regular file
     */
    public static function read(string $path, int $maxBytes): string
    {
        if ($path === '' || strpos($path, "\0") !== false) {
            throw new \RuntimeException('Not a readable file.');
        }
        clearstatcache(true, $path);
        if (!@is_file($path)) {
            throw new \RuntimeException("Not a regular file: $path");
        }
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            throw new \RuntimeException("Could not read '$path'");
        }
        try {
            $st = @fstat($fh);
            if ($st === false || ($st['mode'] & 0170000) !== 0100000) {
                throw new \RuntimeException("Not a regular file: $path");
            }
            if ($st['size'] > $maxBytes) {
                throw new \LengthException("File too large: $path");
            }
            $data = @stream_get_contents($fh, $maxBytes + 1);
        } finally {
            fclose($fh);
        }
        if (!is_string($data)) {
            throw new \RuntimeException("Could not read '$path'");
        }
        if (strlen($data) > $maxBytes) {
            throw new \LengthException("File too large: $path");
        }
        return $data;
    }
}
