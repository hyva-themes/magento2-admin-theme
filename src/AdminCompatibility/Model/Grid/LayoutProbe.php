<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;

/**
 * Builds a throwaway layout from a theme's handles, so a native page can look at the blocks Magento would render
 * (their classes, templates and children) and decline when another module changed them. Nothing is rendered.
 */
class LayoutProbe
{
    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts
    ) {
    }

    /**
     * The merged layout update for $handles in $theme. Give each caller its own $cacheSuffix, so probes of the same
     * handles with different extra updates do not share a cached result.
     *
     * @param string[] $handles
     * @param string[] $updates extra layout XML added after the handles
     */
    public function update(?ThemeInterface $theme, string $cacheSuffix, array $handles, array $updates = []): ProcessorInterface
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => $cacheSuffix]);
        $update->load($handles);
        foreach ($updates as $xml) {
            $update->addUpdate($xml);
        }
        return $update;
    }

    /**
     * The layout built from $handles in $theme (see update()).
     *
     * @param string[] $handles
     * @param string[] $updates
     */
    public function build(?ThemeInterface $theme, string $cacheSuffix, array $handles, array $updates = []): LegacyLayout
    {
        return $this->layout($this->update($theme, $cacheSuffix, $handles, $updates));
    }

    /**
     * The layout built from an update the caller loaded or inspected itself.
     */
    public function layout(ProcessorInterface $update): LegacyLayout
    {
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        return $layout;
    }
}
