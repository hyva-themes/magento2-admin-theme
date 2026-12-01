<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Provider;

use Generator;
use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config;
use Magento\Backend\Model\Menu\Filter\Iterator as MenuIterator;
use Magento\Backend\Model\Menu\Item;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Route\ConfigInterface;

class Navigation implements SearchProviderInterface
{
    private const SUGGESTIONS = [
        'Magento_Backend::dashboard',
        'Magento_Catalog::catalog_products',
        'Magento_Config::system_config',
        'Magento_Backend::system_cache',
    ];

    public function __construct(
        private readonly Config $menu,
        private readonly UrlInterface $urls,
        private readonly ConfigInterface $routes
    ) {
    }

    public function getCategory(): string
    {
        return 'navigation';
    }

    public function getLabel(): string
    {
        return (string) __('Navigation');
    }

    public function isAllowed(): bool
    {
        return $this->destinations($this->menu->getMenu())->valid();
    }

    public function search(SearchContext $context): array
    {
        $menu = $this->menu->getMenu();
        $destinations = $context->query === '' && !$context->deep
            ? $this->suggestions($menu)
            : $this->destinations($menu);
        $ranked = [[], [], [], []];
        $query = mb_strtolower($context->query);
        foreach ($destinations as [$item, $path]) {
            if ($context->pinIds && !in_array($item->getId(), $context->pinIds, true)) {
                continue;
            }
            $title = (string) __($item->getTitle());
            $name = mb_strtolower($title);
            $rank = match (true) {
                $query === '' || $name === $query => 0,
                str_starts_with($name, $query) => 1,
                str_contains($name, $query) => 2,
                str_contains(mb_strtolower(implode(' ', [...$path, $title])), $query) => 3,
                default => null,
            };
            if ($rank !== null && count($ranked[$rank]) < $context->limit) {
                $ranked[$rank][] = [$item, $title, $path];
            }
        }

        $results = [];
        foreach (array_slice(array_merge(...$ranked), 0, $context->limit) as [$item, $title, $path]) {
            $url = $this->getUrl($item);
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Check the URL scheme independently of path and query.
            if (in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)) {
                $results[] = SearchResult::link($title, $url, $path, (string) __('Go to'), $item->getId());
            }
        }

        return $results;
    }

    private function suggestions(Menu $menu): iterable
    {
        foreach (self::SUGGESTIONS as $id) {
            $item = $menu->get($id);
            if (!$item || !$item->getAction()) {
                continue;
            }
            $parents = $menu->getParentItems($id);
            foreach ([$item, ...$parents] as $entry) {
                if ($entry->isDisabled() || !$entry->isAllowed()) {
                    continue 2;
                }
            }
            yield [$item, array_map(static fn (Item $entry): string => (string) __($entry->getTitle()), $parents)];
        }
    }

    private function destinations(Menu $menu, array $path = []): Generator
    {
        /** @var Item $item */
        foreach (new MenuIterator($menu->getIterator()) as $item) {
            if ($item->getAction()) {
                yield [$item, $path];
            }
            if ($item->hasChildren()) {
                yield from $this->destinations($item->getChildren(), [...$path, (string) __($item->getTitle())]);
            }
        }
    }

    private function getUrl(Item $item): string
    {
        $url = $item->getUrl();
        if (filter_var($item->getAction(), FILTER_VALIDATE_URL)) {
            return $url;
        }

        return preg_replace_callback(
            '~(/' . UrlInterface::SECRET_KEY_PARAM_NAME . '/)\$([^/]+)/([^/]+)/([^$]+)\$~',
            fn (array $match): string => $match[1] . $this->urls->getSecretKey(
                $this->routes->getRouteByFrontName($match[2]) ?: $match[2],
                $match[3],
                $match[4]
            ),
            $url
        );
    }
}
