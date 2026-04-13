<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\ViewModel\SystemConfig;

use Magento\Config\Block\System\Config\Edit;
use Magento\Config\Block\System\Config\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class FormData implements ArgumentInterface
{
    private const INIT_FLAG = 'hyva_system_config_form_initialized';
    private const TEMPLATE_PATH_FIELDSET = 'Magento_Config::system/config/fieldset.phtml';
    private const TEMPLATE_PATH_FIELD = 'Magento_Config::system/config/field.phtml';

    public function getFormBlock(Edit $block): ?Form
    {
        $formBlock = $block->getChildBlock('form');
        if (!$formBlock instanceof Form) {
            return null;
        }
        if (!$formBlock->getData(self::INIT_FLAG)) {
            $formBlock->initForm();
            $formBlock->setData(self::INIT_FLAG, true);
        }

        return $formBlock;
    }

    /**
     * @return Fieldset[]
     */
    public function getFieldsets(Edit $block): array
    {
        $formBlock = $this->getFormBlock($block);
        if (!$formBlock || !$formBlock->getForm()) {
            return [];
        }

        return array_values(iterator_to_array($formBlock->getForm()->getElements()));
    }

    public function getDependenceHtml(Edit $block): string
    {
        $formBlock = $this->getFormBlock($block);
        if (!$formBlock) {
            return '';
        }

        return (string) $formBlock->getChildHtml('element_dependence');
    }

    public function isFieldset(mixed $element): bool
    {
        return $element instanceof Fieldset;
    }

    public function isField(mixed $element): bool
    {
        return $element instanceof AbstractElement && !$element instanceof Fieldset;
    }

    public function getFieldsetElements(Fieldset $fieldset): array
    {
        return array_values(iterator_to_array($fieldset->getElements()));
    }

    public function getInheritNamePrefix(AbstractElement $field): string
    {
        return (string) preg_replace('#\\[value\\](\\[\\])?$#', '', (string) $field->getName());
    }

    public function shouldShowInherit(AbstractElement $field): bool
    {
        return (bool) (
            $field->getCanUseWebsiteValue()
            || $field->getCanUseDefaultValue()
            || $field->getCanRestoreToDefault()
        );
    }

    public function getInheritLabel(AbstractElement $field): string
    {
        if ($field->getCanUseWebsiteValue()) {
            return (string) __('Use Website');
        }
        if ($field->getCanUseDefaultValue()) {
            return (string) __('Use Default');
        }

        return (string) __('Use system value');
    }

    public function renderFieldset(AbstractBlock $parentBlock, Fieldset $fieldset): string
    {
        return (string) $parentBlock->getLayout()
            ->createBlock(Template::class)
            ->setTemplate(self::TEMPLATE_PATH_FIELDSET)
            ->setData(
                [
                'view_model' => $this,
                'fieldset' => $fieldset,
                ]
            )->toHtml();
    }

    public function renderField(AbstractBlock $parentBlock, AbstractElement $field): string
    {
        return (string) $parentBlock->getLayout()
            ->createBlock(Template::class)
            ->setTemplate(self::TEMPLATE_PATH_FIELD)
            ->setData(
                [
                'view_model' => $this,
                'field' => $field,
                ]
            )->toHtml();
    }

    public function getElementHtml(AbstractElement $field): string
    {
        $value = $field->getValue();
        if (is_array($value)) {
            $field->setValue($this->normalizeArrayValues($value));
        }

        return (string) $field->getElementHtml();
    }

    private function normalizeArrayValues(array $values): array
    {
        $normalized = [];
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $normalized[$key] = (string) json_encode($value);
                continue;
            }
            if (is_bool($value)) {
                $normalized[$key] = $value ? '1' : '0';
                continue;
            }
            if ($value === null) {
                $normalized[$key] = '';
                continue;
            }
            $normalized[$key] = (string) $value;
        }

        return $normalized;
    }
}
