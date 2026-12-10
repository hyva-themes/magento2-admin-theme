<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Rma;

/**
 * Reads one cell of Magento's Return Items grid, as its column renderer printed it, into native parts.
 *
 * The stock renderers decide per item status whether a value is text or a control, which options a status select
 * offers and which quantity inputs are disabled. The native page shows exactly those controls with Magento's names
 * and values, so it posts what the original grid posts. Markup outside the stock shapes returns null.
 */
class ReturnItemCells
{
    private const VALIDATION = ['required-entry' => 'required', 'validate-greater-than-zero' => 'positive'];
    private const LINKS = [
        'action-item-details' => 'details',
        'action-item-split-line' => 'split',
        'item_reason_other' => 'reasonOther',
    ];

    /**
     * @return list<array<string, mixed>>|null
     */
    public function parse(string $html): ?array
    {
        $html = trim($html);
        if ($html === '') {
            return [];
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="utf-8"?><div>' . $html . '</div>',
                LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $loaded ? $document->getElementsByTagName('div')->item(0) : null;
        if (!$root instanceof \DOMElement) {
            return null;
        }

        $parts = [];
        foreach ($root->childNodes as $node) {
            $part = $this->part($node);
            if ($part === null) {
                return null;
            }
            if ($part !== []) {
                $parts[] = $part;
            }
        }
        return $parts;
    }

    private function part(\DOMNode $node): ?array
    {
        if ($node instanceof \DOMText) {
            $text = trim(str_replace("\u{a0}", ' ', $node->textContent));
            return $text === '' ? [] : ['type' => 'text', 'text' => $text];
        }
        if ($node instanceof \DOMComment) {
            return [];
        }
        if (!$node instanceof \DOMElement) {
            return null;
        }
        return match (strtolower($node->tagName)) {
            'input' => $this->input($node),
            'select' => $this->select($node),
            'a' => $this->link($node),
            default => null,
        };
    }

    private function input(\DOMElement $input): ?array
    {
        $type = strtolower($input->getAttribute('type') ?: 'text');
        $name = $input->getAttribute('name');
        if (!in_array($type, ['text', 'hidden'], true) || $name === ''
            || !$this->allows($input, ['type', 'name', 'value', 'class', 'id', 'disabled', 'maxlength', 'style'])
        ) {
            return null;
        }
        $style = preg_replace('/\s+/', '', strtolower($input->getAttribute('style')));
        if (!in_array($style, ['', 'display:none', 'display:none;'], true)) {
            return null;
        }
        $rules = $this->rules($input);
        if ($rules === null) {
            return null;
        }

        return [
            'type' => $type === 'hidden' ? 'hidden' : 'input',
            'name' => $name,
            'value' => $input->getAttribute('value'),
            'id' => $input->getAttribute('id'),
            'disabled' => $input->hasAttribute('disabled'),
            'concealed' => $style !== '',
            'maxlength' => (int) $input->getAttribute('maxlength') ?: null,
            'rules' => $rules,
        ];
    }

    private function select(\DOMElement $select): ?array
    {
        $name = $select->getAttribute('name');
        if ($name === '' || $select->hasAttribute('multiple')
            || !$this->allows($select, ['name', 'class', 'id', 'disabled'])
        ) {
            return null;
        }
        $rules = $this->rules($select);
        if ($rules === null) {
            return null;
        }
        $options = [];
        $value = null;
        foreach ($select->childNodes as $child) {
            if ($child instanceof \DOMText && trim($child->textContent) === '') {
                continue;
            }
            if (!$child instanceof \DOMElement || strtolower($child->tagName) !== 'option'
                || !$this->allows($child, ['value', 'selected'])
            ) {
                return null;
            }
            $option = ['value' => $child->getAttribute('value'), 'label' => trim($child->textContent)];
            $options[] = $option;
            if ($child->hasAttribute('selected')) {
                $value = $option['value'];
            }
        }
        if (!$options) {
            return null;
        }

        return [
            'type' => 'select',
            'name' => $name,
            // A select without a selected option shows, and posts, its first option.
            'value' => $value ?? $options[0]['value'],
            'options' => $options,
            'disabled' => $select->hasAttribute('disabled'),
            'rules' => $rules,
        ];
    }

    private function link(\DOMElement $link): ?array
    {
        if (!$this->allows($link, ['class', 'id', 'disabled', 'status_depended', 'href'])
            || !in_array($link->getAttribute('href'), ['', '#'], true)
            || $link->getElementsByTagName('*')->length > 0
        ) {
            return null;
        }
        $classes = $this->classes($link);
        $actions = array_values(array_intersect_key(self::LINKS, array_flip($classes)));
        if (count($actions) !== 1) {
            return null;
        }

        return [
            'type' => 'link',
            'action' => $actions[0],
            'label' => trim($link->textContent),
            'disabled' => $link->hasAttribute('disabled') || in_array('disabled', $classes, true),
        ];
    }

    /**
     * @return list<string>|null
     */
    private function rules(\DOMElement $element): ?array
    {
        return $this->classRules($element->getAttribute('class'));
    }

    /**
     * The validation of a class attribute: Magento's classes the native page applies, or null for one it does not know.
     *
     * @return list<string>|null
     */
    public function classRules(string $classes): ?array
    {
        $rules = [];
        foreach (array_filter(preg_split('/\s+/', $classes) ?: []) as $class) {
            if (isset(self::VALIDATION[$class])) {
                $rules[] = self::VALIDATION[$class];
            } elseif (str_starts_with($class, 'validate-') || str_starts_with($class, 'required')) {
                return null;
            }
        }
        return $rules;
    }

    /**
     * @return list<string>
     */
    private function classes(\DOMElement $element): array
    {
        return array_values(array_filter(preg_split('/\s+/', $element->getAttribute('class')) ?: []));
    }

    private function allows(\DOMElement $element, array $attributes): bool
    {
        foreach ($element->attributes as $attribute) {
            if (!in_array(strtolower($attribute->name), $attributes, true)) {
                return false;
            }
        }
        return true;
    }
}
