<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block;

use Hyva\AdminShell\Model\RecentPagePermissions;
use Hyva\AdminShell\ViewModel\RecentPages;
use Magento\Backend\Block\AnchorRenderer;
use Magento\Backend\Block\Menu as BackendMenu;
use Magento\Backend\Block\MenuItemChecker;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\Menu as MenuModel;
use Magento\Backend\Model\Menu\Config;
use Magento\Backend\Model\Menu\Filter\IteratorFactory;
use Magento\Backend\Model\Menu\Item;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Translate\InlineInterface;
use Magento\User\Model\User;

/**
 * The cached menu HTML is the same on every page for one admin; the current page and the recent-pages history
 * are added to it after it is loaded.
 */
class Menu extends BackendMenu
{
    private const RECENT_PLACEHOLDER = ' data-nav-recent=""';

    private ?string $permissionKey = null;

    private bool $permissionKeyLoaded = false;

    public function __construct(
        Context $context,
        UrlInterface $url,
        IteratorFactory $iteratorFactory,
        Session $authSession,
        Config $menuConfig,
        ResolverInterface $localeResolver,
        private readonly RecentPages $recentPages,
        private readonly RecentPagePermissions $permissions,
        private readonly InlineInterface $inlineTranslator,
        array $data = [],
        ?MenuItemChecker $menuItemChecker = null,
        ?AnchorRenderer $anchorRenderer = null,
        ?ConfigInterface $routeConfig = null
    ) {
        parent::__construct(
            $context,
            $url,
            $iteratorFactory,
            $authSession,
            $menuConfig,
            $localeResolver,
            $data,
            $menuItemChecker,
            $anchorRenderer,
            $routeConfig
        );
    }

    protected function _construct()
    {
        parent::_construct();
        // The menu model lives in the config cache; refreshing that cache type rebuilds the HTML too.
        $this->setCacheTags([self::CACHE_TAGS, ConfigCache::CACHE_TAG]);
    }

    public function getCacheLifetime(): ?int
    {
        return $this->getPermissionKey() === null ? null : (int) parent::getCacheLifetime();
    }

    public function getCacheKeyInfo()
    {
        $info = [
            'hyva_admin_nav',
            (int) $this->_authSession->getUser()?->getId(),
            (string) $this->getPermissionKey(),
            $this->_localeResolver->getLocale(),
            (string) $this->_design->getDesignTheme()->getId(),
            (string) $this->getTemplate(),
            $this->_url->getBaseUrl(),
            $this->inlineTranslator->isAllowed() ? 'translate' : '',
        ];
        $additional = $this->getAdditionalCacheKeyInfo();

        return is_array($additional) && $additional ? array_merge($info, $additional) : $info;
    }

    public function getNavigation(): array
    {
        return $this->getItems($this->getMenuModel());
    }

    public function getPaneId(string $id): string
    {
        return 'hyva-admin-nav-' . substr(hash('sha256', $id), 0, 16);
    }

    /** @return Item[] */
    public function getDestinations(array $ids): array
    {
        $menu = $this->getMenuModel();
        $destinations = [];
        foreach ($ids as $id) {
            $item = $menu->get($id);
            if (!$item || !$item->getAction()) {
                continue;
            }
            foreach ([$item, ...$menu->getParentItems($id)] as $ancestor) {
                if ($ancestor->isDisabled() || !$ancestor->isAllowed()) {
                    continue 2;
                }
            }
            $destinations[] = $item;
        }

        return $destinations;
    }

    protected function _afterToHtml($html)
    {
        $html = $this->markCurrent((string) parent::_afterToHtml($html));
        $position = strpos($html, self::RECENT_PLACEHOLDER);
        if ($position === false) {
            return $html;
        }
        $recent = json_encode($this->recentPages->getHistory($this), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        return substr_replace(
            $html,
            ' data-nav-recent="' . $this->escapeHtmlAttr($recent) . '"',
            $position,
            strlen(self::RECENT_PLACEHOLDER)
        );
    }

    private function markCurrent(string $html): string
    {
        $count = 0;
        $mark = ' aria-current="page"';
        $current = $this->getActiveItemModel();
        if ($current) {
            $html = $this->appendTo($html, 'data-nav-item', (string) $current->getId(), $mark, $count);
        }
        if ($count === 0) {
            // Some controllers mark a menu group, an item another module removed, or nothing at all as active
            // (Customer Attributes, CMS pages in Commerce, Staging). The item that links to the same controller is
            // then the page's place in the menu, as it is for its grid.
            foreach ($this->routeItems() as $item) {
                $html = $this->appendTo($html, 'data-nav-item', (string) $item->getId(), $mark, $count);
                if ($count > 0) {
                    $current = $item;
                    break;
                }
            }
        }
        if ($count === 0 || !$current) {
            return $html;
        }
        $top = $this->getMenuModel()->getParentItems($current->getId())[0] ?? $current;
        $pane = $this->getPaneId((string) $top->getId());

        return $this->appendTo($html, 'data-nav-forward', $pane, ' data-current-ancestor');
    }

    /**
     * Adds attributes after an attribute of the menu template, printed with Magento's attribute encoding or with the
     * compact one Hyvä Admin pages give the package's templates (Hyva\AdminFoundation\Model\View\CompactEscaper).
     */
    private function appendTo(string $html, string $name, string $value, string $addition, int &$count = 0): string
    {
        $count = 0;
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.DiscouragedWithAlternative -- Match the compact HTML5 encoding in cached markup.
        $compact = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        foreach (array_unique([$this->escapeHtmlAttr($value), $compact]) as $encoded) {
            $attribute = $name . '="' . $encoded . '"';
            $html = str_replace($attribute, $attribute . $addition, $html, $count);
            if ($count > 0) {
                break;
            }
        }

        return $html;
    }

    /**
     * Menu items whose action is the current controller, the one naming the current action first.
     *
     * @return Item[]
     */
    private function routeItems(): array
    {
        $request = $this->getRequest();
        if (!$request instanceof Http) {
            return [];
        }
        $routes = array_unique(array_filter([(string) $request->getRouteName(), (string) $request->getModuleName()]));
        $controller = strtolower((string) $request->getControllerName());
        $action = strtolower((string) $request->getActionName());
        if (!$routes || $controller === '') {
            return [];
        }
        $exact = [];
        $others = [];
        $pending = [$this->getMenuModel()];
        while ($pending) {
            foreach (array_shift($pending) as $item) {
                if (!$item instanceof Item) {
                    continue;
                }
                if ($item->hasChildren()) {
                    $pending[] = $item->getChildren();
                }
                $parts = explode('/', strtolower(trim((string) $item->getAction(), '/')));
                if (count($parts) < 2 || !in_array($parts[0], $routes, true) || $parts[1] !== $controller) {
                    continue;
                }
                if (($parts[2] ?? 'index') === $action) {
                    $exact[] = $item;
                } else {
                    $others[] = $item;
                }
            }
        }

        return [...$exact, ...$others];
    }

    private function getPermissionKey(): ?string
    {
        if (!$this->permissionKeyLoaded) {
            $user = $this->_authSession->getUser();
            $this->permissionKey = $user instanceof User ? $this->permissions->fingerprint($user) : null;
            $this->permissionKeyLoaded = true;
        }

        return $this->permissionKey;
    }

    private function getItems(MenuModel $menu): array
    {
        $items = [];

        /** @var Item $item */
        foreach ($this->_getMenuIterator($menu) as $item) {
            $children = $item->hasChildren() ? $this->getItems($item->getChildren()) : [];
            $url = $item->getUrl();
            if ($url === '#' && !$children) {
                continue;
            }

            $items[] = [
                'item' => $item,
                'url' => $url,
                'children' => $children,
            ];
        }

        return $items;
    }
}
