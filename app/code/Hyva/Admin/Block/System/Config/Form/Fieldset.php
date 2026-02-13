<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\Admin\Block\System\Config\Form;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset as FieldsetElement;
use Magento\Framework\View\Helper\Js;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

class Fieldset extends \Magento\Config\Block\System\Config\Form\Fieldset
{
    private const TEMPLATE = 'Hyva_Admin::system/config/form/fieldset.phtml';

    /**
     * Local renderer reference because parent property is private.
     *
     * @var SecureHtmlRenderer
     */
    private SecureHtmlRenderer $hyvaSecureRenderer;

    public function __construct(
        Context $context,
        Session $authSession,
        Js $jsHelper,
        array $data = [],
        ?SecureHtmlRenderer $secureHtmlRenderer = null
    ) {
        parent::__construct($context, $authSession, $jsHelper, $data, $secureHtmlRenderer);
        $this->hyvaSecureRenderer = $secureHtmlRenderer ?? ObjectManager::getInstance()->get(SecureHtmlRenderer::class);
    }

    protected function _getFrontendClass($element)
    {
        $group = $element->getGroup();
        $cssClass = isset($group['fieldset_css']) ? (string) $group['fieldset_css'] : '';

        $base = 'section-config overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm';

        return trim($base . ($cssClass !== '' ? ' ' . $cssClass : ''));
    }

    public function render(AbstractElement $element)
    {
        $this->setElement($element);
        return $this->getTemplateBlock($element)->toHtml();
    }

    public function getFrontendClassForTemplate(AbstractElement $element): string
    {
        return $this->_getFrontendClass($element);
    }

    public function getFieldsetCssForTemplate(): string
    {
        return $this->_getFieldsetCss();
    }

    public function isCollapseStateForTemplate(AbstractElement $element): bool
    {
        return (bool) $this->_isCollapseState($element);
    }

    public function hasUseDefaultColumn(): bool
    {
        return (bool) ($this->getRequest()->getParam('website') || $this->getRequest()->getParam('store'));
    }

    public function getToggleLinkJs(AbstractElement $element): string
    {
        return $this->hyvaSecureRenderer->renderEventListenerAsTag(
            'onclick',
            'event.preventDefault();'
            . "Fieldset.toggleCollapse('" . $element->getHtmlId() . "', '" . $this->_urlBuilder->getUrl('*/*/state') . "'); return false;",
            'a#' . $element->getHtmlId() . '-head'
        );
    }

    public function getVisibilityStyleTag(AbstractElement $field): string
    {
        return $this->renderVisibilityTag($field);
    }

    public function getExtraJsForTemplate(AbstractElement $element): string
    {
        return $this->_getExtraJs($element);
    }

    public function getChildrenElementsForTemplate(AbstractElement $element): array
    {
        $children = [];
        foreach ($element->getElements() as $field) {
            $children[] = $field;
        }

        return $children;
    }

    public function isNestedFieldset($field): bool
    {
        return $field instanceof FieldsetElement;
    }

    public function getFieldTooltipStyleTag(string $fieldId): string
    {
        return $this->hyvaSecureRenderer->renderStyleAsTag('display:none;', '#row_' . $fieldId . '_comment');
    }

    /**
     * Mirror core logic to hide dependent groups during initial render.
     */
    private function renderVisibilityTag(AbstractElement $field): string
    {
        $elementId = '';
        $styleTag = '';

        if (!empty($field->getFieldConfig()['depends']['fields'])) {
            $elementId = '#row_' . $field->getHtmlId();
        } elseif (!empty($field->getGroup()['depends']['fields'])) {
            $elementId = '#' . $field->getHtmlId() . '-head';
        }

        if ($elementId !== '') {
            $styleTag = $this->hyvaSecureRenderer->renderStyleAsTag('display: none;', $elementId);
        }

        return $styleTag;
    }

    private function getTemplateBlock(AbstractElement $element): Template
    {
        /** @var Template $templateBlock */
        $templateBlock = $this->getLayout()->createBlock(Template::class);
        $templateBlock->setTemplate(self::TEMPLATE);
        $templateBlock->setData('renderer', $this);
        $templateBlock->setData('element', $element);

        return $templateBlock;
    }
}
