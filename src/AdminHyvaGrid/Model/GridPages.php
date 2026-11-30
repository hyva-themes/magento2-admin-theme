<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Model;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Routing\ThemeRequestFilterInterface;
use Magento\Framework\App\Cache\Type\Layout;
use Magento\Framework\Url\ScopeResolverInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;

class GridPages implements ThemeRequestFilterInterface
{
    private array $gridHandles = [];

    public function __construct(
        private readonly UpstreamVersion $version,
        private readonly HyvaHandles $handles,
        private readonly ProcessorFactory $updates,
        private readonly Layout $cache,
        private readonly ScopeResolverInterface $scopes
    ) {
    }

    public function allows(string $action, ThemeInterface $theme): bool
    {
        $major = $this->version->major();
        if ($major === null || $major === 2) {
            return true;
        }
        $key = 'HYVA_ADMIN_ORIGINAL_GRIDS_' . $theme->getId() . '_' . $this->scopes->getScope()->getId();
        $gridHandles = $this->gridHandles[$key] ??= $this->loadGridHandles($theme, $key);
        $page = ['default', $action];
        return !array_intersect([...$page, ...$this->handles->for($page, $action)], $gridHandles);
    }

    private function loadGridHandles(ThemeInterface $theme, string $key): array
    {
        $cached = $this->cache->load($key);
        if (is_string($cached)) {
            return explode("\n", $cached);
        }

        $layout = $this->updates->create(['theme' => $theme])->getFileLayoutUpdatesXml();
        $parents = [];
        foreach ($layout->children() as $declaration) {
            foreach ($declaration->update as $update) {
                $parents[(string) $update['handle']][] = (string) $declaration['id'];
            }
        }
        $handles = [];
        $pending = ['hyva_admin_grid'];
        while ($pending) {
            $handle = array_pop($pending);
            if (!isset($handles[$handle])) {
                $handles[$handle] = $handle;
                array_push($pending, ...($parents[$handle] ?? []));
            }
        }
        $this->cache->save(implode("\n", $handles), $key);
        return $handles;
    }
}
