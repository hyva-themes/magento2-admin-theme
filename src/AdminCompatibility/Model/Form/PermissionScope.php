<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\Template;

class PermissionScope
{
    public function __construct(
        private readonly array $templates = [],
        private readonly array $fieldNames = []
    ) {
    }

    public function submitted(array $post): ?array
    {
        if (!$this->fieldNames) {
            return null;
        }
        $mode = $post[$this->fieldNames['mode']] ?? null;
        if (($post[$this->fieldNames['submitted']] ?? null) !== '1' || !is_string($mode)) {
            return null;
        }

        return [
            'mode' => $mode,
            'websites' => $this->ids($post[$this->fieldNames['websites']] ?? null),
            'stores' => $this->ids($post[$this->fieldNames['stores']] ?? null),
        ];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared permission draft projection.
    public static function restore(?array $scope, ?array $draft): ?array
    {
        if (!$scope || !isset($draft['mode'], $scope['optionLabels'][$draft['mode']])) {
            return $scope;
        }
        $storeIds = [];
        foreach ($scope['websites'] as $website) {
            foreach ($website['groups'] as $group) {
                array_push($storeIds, ...array_column($group['stores'], 'id'));
            }
        }
        $scope['mode'] = $draft['mode'];
        $scope['selectedWebsites'] = array_intersect($draft['websites'], array_column($scope['websites'], 'id'));
        $scope['selectedStores'] = array_intersect($draft['stores'], $storeIds);

        return $scope;
    }

    public function prepare(mixed $block): ?array
    {
        if (!$block instanceof Template) {
            return null;
        }
        $class = str_ends_with($block::class, '\\Interceptor') ? get_parent_class($block) : $block::class;
        if (!isset($this->templates[$class]) || $block->getTemplate() !== $this->templates[$class]
            || $block->getLayout()->getChildNames($block->getNameInLayout())
        ) {
            return null;
        }
        $options = $block->getModeOptions();
        $mode = $block->getSelectedMode();
        if (!isset($options[$mode])) {
            return null;
        }

        return [
            'title' => $block->getTabTitle(),
            'intro' => $block->getIntroText(),
            'summary' => $block->getEffectiveScopeSummary(),
            'submittedName' => $block->getSubmittedFieldName(),
            'modeName' => $block->getModeFieldName(),
            'optionLabels' => $options,
            'mode' => $mode,
            'websiteMode' => $block->getWebsiteMode(),
            'storeMode' => $block->getStoreMode(),
            'websiteName' => $block->getWebsitesFieldName() . '[]',
            'storeName' => $block->getStoresFieldName() . '[]',
            'websites' => $block->getWebsiteStructure(),
            'selectedWebsites' => $block->getSelectedWebsiteIds(),
            'selectedStores' => $block->getSelectedStoreIds(),
        ];
    }

    private function ids(mixed $values): array
    {
        return is_array($values) ? array_values(array_unique(array_map('intval', array_filter(
            $values,
            static fn (mixed $value): bool => (is_string($value) || is_int($value))
                && ctype_digit((string) $value) && (int) $value > 0
        )))) : [];
    }
}
