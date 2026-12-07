<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Throwable;

/**
 * Remembers the last failed build of each theme in var/hyva-admin/styles, so pages show the error and a failing
 * build is not repeated on every request.
 */
class BuildState
{
    /** A failed build is retried after this delay even when no input changed. */
    public const RETRY_SECONDS = 60;
    private const DIRECTORY = 'hyva-admin/styles';

    public function __construct(private readonly Filesystem $filesystem)
    {
    }

    /** @return array{fingerprint: ?string, message: string, time: int}|null */
    public function getFailure(string $theme): ?array
    {
        try {
            $directory = $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR);
            $path = $this->path($theme);
            if (!$directory->isFile($path)) {
                return null;
            }
            $failure = json_decode($directory->readFile($path), true, 512, JSON_THROW_ON_ERROR);
            return is_array($failure) && is_string($failure['message'] ?? null) && is_int($failure['time'] ?? null)
                ? ['fingerprint' => is_string($failure['fingerprint'] ?? null) ? $failure['fingerprint'] : null,
                    'message' => $failure['message'], 'time' => $failure['time']]
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function canRetry(string $theme, ?string $fingerprint): bool
    {
        $failure = $this->getFailure($theme);
        return $failure === null || $failure['fingerprint'] !== $fingerprint
            || time() - $failure['time'] >= self::RETRY_SECONDS;
    }

    public function recordFailure(string $theme, ?string $fingerprint, string $message): void
    {
        try {
            $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR)->writeFile(
                $this->path($theme),
                json_encode(['fingerprint' => $fingerprint, 'message' => $message, 'time' => time()], JSON_THROW_ON_ERROR)
            );
        } catch (Throwable) {
            // Without a writable var directory the build is retried on the next request.
            return;
        }
    }

    public function clear(string $theme): void
    {
        try {
            $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
            if ($directory->isFile($this->path($theme))) {
                $directory->delete($this->path($theme));
            }
        } catch (Throwable) {
            // A stale failure record is replaced by the next build.
            return;
        }
    }

    public function getCacheDirectory(): string
    {
        return $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR)->getAbsolutePath(self::DIRECTORY . '/scan-cache');
    }

    private function path(string $theme): string
    {
        return self::DIRECTORY . '/' . hash('sha256', $theme) . '.json';
    }
}
