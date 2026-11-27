<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\File\CollectorInterface;
use WeakMap;

final class ResetCollector implements CollectorInterface, ResetAfterRequestInterface
{
    private WeakMap $filesByTheme;

    public function __construct(
        private readonly CollectorInterface $subject,
        private readonly ResetTheme $resetTheme,
        private readonly ResetGenerator $generator
    ) {
        $this->filesByTheme = new WeakMap();
    }

    public function getFiles(ThemeInterface $theme, $filePath): array
    {
        $patterns = $this->filesByTheme[$theme] ?? [];
        if (isset($patterns[$filePath])) {
            return $patterns[$filePath];
        }

        $files = $this->subject->getFiles($theme, $filePath);
        if ($this->resetTheme->matches($theme)) {
            foreach ($files as $index => $file) {
                $files[$index] = $this->generator->apply($file);
            }
            $patterns[$filePath] = $files;
            $this->filesByTheme[$theme] = $patterns;
        }

        return $files;
    }

    public function _resetState(): void
    {
        $this->filesByTheme = new WeakMap();
    }
}
