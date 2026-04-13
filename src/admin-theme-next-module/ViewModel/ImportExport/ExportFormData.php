<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\ImportExport;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\ImportExport\Model\Export;
use Magento\ImportExport\Model\Source\Export\EntityFactory;
use Magento\ImportExport\Model\Source\Export\FormatFactory;

class ExportFormData implements ArgumentInterface
{
    public function __construct(
        private readonly EntityFactory $entityFactory,
        private readonly FormatFactory $formatFactory
    ) {
    }

    /**
     * @return array<int, array{value:string, label:string}>
     */
    public function getEntities(): array
    {
        return $this->normalizeOptions($this->entityFactory->create()->toOptionArray());
    }

    /**
     * @return array<int, array{value:string, label:string}>
     */
    public function getFileFormats(): array
    {
        return $this->normalizeOptions($this->formatFactory->create()->toOptionArray());
    }

    public function getGetFilterRoute(): string
    {
        return 'adminhtml/export/getFilter';
    }

    public function getExportRoute(): string
    {
        return 'adminhtml/export/export';
    }

    public function getFieldsEnclosureFieldName(): string
    {
        return Export::FIELDS_ENCLOSURE;
    }

    public function getFilterElementGroupName(): string
    {
        return Export::FILTER_ELEMENT_GROUP;
    }

    /**
     * @param  array<mixed> $options
     * @return array<int, array{value:string, label:string}>
     */
    private function normalizeOptions(array $options): array
    {
        $result = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['value'], $option['label'])) {
                continue;
            }

            if (is_array($option['value'])) {
                continue;
            }

            $result[] = [
                'value' => (string) $option['value'],
                'label' => (string) $option['label'],
            ];
        }

        return $result;
    }
}
