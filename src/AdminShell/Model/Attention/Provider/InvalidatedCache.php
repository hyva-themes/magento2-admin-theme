<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Provider;

use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\Action\Post;
use Hyva\AdminShell\Model\Attention\ActionHandlerInterface;
use Hyva\AdminShell\Model\Attention\ActionResult;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ProviderInterface;
use Magento\Framework\App\Cache\TypeListInterface;

/**
 * Invalidated cache types, with Refresh doing what Cache Management's Refresh does for exactly those types.
 * Replaces Magento's CacheOutdated system message.
 */
class InvalidatedCache implements ProviderInterface, ActionHandlerInterface
{
    public const ITEM = 'magento_backend.cache_invalidated';

    public function __construct(
        private readonly TypeListInterface $typeList
    ) {
    }

    public function getItems(): array
    {
        $labels = $this->getInvalidated();
        if (!$labels) {
            return [];
        }

        return [new Item(
            self::ITEM,
            count($labels) === 1
                ? __('The %1 cache is out of date', reset($labels))
                : __('%1 cache types are out of date', count($labels)),
            count($labels) === 1
                ? __('Pages can show old content until it is refreshed.')
                : __('%1. Pages can show old content until they are refreshed.', implode(', ', $labels)),
            Item::SEVERITY_CRITICAL,
            [
                new Action('refresh', __('Refresh'), new Post(), aclResource: 'Magento_Backend::refresh_cache_type'),
                new Action('manage', __('Cache Management'), new Link('adminhtml/cache'), Action::STYLE_QUIET),
            ],
            'Magento_Backend::cache'
        )];
    }

    public function handle(Item $item, Action $action, array $params): ActionResult
    {
        $labels = $this->getInvalidated();
        foreach (array_keys($labels) as $type) {
            $this->typeList->cleanType($type);
        }

        return ActionResult::success(count($labels) === 1
            ? __('Refreshed the %1 cache.', reset($labels))
            : __('Refreshed %1 cache types.', count($labels)));
    }

    /**
     * @return array<string, string> Labels keyed by cache type code.
     */
    private function getInvalidated(): array
    {
        $labels = [];
        foreach ($this->typeList->getInvalidated() as $code => $type) {
            $labels[(string) $code] = (string) ($type->getData('cache_type') ?: $code);
        }
        return $labels;
    }
}
