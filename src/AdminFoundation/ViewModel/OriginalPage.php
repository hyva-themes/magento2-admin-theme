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
        $params = array_filter(
            $this->request->getUserParams(),
            static fn ($name): bool => is_string($name) && !str_starts_with($name, '_'),
            ARRAY_FILTER_USE_KEY
        );
        $query = $this->getQuery();
        foreach (['key', 'form_key', 'hyva_admin_config_frame', 'hyva_admin_product_frame', ...array_keys($this->excludedParams)] as $key) {
            unset($params[$key], $query[$key]);
        }
        $params['_query'] = [SelectTheme::LEGACY_PARAM => 1] + $query;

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
