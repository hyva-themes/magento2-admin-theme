<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Lock\LockManagerInterface;
use Throwable;

/**
 * Compiles the admin stylesheet for a theme with tw-php: one compile for native pages, rescaled for the
 * compatibility shell. Builds of the same theme are serialised by a lock.
 */
class Builder
{
    private const LOCK_SECONDS = 120;
    /** Admin pages ask again when another request is building, so they never hold a worker for long. */
    private const PAGE_LOCK_SECONDS = 3;

    public function __construct(
        private readonly Registry $registry,
        private readonly Aggregate $aggregate,
        private readonly Engine $engine,
        private readonly RemScale $remScale,
        private readonly BuildState $state,
        private readonly LockManagerInterface $locks,
        private readonly File $file
    ) {
    }

    /**
     * Build unconditionally (static-content deploy and the CLI).
     *
     * @return string absolute path of the native stylesheet
     * @throws LocalizedException
     */
    public function build(string $theme = ThemeSources::BASE): string
    {
        return $this->locked($theme, self::LOCK_SECONDS, fn (): string => $this->compile($theme));
    }

    /**
     * Build when the theme has no current stylesheet, unless the same inputs failed less than a minute ago.
     * Used by admin pages, which then load the published stylesheet.
     *
     * @throws LocalizedException
     */
    public function ensure(string $theme = ThemeSources::BASE): void
    {
        if ($this->aggregate->getValidPath($theme) !== null) {
            return;
        }
        $this->assertCanRetry($theme);
        $this->locked($theme, self::PAGE_LOCK_SECONDS, function () use ($theme): void {
            // Another request may have finished, or failed, the same build while this one waited for the lock.
            $this->registry->_resetState();
            if ($this->aggregate->getValidPath($theme) !== null) {
                return;
            }
            $this->assertCanRetry($theme);
            $this->compile($theme);
        });
    }

    /** @throws LocalizedException with the recorded message while the same inputs failed less than a minute ago */
    private function assertCanRetry(string $theme): void
    {
        $failure = $this->state->getFailure($theme);
        if ($failure !== null && !$this->state->canRetry($theme, $this->registry->fingerprint($theme))) {
            throw new LocalizedException(__('%1', $failure['message']));
        }
    }

    private function compile(string $theme): string
    {
        $fingerprint = null;
        try {
            $fingerprint = $this->registry->fingerprint($theme, true);
            if ($fingerprint === null) {
                throw new LocalizedException(__('The Hyvä Admin host stylesheet or a module style source is unavailable.'));
            }
            $this->aggregate->assertPublishable($theme);
            $entries = $this->registry->sources($theme);
            $host = $entries[Registry::HOST];
            $native = $this->engine->compile(
                $this->createSource($entries),
                $this->file->getParentDirectory($host->root . '/' . $host->source),
                $this->state->getCacheDirectory()
            );
            if ($this->registry->fingerprint($theme, true) !== $fingerprint) {
                throw new LocalizedException(__('Admin style sources changed during the build. Reload the page to build again.'));
            }
            $path = $this->aggregate->publish($fingerprint, $native, $this->remScale->apply($native), $theme);
            $this->state->clear($theme);

            return $path;
        } catch (Throwable $exception) {
            $this->state->recordFailure($theme, $fingerprint, $exception->getMessage());
            throw $exception instanceof LocalizedException
                ? $exception
                : new LocalizedException(__('Admin styles could not be built: %1', $exception->getMessage()), $exception);
        }
    }

    /**
     * @template T
     * @param callable(): T $build
     * @return T
     */
    private function locked(string $theme, int $seconds, callable $build): mixed
    {
        $name = 'hyva_admin_styles_' . substr(hash('sha256', $theme), 0, 32);
        try {
            $locked = $this->locks->lock($name, $seconds);
        } catch (Throwable) {
            // A database-free static deployment has no lock backend and nothing to race with.
            return $build();
        }
        if (!$locked) {
            throw new BuildInProgressException(__('Another request is building the admin styles. Try again shortly.'));
        }
        try {
            return $build();
        } finally {
            $this->locks->unlock($name);
        }
    }

    /** @param array<string, Entry> $entries */
    private function createSource(array $entries): string
    {
        $imports = $scan = $exclude = $safelist = [];
        foreach ($entries as $entry) {
            if ($entry->source !== null) {
                $imports[] = '@import ' . $this->quotePath($entry->root . '/' . $entry->source) . ';';
            }
            foreach ($entry->scan as $path => $extensions) {
                $scan[] = '@source ' . $this->quotePath($this->pattern($path, $extensions)) . ';';
            }
            foreach ($entry->exclude as $path) {
                $exclude[] = '@source not ' . $this->quotePath($path) . ';';
            }
            if ($entry->safelist !== []) {
                // Registry allows no spaces, quotes or backslashes in an entry; tw-php expands braces.
                $safelist[] = '@source inline(' . $this->quotePath(implode(' ', $entry->safelist)) . ');';
            }
        }

        return implode("\n", [...$imports, ...$scan, ...$exclude, ...$safelist]) . "\n";
    }

    /** @param string[] $extensions */
    private function pattern(string $path, array $extensions): string
    {
        if (Registry::isGlob($path)) {
            // A glob with no extensions names files (`web/js/*.js`); with extensions it names folders.
            return match (true) {
                $extensions === [] => $path,
                $extensions === ['*'] => $path . '/**/*',
                default => $path . '/**/*.' . $this->extensionPattern($extensions),
            };
        }
        if ($extensions === [] || $this->file->isFile($path)) {
            return $path;
        }

        return $path . '/**/*.' . $this->extensionPattern($extensions);
    }

    /** @param string[] $extensions */
    private function extensionPattern(array $extensions): string
    {
        return count($extensions) === 1 ? $extensions[0] : '{' . implode(',', $extensions) . '}';
    }

    private function quotePath(string $path): string
    {
        return json_encode($path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
