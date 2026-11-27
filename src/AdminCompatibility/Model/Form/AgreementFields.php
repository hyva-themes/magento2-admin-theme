<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Store\Switcher\Form\Renderer\Fieldset\Element as StoreRenderer;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Editor;
use Magento\Framework\Data\Form\Element\Multiselect;
use Magento\PageBuilder\Block\Element\Editor as PageBuilderEditor;

class AgreementFields extends LegacyFields
{
    public function field(AbstractElement $element): ?array
    {
        $name = $element->getName();
        $field = clone $element;
        if ($field instanceof Editor && in_array($name, ['checkbox_text', 'content'], true)) {
            if (!in_array($field::class, [
                Editor::class, Editor::class . '\\Interceptor',
                PageBuilderEditor::class, PageBuilderEditor::class . '\\Interceptor',
            ], true)
                || $field->getType() !== 'textarea' || $field->isEnabled()
                || !in_array($field->getStyle(), [null, '', 'height:24em;'], true)
            ) {
                return null;
            }
            $field->unsetData('style');
        } elseif ($field instanceof Multiselect && $name === 'stores[]') {
            $renderer = $field->getRenderer();
            if (!$renderer instanceof StoreRenderer
                || !in_array($renderer::class, [StoreRenderer::class, StoreRenderer::class . '\\Interceptor'], true)
                || $renderer->getTemplate() !== 'Magento_Backend::store/switcher/form/renderer/fieldset/element.phtml'
            ) {
                return null;
            }
        } elseif ($field->getType() === 'hidden' && $name === 'stores[]') {
            $field->setName('stores');
            $data = parent::field($field);
            if ($data !== null) {
                $data['name'] = $name;
            }

            return $data;
        } elseif ($name === 'content_height' && $field->getType() === 'text') {
            $classes = preg_split('/\s+/', trim((string) $field->getClass()), -1, PREG_SPLIT_NO_EMPTY);
            if (in_array('validate-css-length', $classes, true)) {
                $field->setClass(implode(' ', array_diff($classes, ['validate-css-length'])));
                $data = parent::field($field);
                if ($data !== null) {
                    $data['validation']['validate-css-length'] = true;
                }

                return $data;
            }
        }

        return parent::field($field);
    }
}
