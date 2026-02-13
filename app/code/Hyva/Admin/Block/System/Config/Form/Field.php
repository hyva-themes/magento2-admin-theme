<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\Admin\Block\System\Config\Form;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

class Field extends \Magento\Config\Block\System\Config\Form\Field
{
    protected $_template = 'Hyva_Admin::system/config/form/field.phtml';
    private const CONTROL_TEMPLATE_INPUT = 'Hyva_Admin::system/config/form/control/input.phtml';
    private const CONTROL_TEMPLATE_TEXTAREA = 'Hyva_Admin::system/config/form/control/textarea.phtml';
    private const CONTROL_TEMPLATE_SELECT = 'Hyva_Admin::system/config/form/control/select.phtml';
    private const CONTROL_TEMPLATE_MULTISELECT = 'Hyva_Admin::system/config/form/control/multiselect.phtml';
    private const CONTROL_TEMPLATE_FALLBACK = 'Hyva_Admin::system/config/form/control/fallback.phtml';
    private const DEFAULT_TYPE_TEMPLATE_MAP = [
        'text' => self::CONTROL_TEMPLATE_INPUT,
        'password' => self::CONTROL_TEMPLATE_INPUT,
        'hidden' => self::CONTROL_TEMPLATE_INPUT,
        'textarea' => self::CONTROL_TEMPLATE_TEXTAREA,
        'select' => self::CONTROL_TEMPLATE_SELECT,
    ];

    /**
     * Local renderer reference because parent property is private.
     *
     * @var SecureHtmlRenderer
     */
    private SecureHtmlRenderer $hyvaSecureRenderer;
    private array $typeTemplateMap;
    private array $frontendModelTemplateMap;

    public function __construct(
        Context $context,
        array $data = [],
        ?SecureHtmlRenderer $secureHtmlRenderer = null,
        array $typeTemplateMap = [],
        array $frontendModelTemplateMap = []
    ) {
        parent::__construct($context, $data, $secureHtmlRenderer);
        $this->hyvaSecureRenderer = $secureHtmlRenderer ?? ObjectManager::getInstance()->get(SecureHtmlRenderer::class);
        $this->typeTemplateMap = array_replace(self::DEFAULT_TYPE_TEMPLATE_MAP, $typeTemplateMap);
        $this->frontendModelTemplateMap = $frontendModelTemplateMap;
    }

    public function render(AbstractElement $element)
    {
        $isCheckboxRequired = $this->isInheritCheckboxRequired($element);

        if ($element->getInherit() == 1 && $isCheckboxRequired) {
            $element->setDisabled(true);
        }

        if ($element->getIsDisableInheritance()) {
            $element->setReadonly(true);
        }

        $this->applyUtilityClasses($element);
        $this->setData('config_element', $element);
        $this->setData('config_is_checkbox_required', $isCheckboxRequired);

        return $this->toHtml();
    }

    public function getConfigElement(): ?AbstractElement
    {
        return $this->getData('config_element');
    }

    public function isCheckboxRequired(): bool
    {
        return (bool) $this->getData('config_is_checkbox_required');
    }

    public function isInheritCheckboxRequired(AbstractElement $element): bool
    {
        return (bool) (
            $element->getCanUseWebsiteValue()
            || $element->getCanUseDefaultValue()
            || $element->getCanRestoreToDefault()
        );
    }

    public function getScopeLabelAttr(AbstractElement $element): string
    {
        if ($element->getScope() && false == $this->_storeManager->isSingleStoreMode()) {
            return ' data-config-scope="' . $element->getScopeLabel() . '"';
        }

        return '';
    }

    public function getElementInputHtml(AbstractElement $element): string
    {
        return $this->renderControlTemplate($element);
    }

    public function getInheritCheckboxLabel(AbstractElement $element): string
    {
        if ($element->getCanUseWebsiteValue()) {
            return (string) __('Use Website');
        }
        if ($element->getCanUseDefaultValue()) {
            return (string) __('Use Default');
        }

        return (string) __('Use system value');
    }

    public function getInheritNamePrefix(AbstractElement $element): string
    {
        return (string) preg_replace('#\\[value\\](\\[\\])?$#', '', $element->getName());
    }

    public function getInheritCheckedAttr(AbstractElement $element): string
    {
        return $element->getInherit() == 1 ? 'checked="checked"' : '';
    }

    public function getInheritDisabledAttr(AbstractElement $element): string
    {
        return $element->getIsDisableInheritance() ? ' disabled="disabled" readonly="1"' : '';
    }

    public function getInheritToggleJs(AbstractElement $element): string
    {
        return $this->hyvaSecureRenderer->renderEventListenerAsTag(
            'onclick',
            'toggleValueElements(this, Element.previous(this.parentNode))',
            'input#' . $element->getHtmlId() . '_inherit'
        );
    }

    public function getHintStyleJs(AbstractElement $element): string
    {
        return $this->hyvaSecureRenderer->renderStyleAsTag(
            'display: none;',
            'div#hint_' . $element->getHtmlId()
        );
    }

    private function applyUtilityClasses(AbstractElement $element): void
    {
        $type = (string) $element->getType();
        if ($type === 'hidden') {
            return;
        }

        $base = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none';
        $existing = trim((string) $element->getClass());
        $element->setClass(trim($existing . ' ' . $base));
    }

    public function getControlAttributes(AbstractElement $element): string
    {
        return (string) $element->serialize($element->getHtmlAttributes());
    }

    public function getInputType(AbstractElement $element): string
    {
        $type = (string) $element->getType();
        if ($type === 'password' || $type === 'hidden') {
            return $type;
        }

        return 'text';
    }

    public function getInputValue(AbstractElement $element): string
    {
        return (string) $element->getEscapedValue();
    }

    public function getTextareaValue(AbstractElement $element): string
    {
        return (string) $element->getEscapedValue();
    }

    public function getSelectedValues(AbstractElement $element): array
    {
        $value = $element->getValue();
        if (is_array($value)) {
            return array_map('strval', $value);
        }
        if ($value === null || $value === '') {
            return [];
        }

        return array_map('strval', explode(',', (string) $value));
    }

    public function getNormalizedOptions(AbstractElement $element): array
    {
        $values = $element->getValues();
        if (!is_array($values)) {
            return [];
        }

        return $values;
    }

    public function isOptionSelected(array $option, array $selectedValues): bool
    {
        if (!array_key_exists('value', $option) || is_array($option['value'])) {
            return false;
        }

        return in_array((string) $option['value'], $selectedValues, true);
    }

    public function isMultiselectCanBeEmpty(AbstractElement $element): bool
    {
        return (bool) $element->getCanBeEmpty();
    }

    public function isElementDisabled(AbstractElement $element): bool
    {
        return (bool) $element->getData('disabled');
    }

    public function getRawElementName(AbstractElement $element): string
    {
        return (string) $element->getData('name');
    }

    private function renderControlTemplate(AbstractElement $element): string
    {
        $template = $this->resolveControlTemplate($element);
        $templateBlock = $this->getLayout()->createBlock(Template::class);
        $templateBlock->setTemplate($template);
        $templateBlock->setData('renderer', $this);
        $templateBlock->setData('element', $element);

        return $templateBlock->toHtml();
    }

    private function resolveControlTemplate(AbstractElement $element): string
    {
        $explicitTemplate = $this->getExplicitControlTemplate($element);
        if ($explicitTemplate !== null) {
            return $explicitTemplate;
        }

        $frontendModel = $this->getFrontendModelClass($element);
        if ($frontendModel && isset($this->frontendModelTemplateMap[$frontendModel])) {
            return (string) $this->frontendModelTemplateMap[$frontendModel];
        }

        $type = (string) $element->getType();
        $extType = (string) $element->getExtType();

        if ($type === 'select' && $extType === 'multiple') {
            return self::CONTROL_TEMPLATE_MULTISELECT;
        }
        if (isset($this->typeTemplateMap[$type])) {
            return (string) $this->typeTemplateMap[$type];
        }

        return self::CONTROL_TEMPLATE_FALLBACK;
    }

    private function getFrontendModelClass(AbstractElement $element): ?string
    {
        $fieldConfig = $element->getData('field_config');
        if (!is_array($fieldConfig)) {
            return null;
        }

        $frontendModel = $fieldConfig['frontend_model'] ?? null;
        if (!is_string($frontendModel) || trim($frontendModel) === '') {
            return null;
        }

        return trim($frontendModel);
    }

    private function getExplicitControlTemplate(AbstractElement $element): ?string
    {
        $template = $element->getData('hyva_control_template');
        if (is_string($template) && trim($template) !== '') {
            return trim($template);
        }

        $fieldConfig = $element->getData('field_config');
        if (is_array($fieldConfig)) {
            $template = $fieldConfig['hyva_control_template'] ?? null;
            if (is_string($template) && trim($template) !== '') {
                return trim($template);
            }
        }

        return null;
    }
}
