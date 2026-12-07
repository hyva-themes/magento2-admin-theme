<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\ViewModel;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Routing\ConfigurationPage;
use Hyva\AdminImprovements\Model\QuickSearch\Search;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\System\Store;

class QuickSearch implements ArgumentInterface
{
    public function __construct(
        private readonly Search $search,
        private readonly StoreScope $scope,
        private readonly Store $storeStructure,
        private readonly Http $request,
        private readonly UrlInterface $url
    ) {
    }

    public function getSearchUrl(): string
    {
        return $this->url->getUrl('hyva_admin_config/quicksearch/index', ['_query' => $this->contextQuery()]);
    }

    private function contextQuery(): array
    {
        $query = ['isAjax' => 1];
        if ($this->request->getFullActionName() === ConfigurationPage::EDIT_ACTION
            && $this->request->getParam('section') === 'payment'
        ) {
            $query += PaymentSection::getCountryParameters($this->request);
        }

        return $query;
    }

    public function getActionUrl(): string
    {
        return $this->url->getUrl('hyva_admin_config/quicksearch/run', ['_query' => ['isAjax' => 1]]);
    }

    public function getPinsUrl(): string
    {
        return $this->url->getUrl('hyva_admin_config/quicksearch/pins', ['_query' => $this->contextQuery()]);
    }

    public function getCategories(): array
    {
        return $this->search->getCategories();
    }

    public function getStoreGroups(): array
    {
        $groups = [];
        foreach ($this->storeStructure->getGroupCollection() as $group) {
            $groups[(int) $group->getId()] = ['label' => (string) $group->getName(), 'stores' => []];
        }

        foreach ($this->scope->getStores() as $store) {
            $groupId = (int) $store->getStoreGroupId();
            $groups[$groupId] ??= ['label' => (string) __('Store views'), 'stores' => []];
            $groups[$groupId]['stores'][] = ['id' => (int) $store->getId(), 'label' => (string) $store->getName()];
        }

        return array_values(array_filter($groups, static fn (array $group): bool => $group['stores'] !== []));
    }

    public function getDefaultStoreId(): ?int
    {
        $scope = $this->request->getParam('store');
        if (!is_string($scope) && !is_int($scope)) {
            return null;
        }

        foreach ($this->scope->getStores() as $store) {
            if ((string) $scope === (string) $store->getId() || $scope === $store->getCode()) {
                return (int) $store->getId();
            }
        }

        return null;
    }
}
