<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\ViewModel;

use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class OriginalPage implements ArgumentInterface
{
    private array $excludedParams = [];

    public function __construct(
        private readonly Http $request,
        private readonly UrlInterface $url
    ) {
    }

    public function excludeQueryParam(string $name): void
    {
        $this->excludedParams[$name] = true;
    }

    public function getUrl(): string
    {
        return $this->buildUrl(SelectTheme::LEGACY_PARAM);
    }

    /**
     * Magento's page for the current request inside the Hyvä compatibility shell, instead of the original theme.
     */
    public function getCompatibilityUrl(): string
    {
        return $this->buildUrl(SelectTheme::COMPATIBILITY_PARAM);
    }

    private function buildUrl(string $mode): string
    {
        $params = array_filter(
            $this->request->getUserParams(),
            static fn ($name): bool => is_string($name) && !str_starts_with($name, '_'),
            ARRAY_FILTER_USE_KEY
        );
        $query = $this->getQuery();
        $excluded = [
            'key',
            'form_key',
            SelectTheme::LEGACY_PARAM,
            SelectTheme::COMPATIBILITY_PARAM,
            'hyva_admin_config_frame',
            'hyva_admin_product_frame',
            ...array_keys($this->excludedParams),
        ];
        foreach ($excluded as $key) {
            unset($params[$key], $query[$key]);
        }
        $params['_query'] = [$mode => 1] + $query;

        $forward = $this->request->getBeforeForwardInfo();
        $route = !empty($forward['route_name']) && !empty($forward['controller_name']) && !empty($forward['action_name'])
            ? implode('/', [$forward['route_name'], $forward['controller_name'], $forward['action_name']])
            : '*/*/*';

        return $this->url->getUrl($route, $params);
    }

    protected function getQuery(): array
    {
        return $this->request->getQuery()->toArray();
    }
}
