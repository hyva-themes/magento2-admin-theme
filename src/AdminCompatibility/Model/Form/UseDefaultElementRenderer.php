<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Reads a field renderer of a PHP form that prints the element's own control with a "Use Default Value" checkbox
 * beside it (`use_default[]`), as the gift wrapping and the customer attribute editors do.
 *
 * The renderer's own methods decide, as its template does: canDisplayUseDefault() shows the checkbox, usedDefault()
 * checks it, and a checked box leaves the control out of the post. `name` and `value` are the checkbox's name and
 * value as the template prints them, with the placeholders {name} (the element name), {suffix} (the form's field name
 * suffix) and {attribute_code} (the renderer's attribute code). Only the declared template is accepted.
 */
class UseDefaultElementRenderer implements LegacyElementAdapterInterface
{
    public function __construct(
        private readonly string $template,
        private readonly string $name = 'use_default[]',
        private readonly string $value = '{name}'
    ) {
    }

    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
    {
        $renderer = $element->getRenderer();
        if (!is_object($renderer) || !method_exists($renderer, 'getTemplate') || $renderer->getTemplate() !== $this->template
            || !method_exists($renderer, 'canDisplayUseDefault') || !method_exists($renderer, 'usedDefault')
            || !property_exists($renderer, '_element')
        ) {
            throw new LegacyFormRejected('form.legacy.element_renderer', [
                'element' => (string) $element->getId(), 'class' => is_object($renderer) ? $elements->className($renderer) : '',
            ]);
        }
        if ($element->getNoDisplay()) {
            return [];
        }
        $fields = $elements->stock($element);
        // render() would set the element and also disable it; the checkbox state is read without rendering.
        \Closure::bind(function (AbstractElement $element): void {
            $this->_element = $element;
        }, $renderer, $renderer::class)($element);
        if ($fields[0]['type'] === 'hidden' || !$renderer->canDisplayUseDefault()) {
            return $fields;
        }
        if ($element->getReadonly()) {
            // Magento shows a locked checkbox the native field has no form of.
            throw new LegacyFormRejected('form.legacy.element_renderer', [
                'element' => (string) $element->getId(), 'class' => $elements->className($renderer),
            ]);
        }
        $placeholders = [
            '{name}' => (string) $element->getName(),
            '{suffix}' => (string) $element->getForm()?->getFieldNameSuffix(),
            '{attribute_code}' => (string) $renderer->getAttributeCode(),
        ];
        // The renderer disabled the element while it uses the default (checkFieldDisable()); Magento's checkbox turns
        // it on again, as the native inherit fieldset does.
        $fields[0]['disabled'] = false;
        $fields[0]['inherit'] = [
            'name' => strtr($this->name, $placeholders),
            'value' => strtr($this->value, $placeholders),
            'checked' => (bool) $renderer->usedDefault(),
            'label' => (string) __('Use Default Value'),
            'groups' => [],
        ];
        return $fields;
    }
}
