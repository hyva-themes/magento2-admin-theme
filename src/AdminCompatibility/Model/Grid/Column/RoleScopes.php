<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Store\Model\ResourceModel\Group\CollectionFactory;

/**
 * The Allowed Scopes column Adobe Commerce (Magento_AdminGws) adds to the User Roles grid, as plain text.
 *
 * Reads the same row fields as Magento's renderer: "All", or each allowed website, and each allowed
 * store group of a website that is not allowed as a whole ("Website / Store").
 */
class RoleScopes implements LegacyRendererInterface
{
    private ?array $websites = null;

    /**
     * @param string $renderer Class of Magento's Allowed Scopes cell renderer
     */
    public function __construct(
        private readonly CollectionFactory $storeGroups,
        private readonly string $renderer = ''
    ) {
    }

    public function supports(Column $column): bool
    {
        $renderer = $column->getRenderer();
        $class = $renderer instanceof InterceptorInterface ? get_parent_class($renderer) : $renderer::class;

        return $this->renderer !== '' && $class === $this->renderer && !$column->getIndex()
            && !$column->getFilter() && !$column->getSortable();
    }

    public function getCell(): string
    {
        return 'text';
    }

    public function value(Column $column, DataObject $item): string
    {
        if ($item->getData('gws_is_all')) {
            return (string) __('All');
        }

        $websiteIds = $this->ids($item->getData('gws_websites'));
        $groupIds = $websiteIds ? [] : $this->ids($item->getData('gws_store_groups'));
        $labels = [];
        foreach ($this->websites() as $websiteId => $website) {
            if (in_array($websiteId, $websiteIds, true)) {
                $labels[] = $website['name'];
                continue;
            }
            foreach ($website['groups'] as $groupId => $group) {
                if (in_array($groupId, $groupIds, true)) {
                    $labels[] = $website['name'] . ' / ' . $group;
                }
            }
        }

        return $labels ? implode(', ', $labels) : (string) __('None');
    }

    private function websites(): array
    {
        if ($this->websites === null) {
            $this->websites = [];
            foreach ($this->storeGroups->create() as $group) {
                $websiteId = (int) $group->getWebsiteId();
                $this->websites[$websiteId]['name'] ??= (string) $group->getWebsite()->getName();
                $this->websites[$websiteId]['groups'][(int) $group->getId()] = (string) $group->getName();
            }
        }

        return $this->websites;
    }

    private function ids(mixed $values): array
    {
        if (is_string($values)) {
            $values = $values === '' ? [] : explode(',', $values);
        }

        return is_array($values) ? array_values(array_map('intval', array_filter(
            $values,
            static fn (mixed $value): bool => (is_int($value) || is_string($value)) && ctype_digit((string) $value)
        ))) : [];
    }
}
