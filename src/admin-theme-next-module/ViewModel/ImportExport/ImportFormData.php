<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\ImportExport;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\ImportExport\Model\Import;
use Magento\ImportExport\Model\Import\ErrorProcessing\ProcessingErrorAggregatorInterface;
use Magento\ImportExport\Model\Source\Import\Behavior\Factory as BehaviorFactory;
use Magento\ImportExport\Model\Source\Import\EntityFactory;

class ImportFormData implements ArgumentInterface
{
    public function __construct(
        private readonly Import $importModel,
        private readonly EntityFactory $entityFactory,
        private readonly BehaviorFactory $behaviorFactory,
        private readonly Import\ImageDirectoryBaseProvider $imagesDirectoryProvider
    ) {
    }

    /**
     * @return array<int, array{value:string, label:string}>
     */
    public function getEntities(): array
    {
        $result = [];
        foreach ($this->entityFactory->create()->toOptionArray() as $option) {
            if (!is_array($option) || !isset($option['value'], $option['label'])) {
                continue;
            }

            $result[] = [
                'value' => (string) $option['value'],
                'label' => (string) $option['label'],
            ];
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public function getEntityBehaviors(): array
    {
        $result = [];
        foreach ($this->importModel->getEntityBehaviors() as $entity => $behaviorConfig) {
            if (!is_array($behaviorConfig)) {
                continue;
            }

            $behaviorCode = $behaviorConfig['code'] ?? null;
            if (!is_string($behaviorCode) || $behaviorCode === '') {
                continue;
            }

            $result[(string) $entity] = $behaviorCode;
        }

        return $result;
    }

    /**
     * @return array<string, array<int, array{value:string, label:string}>>
     */
    public function getBehaviorOptionsByCode(): array
    {
        $result = [];
        foreach ($this->importModel->getUniqueEntityBehaviors() as $behaviorCode => $behaviorClass) {
            $options = [];
            foreach ($this->behaviorFactory->create((string) $behaviorClass)->toOptionArray() as $option) {
                if (!is_array($option) || !isset($option['value'], $option['label'])) {
                    continue;
                }

                $options[] = [
                    'value' => (string) $option['value'],
                    'label' => (string) $option['label'],
                ];
            }

            $result[(string) $behaviorCode] = $options;
        }

        return $result;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function getEntityBehaviorNotes(): array
    {
        $result = [];
        foreach ($this->importModel->getEntityBehaviors() as $entity => $behaviorConfig) {
            if (!is_array($behaviorConfig)) {
                continue;
            }

            $notes = $behaviorConfig['notes'] ?? null;
            $entityNotes = [];
            if (!is_array($notes)) {
                continue;
            }

            foreach ($notes as $behavior => $note) {
                $entityNotes[(string) $behavior] = (string) $note;
            }

            $result[(string) $entity] = $entityNotes;
        }

        return $result;
    }

    public function getValidateUrl(): string
    {
        return 'adminhtml/import/validate';
    }

    public function getStartUrl(): string
    {
        return 'adminhtml/import/start';
    }

    public function getDownloadSampleRoute(): string
    {
        return 'adminhtml/import/download';
    }

    public function getSourceFileFieldName(): string
    {
        return Import::FIELD_NAME_SOURCE_FILE;
    }

    public function getValidationStrategyFieldName(): string
    {
        return Import::FIELD_NAME_VALIDATION_STRATEGY;
    }

    public function getAllowedErrorCountFieldName(): string
    {
        return Import::FIELD_NAME_ALLOWED_ERROR_COUNT;
    }

    public function getFieldSeparatorFieldName(): string
    {
        return Import::FIELD_FIELD_SEPARATOR;
    }

    public function getMultiValueSeparatorFieldName(): string
    {
        return Import::FIELD_FIELD_MULTIPLE_VALUE_SEPARATOR;
    }

    public function getEmptyAttributeValueConstantFieldName(): string
    {
        return Import::FIELD_EMPTY_ATTRIBUTE_VALUE_CONSTANT;
    }

    public function getFieldsEnclosureFieldName(): string
    {
        return Import::FIELDS_ENCLOSURE;
    }

    public function getImagesFileDirectoryFieldName(): string
    {
        return Import::FIELD_NAME_IMG_FILE_DIR;
    }

    public function getImportIdsFieldName(): string
    {
        return Import::FIELD_IMPORT_IDS;
    }

    public function getImportHistoryIdFieldName(): string
    {
        return '_import_history_id';
    }

    public function getDefaultAllowedErrorCount(): int
    {
        return 10;
    }

    public function getDefaultFieldSeparator(): string
    {
        return ',';
    }

    public function getDefaultMultiValueSeparator(): string
    {
        return Import::DEFAULT_GLOBAL_MULTI_VALUE_SEPARATOR;
    }

    public function getDefaultEmptyAttributeValueConstant(): string
    {
        return Import::DEFAULT_EMPTY_ATTRIBUTE_VALUE_CONSTANT;
    }

    /**
     * @return array<int, array{value:string, label:string}>
     */
    public function getValidationStrategies(): array
    {
        return [
            [
                'value' => ProcessingErrorAggregatorInterface::VALIDATION_STRATEGY_STOP_ON_ERROR,
                'label' => (string) __('Stop on Error'),
            ],
            [
                'value' => ProcessingErrorAggregatorInterface::VALIDATION_STRATEGY_SKIP_ERRORS,
                'label' => (string) __('Skip error entries'),
            ],
        ];
    }

    public function getImagesDirectoryRelativePath(): string
    {
        return $this->imagesDirectoryProvider->getDirectoryRelativePath();
    }
}
