<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\ProductBulkAttribute;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Block\Adminhtml\Form\Renderer\Fieldset\Element as Renderer;
use Magento\Catalog\Block\Adminhtml\Product\Helper\Form\Boolean;
use Magento\Catalog\Block\Adminhtml\Product\Helper\Form\Price;
use Magento\Catalog\Block\Adminhtml\Product\Helper\Form\Weight;
use Magento\Directory\Helper\Data as Directory;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Date;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Data\Form\Element\Multiselect;
use Magento\Framework\Data\Form\Element\Renderer\RendererInterface;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\Data\Form\Element\Textarea;

class Attributes
{
    public function __construct(
        private readonly LegacyFields $fields,
        private readonly Directory $directory
    ) {
    }

    public function translate(Form $form): ?array
    {
        $fieldset = $form->getElement('fields');
        if (!$fieldset instanceof Fieldset || count(iterator_to_array($form->getElements())) !== 1
            || !$fieldset->getRenderer() instanceof RendererInterface
        ) {
            return null;
        }
        $fields = [];
        foreach ($fieldset->getElements() as $element) {
            if ($element->getNoDisplay()) {
                continue;
            }
            $field = $this->field($element, $fieldset->getRenderer());
            if ($field === null) {
                return null;
            }
            $fields[] = $field;
            if ($element instanceof Weight) {
                $code = ProductAttributeInterface::CODE_HAS_WEIGHT;
                $fields[] = array_replace($field, [
                    'id' => 'bulk-attribute-' . $code,
                    'scope' => $code,
                    'name' => 'attributes[' . $code . ']',
                    'label' => __('Does this have a weight?'),
                    'notice' => '',
                    'type' => 'select',
                    'value' => (int) $form->getDataObject()->getTypeInstance()->hasWeight(),
                    'options' => self::yesNo(),
                    'validation' => [],
                ]);
            }
        }

        return $fields;
    }

    private function field(AbstractElement $element, RendererInterface $formRenderer): ?array
    {
        $parent = get_parent_class($element);
        $class = $element::class === $parent . '\\Interceptor' ? $parent : $element::class;
        $renderer = $element->getRenderer();
        $code = $element->getId();
        if (!in_array($class, [Text::class, Textarea::class, Select::class, Multiselect::class,
            Date::class, Boolean::class, Price::class, Weight::class], true)
            || !is_string($code) || !preg_match('/\A[a-z0-9_]+\z/', $code)
            || $element->getName() !== 'attributes[' . $code . ']' . ($element instanceof Multiselect ? '[]' : '')
            || !$renderer instanceof Renderer
            || !in_array($renderer::class, [Renderer::class, Renderer::class . '\\Interceptor'], true)
            || $renderer->getTemplate() !== 'Magento_Catalog::catalog/form/renderer/fieldset/element.phtml'
            || $element->getAfterElementJs() || $element->getToggleCode()
            || !$this->hasChangeToggle((string) $element->getData('after_element_html'), $code)
        ) {
            return null;
        }
        $stockRenderer = clone $renderer;
        $stockRenderer->setTemplate('')->render($element);
        if ($stockRenderer->canDisplayUseDefault()) {
            return null;
        }
        $scope = trim((string) $stockRenderer->getScopeLabel(), '[]');
        $control = clone $element;
        $control->setRenderer($formRenderer)->setAfterElementHtml('')->setEntityAttribute(null);
        if ($element instanceof Select && is_array($element->getValues())) {
            $control->setValues(array_map(static function ($option) {
                if (is_array($option)) {
                    foreach (['is_default', 'is_region_visible', 'is_region_required', 'is_zipcode_optional'] as $flag) {
                        if (is_bool($option[$flag] ?? null)) {
                            unset($option[$flag]);
                        }
                    }
                }

                return $option;
            }, $element->getValues()));
        }
        $field = $this->fields->field($control);
        if ($field === null) {
            return null;
        }
        $field['id'] = 'bulk-attribute-' . $code;
        $field['scope'] = $code;
        $field['scopeLabel'] = $scope;
        if ($element instanceof Date) {
            if ($field['value'] !== '' || !$element->getDateFormat()) {
                return null;
            }
            $field['type'] = $element->getTimeFormat() ? 'datetime-local' : 'date';
        }
        if ($element instanceof Weight) {
            $field['notice'] = trim($field['notice'] . ' ' . $this->directory->getWeightUnit());
        } elseif ($element instanceof Price) {
            $addon = substr($element->getAfterElementHtml(), strlen((string) $element->getData('after_element_html')));
            $notice = strip_tags(preg_replace('~<script\b.*?</script>~s', '', $addon));
            $field['notice'] = trim($field['notice'] . ' ' . $notice);
        }

        return $field;
    }

    private function hasChangeToggle(string $html, string $code): bool
    {
        return str_starts_with($html, '<span class="attribute-change-checkbox">')
            && substr_count($html, '<input ') === 1 && substr_count($html, '<script ') === 1
            && str_contains($html, 'name="toggle_' . $code . '"')
            && str_contains($html, 'toogleFieldEditMode(this, \'' . $code . '\');')
            && str_ends_with($html, '</script>');
    }

    public static function yesNo(): array
    {
        return [['value' => '0', 'label' => __('No')], ['value' => '1', 'label' => __('Yes')]];
    }
}
