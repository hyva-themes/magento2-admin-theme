<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Provider;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Hyva\AdminImprovements\Model\Config\SearchAccess;
use Hyva\AdminImprovements\Model\Config\SettingSearch;
use Magento\Framework\App\RequestInterface;

class SettingsSearch implements SearchProviderInterface
{
    public function __construct(
        private readonly SettingSearch $settings,
        private readonly SearchAccess $access,
        private readonly RequestInterface $request
    ) {
    }

    public function getCategory(): string
    {
        return 'settings';
    }

    public function getLabel(): string
    {
        return (string) __('Settings');
    }

    public function isAllowed(): bool
    {
        return $this->access->isAllowed();
    }

    public function search(SearchContext $context): array
    {
        $scope = $context->storeId !== null ? ['store' => (string) $context->storeId] : [];

        $matches = $this->settings->find(
            $context->query,
            $scope,
            PaymentSection::getCountryParameters($this->request),
            $context->deep,
            $context->limit,
            $context->pinIds
        );
        return array_map(
            static fn (array $result): SearchResult => SearchResult::link(
                $result['title'],
                $result['url'],
                $result['context'],
                (string) __('Setting'),
                $result['pinId']
            ),
            $matches
        );
    }
}
