<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Rule\Model\AbstractModel as RuleModel;

/**
 * Reads the condition tree of a Magento rule (Magento\Rule\Model\AbstractModel) that a discovered PHP form shows
 * through a conditions renderer, such as the conditions of target rules, email reminders and customer segments.
 *
 * Magento draws each condition from its own form elements: hidden inputs for the type and attribute, a select or input
 * per parameter and the sentence text between them. The tree is read from that markup, rendered with the rule's own
 * condition models on a separate form, so the native editor posts exactly the names and values Magento's editor posts.
 * A new condition comes from the rule's own newConditionHtml action and is read the same way in the browser
 * (rule-conditions.js). Anything else in the markup rejects the form with `form.legacy.rule_conditions`.
 */
class RuleConditionsElement implements LegacyElementAdapterInterface
{
    public const TYPE = 'rule_conditions';
    private const RULE_MODEL = RuleModel::class;
    private const TEMPLATE = 'Hyva_AdminCompatibility::form/rule-conditions.phtml';

    /**
     * @param array<string, string> $trees renderer class => the rule's tree it draws: "conditions" or "actions"
     */
    public function __construct(private readonly array $trees = [])
    {
    }

    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
    {
        $renderer = $element->getRenderer();
        $prefix = $renderer ? ($this->trees[$elements->className($renderer)] ?? null) : null;
        $rule = $element->getData('rule');
        $id = (string) $element->getId();
        $reject = static fn (string $detail): LegacyFormRejected =>
            new LegacyFormRejected('form.legacy.rule_conditions', ['element' => $id, 'detail' => $detail]);
        if (!in_array($prefix, ['conditions', 'actions'], true) || (string) $element->getData('name') !== $prefix) {
            throw $reject('renderer');
        }
        if (!is_object($rule) || !is_a($rule, self::RULE_MODEL)) {
            throw $reject('rule');
        }
        $container = $element->getContainer();
        $url = $container && $container->getRenderer() ? $container->getRenderer()->getData('new_child_url') : null;
        if (!is_string($url) || $url === '') {
            throw $reject('new_child_url');
        }

        $tree = $this->parse($this->render($rule, $prefix), $prefix, $reject);

        return [[
            'type' => self::TYPE,
            'nativeTemplate' => self::TEMPLATE,
            'id' => 'legacy-form-rule-' . $prefix,
            'name' => 'rule[' . $prefix . ']',
            'scope' => 'rule[' . $prefix . ']',
            'scopeLabel' => '',
            'label' => (string) ($element->getLabel() ?: ($container ? $container->getLegend() : '')),
            'labelHidden' => true,
            'notice' => '',
            'value' => '',
            'options' => [],
            'validation' => [],
            'required' => false,
            'disabled' => false,
            'omitUntouched' => false,
            'ruleTree' => $tree,
            'rulePrefix' => $prefix,
            'newChildUrl' => $url,
        ]];
    }

    /**
     * The rule's condition markup, drawn on a form of its own: a rule adds its condition inputs to one form it keeps,
     * which Magento's render of the same page uses afterwards.
     */
    private function render(object $rule, string $prefix): string
    {
        $property = (new \ReflectionClass(self::RULE_MODEL))->getProperty('_form');
        $form = $property->getValue($rule);
        $property->setValue($rule, null);
        try {
            $root = $prefix === 'actions' ? $rule->getActions() : $rule->getConditions();
            return (string) $root->asHtmlRecursive();
        } finally {
            $property->setValue($rule, $form);
        }
    }

    /**
     * @throws LegacyFormRejected
     */
    private function parse(string $html, string $prefix, \Closure $reject): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="utf-8"?><div id="hyva-rule-root">' . $html . '</div>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $document->getElementById('hyva-rule-root') : null;
        if (!$root) {
            throw $reject('markup');
        }
        $node = $this->node(iterator_to_array($root->childNodes), $prefix, '1', $reject);
        if ($node['children'] === null) {
            throw $reject('root');
        }
        return $node;
    }

    /**
     * One condition: its hidden inputs, the sentence of text and controls, and for a combination its children and the
     * list of conditions it can add.
     *
     * @param \DOMNode[] $nodes
     * @throws LegacyFormRejected
     */
    private function node(array $nodes, string $prefix, ?string $expected, \Closure $reject): array
    {
        $result = ['id' => null, 'hidden' => [], 'parts' => [], 'removable' => false, 'children' => null, 'newChild' => null];
        foreach ($nodes as $dom) {
            if ($dom instanceof \DOMText) {
                $this->text($result['parts'], $dom->textContent);
                continue;
            }
            if (!$dom instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($dom->tagName);
            $class = ' ' . $dom->getAttribute('class') . ' ';
            if ($tag === 'input' && strtolower($dom->getAttribute('type')) === 'hidden') {
                [$id, $key] = $this->name($dom->getAttribute('name'), $prefix, $result['id'], $reject);
                $result['id'] ??= $id;
                $result['hidden'][] = ['key' => $key, 'name' => $dom->getAttribute('name'), 'value' => $dom->getAttribute('value')];
                continue;
            }
            if ($result['id'] === null) {
                throw $reject('type_first');
            }
            if ($tag === 'br') {
                continue;
            }
            if ($tag === 'span' && str_contains($class, ' rule-param ')) {
                if ($this->first($dom, 'a', 'rule-param-remove')) {
                    $result['removable'] = true;
                } elseif (str_contains($class, ' rule-param-new-child ')) {
                    throw $reject('new_child_place');
                } else {
                    $result['parts'][] = ['control' => $this->control($dom, $prefix, $result['id'], $reject)];
                }
                continue;
            }
            if ($tag === 'div' && str_contains($class, ' rule-chooser ')) {
                // Magento's picker grid for the value before it; the value stays an editable list of IDs.
                for ($index = count($result['parts']) - 1; $index >= 0; $index--) {
                    if (isset($result['parts'][$index]['control'])) {
                        $result['parts'][$index]['control']['chooser'] = true;
                        break;
                    }
                }
                continue;
            }
            if ($tag === 'ul' && str_contains($class, ' rule-param-children ')) {
                if ($result['children'] !== null || $dom->getAttribute('id') !== $prefix . '__' . $result['id'] . '__children') {
                    throw $reject('children');
                }
                $result['children'] = [];
                foreach ($dom->childNodes as $item) {
                    if ($item instanceof \DOMText && trim($item->textContent) === '') {
                        continue;
                    }
                    if (!$item instanceof \DOMElement || strtolower($item->tagName) !== 'li') {
                        throw $reject('children');
                    }
                    $add = $this->direct($item, 'span', 'rule-param-new-child');
                    if ($add) {
                        $result['newChild'] = $this->newChild($add, $prefix, $result['id'], $reject);
                        continue;
                    }
                    $child = $this->node(iterator_to_array($item->childNodes), $prefix, null, $reject);
                    if (!str_starts_with((string) $child['id'], $result['id'] . '--')) {
                        throw $reject('child_id');
                    }
                    $result['children'][] = $child;
                }
                if ($result['newChild'] === null) {
                    throw $reject('new_child');
                }
                continue;
            }
            throw $reject('element:' . $tag . trim(str_replace('  ', ' ', $class)));
        }
        if ($result['id'] === null || ($expected !== null && $result['id'] !== $expected)
            || !in_array('type', array_column($result['hidden'], 'key'), true)
        ) {
            throw $reject('node');
        }
        $result['parts'] = array_values(array_filter($result['parts'], static fn (array $part): bool =>
            !isset($part['text']) || trim($part['text']) !== ''));
        return $result;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function isChooserLabel(\DOMElement $label): bool
    {
        $elements = [];
        foreach ($label->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $elements[] = $child;
            } elseif (trim((string) $child->textContent) !== '') {
                return false;
            }
        }
        return count($elements) === 1 && strtolower($elements[0]->tagName) === 'a'
            && str_contains(' ' . $elements[0]->getAttribute('class') . ' ', ' rule-chooser-trigger ');
    }

    private function control(\DOMElement $param, string $prefix, string $id, \Closure $reject): array
    {
        $wrapper = $this->first($param, 'span', 'element');
        if (!$wrapper) {
            throw $reject('param');
        }
        $label = $this->first($param, 'a', 'label');
        $controls = [];
        foreach ($wrapper->childNodes as $child) {
            if ($child instanceof \DOMText) {
                if (trim($child->textContent) !== '') {
                    throw $reject('param_text');
                }
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            $class = ' ' . $child->getAttribute('class') . ' ';
            if ($tag === 'a' && (str_contains($class, ' rule-param-apply ') || str_contains($class, ' rule-chooser-trigger '))) {
                continue;
            }
            // Product attribute conditions wrap the chooser trigger in a label after the input.
            if ($tag === 'label' && str_contains($class, ' addafter ') && $this->isChooserLabel($child)) {
                continue;
            }
            if ($tag === 'script' && preg_match('/\.calendar\(|calendar\(/', $child->textContent)) {
                continue;
            }
            if ($tag === 'select' || ($tag === 'input' && in_array(strtolower($child->getAttribute('type') ?: 'text'), ['text'], true))) {
                $controls[] = $child;
                continue;
            }
            throw $reject('param_element:' . $tag);
        }
        if (count($controls) !== 1) {
            throw $reject('param_controls');
        }
        $control = $controls[0];
        $multiple = $control->hasAttribute('multiple');
        $name = $control->getAttribute('name');
        [, $key] = $this->name($multiple ? preg_replace('/\[\]\z/', '', $name) : $name, $prefix, $id, $reject);
        $result = [
            'key' => $key,
            'name' => $name,
            'label' => $label ? $this->clean($label->textContent) : '',
            'tag' => strtolower($control->tagName),
            'multiple' => $multiple,
            'value' => '',
            'options' => [],
            'chooser' => false,
        ];
        if ($result['tag'] === 'select') {
            $selected = [];
            $result['options'] = $this->options($control, $selected);
            $result['value'] = $multiple ? $selected : ($selected[0] ?? ($result['options'][0]['value'] ?? ''));
        } else {
            $result['value'] = $control->getAttribute('value');
        }
        return $result;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function newChild(\DOMElement $param, string $prefix, string $id, \Closure $reject): array
    {
        $select = $this->first($param, 'select', '');
        if (!$select) {
            throw $reject('new_child');
        }
        [, $key] = $this->name($select->getAttribute('name'), $prefix, $id, $reject);
        if ($key !== 'new_child') {
            throw $reject('new_child');
        }
        $selected = [];
        return ['name' => $select->getAttribute('name'), 'options' => $this->options($select, $selected)];
    }

    private function options(\DOMElement $select, array &$selected): array
    {
        $options = [];
        foreach ($select->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $group = strtolower($child->tagName) === 'optgroup' ? $child->getAttribute('label') : '';
            foreach ($group !== '' ? $child->childNodes : [$child] as $option) {
                if (!$option instanceof \DOMElement || strtolower($option->tagName) !== 'option') {
                    continue;
                }
                $value = $option->getAttribute('value');
                if ($option->hasAttribute('selected')) {
                    $selected[] = $value;
                }
                $options[] = ['value' => $value, 'label' => $this->clean($option->textContent), 'group' => $group];
            }
        }
        return $options;
    }

    /**
     * @return array{0: string, 1: string} the condition id and the parameter key of an input name
     * @throws LegacyFormRejected
     */
    private function name(string $name, string $prefix, ?string $id, \Closure $reject): array
    {
        if (!preg_match('/\Arule\[' . $prefix . '\]\[(1(?:--[1-9][0-9]*)*)\]\[([a-z_]+)\]\z/', $name, $matches)
            || ($id !== null && $matches[1] !== $id)
        ) {
            throw $reject('name:' . $name);
        }
        return [$matches[1], $matches[2]];
    }

    private function direct(\DOMElement $parent, string $tag, string $class): ?\DOMElement
    {
        foreach ($parent->childNodes as $element) {
            if ($element instanceof \DOMElement && strtolower($element->tagName) === $tag
                && str_contains(' ' . $element->getAttribute('class') . ' ', ' ' . $class . ' ')
            ) {
                return $element;
            }
        }
        return null;
    }

    private function first(\DOMElement $parent, string $tag, string $class): ?\DOMElement
    {
        foreach ($parent->getElementsByTagName($tag) as $element) {
            if ($class === '' || str_contains(' ' . $element->getAttribute('class') . ' ', ' ' . $class . ' ')) {
                return $element;
            }
        }
        return null;
    }

    private function text(array &$parts, string $text): void
    {
        $text = $this->clean($text);
        if ($text === '') {
            return;
        }
        $last = array_key_last($parts);
        if ($last !== null && isset($parts[$last]['text'])) {
            $parts[$last]['text'] = trim($parts[$last]['text'] . ' ' . $text);
        } else {
            $parts[] = ['text' => $text];
        }
    }

    private function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }
}
