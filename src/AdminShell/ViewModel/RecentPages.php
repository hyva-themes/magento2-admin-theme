<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Hyva\AdminFoundation\Model\Layout\DeniedPage;
use Hyva\AdminShell\Block\Menu;
use Hyva\AdminShell\Model\RecentPagePermissions;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Page\Config;
use Magento\Theme\Block\Html\Title;

class RecentPages implements ArgumentInterface
{
    public const LIMIT = 8;

    private const SESSION_KEY = 'hyva_admin_recent_pages';
    private const PAGE_PARAMS = [
        'id', 'uuid', 'rid', 'rule', 'rate', 'source_code', 'set',
        'section', 'store', 'website', 'group', 'scope', 'code', 'sku', 'type', 'theme', 'version',
    ];

    public function __construct(
        private readonly Http $request,
        private readonly Session $session,
        private readonly UrlInterface $url,
        private readonly Config $pageConfig,
        private readonly RecentPagePermissions $permissions
    ) {
    }

    /**
     * @return array{
     *     current: ?string,
     *     entries: list<string|array{id: string, label: string, context: string, url: string}>
     * }
     */
    public function getHistory(Menu $menu): array
    {
        if (!$this->session->isLoggedIn()) {
            return ['current' => null, 'entries' => []];
        }

        $scope = $this->permissions->fingerprint($this->session->getUser());
        if ($scope === null) {
            $this->session->unsetData(self::SESSION_KEY);
            return ['current' => null, 'entries' => []];
        }
        $saved = $this->session->getData(self::SESSION_KEY);
        $history = ($saved['permissions'] ?? null) === $scope ? $saved['entries'] : [];
        $page = $this->getCurrentPage($menu);
        $current = null;
        if ($page !== null) {
            [$current, $destination] = $page;
            $history = array_slice([$current => $destination] + $history, 0, self::LIMIT, true);
        }
        $this->session->setData(self::SESSION_KEY, ['permissions' => $scope, 'entries' => $history]);

        $entries = [];
        foreach ($history as $id => $destination) {
            $entries[] = is_string($destination) ? $destination : [
                'id' => $id,
                'label' => $destination['label'],
                'context' => $destination['context'],
                'url' => $this->url->getUrl($destination['route'], $destination['params']),
            ];
        }

        return ['current' => $current, 'entries' => $entries];
    }

    private function getCurrentPage(Menu $menu): ?array
    {
        $request = $this->request;
        $destination = $request->getHeader('Sec-Fetch-Dest');
        if (!$request->isGet() || $request->isAjax() || $request->getHeader('X-Hyva-Admin-Grid')
            || ($destination && $destination !== 'document') || $request->getBeforeForwardInfo('action_name') !== null
        ) {
            return null;
        }

        $action = $request->getActionName();
        $route = implode('/', [$request->getRouteName(), $request->getControllerName(), $action]);
        if (!preg_match('~\A[\w-]+/[\w-]+/[\w-]+\z~', $route)
            || str_starts_with($route, 'adminhtml/auth/')
            // Magento's admin answers an unknown address with adminhtml/noroute/index.
            || strcasecmp($request->getControllerName(), 'noroute') === 0
            || in_array(strtolower($action), ['denied', 'noroute', 'logout', 'new', 'newaction'], true)
            // Magento's access denied page keeps the requested action.
            || DeniedPage::is($menu->getLayout()->getUpdate())
        ) {
            return null;
        }

        $pathParams = $this->getPageParams($request->getUserParams(), $route);
        $queryParams = array_diff_key($this->getPageParams($request->getQueryValue(), $route), $pathParams);
        $identity = $pathParams + $queryParams;
        $active = $menu->getActiveItemModel();
        if (!$identity && $active && $active->getAction()) {
            $menuAction = explode('/', rtrim($active->getAction(), '/'));
            if (strcasecmp(implode('/', array_pad($menuAction, 3, 'index')), $route) === 0) {
                return [$active->getId(), $active->getId()];
            }
        }

        $title = $menu->getLayout()->getBlock('page.title');
        $label = trim((string) ($title instanceof Title ? $title->getPageHeading() : ''));
        $label = $label ?: trim((string) $this->pageConfig->getTitle()->getShortHeading());
        if ($label === '') {
            return null;
        }
        if ($route === 'sales/order/view' && str_starts_with($label, '#')) {
            $label = (string) __('Order %1', $label);
        }

        ksort($identity);
        $pageKey = $route . '?' . http_build_query($identity, '', '&', PHP_QUERY_RFC3986);
        return ['page:' . hash('sha256', $pageKey), [
            'route' => $route,
            'params' => $queryParams ? $pathParams + ['_query' => $queryParams] : $pathParams,
            'label' => mb_substr($label, 0, 200),
            'context' => $active ? (string) __($active->getTitle()) : '',
        ]];
    }

    private function getPageParams(array $params, string $route): array
    {
        $pageParams = [];
        // Keep record identity and scope instead of form keys, grid filters or transient action flags.
        foreach ($params as $name => $value) {
            $isId = is_string($name) && preg_match('/\A[a-z]\w*_id\z/i', $name);
            if ($name !== 'session_id'
                && ($isId || in_array($name, self::PAGE_PARAMS, true)
                    || ($route === 'sales/order_status/edit' && $name === 'status'))
                && (is_string($value) || is_int($value))
                && !in_array($value, ['', '.', '..'], true) && strlen((string) $value) <= 128
            ) {
                $pageParams[$name] = (string) $value;
            }
        }

        return $pageParams;
    }
}
