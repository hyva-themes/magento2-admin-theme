<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Note;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\SalesRule\Model\ResourceModel\Rule\Collection;

/**
 * The cart price rule chooser (Magento\SalesRule\Block\Adminhtml\Promo\Widget\Chooser::prepareElementHtml(), used by
 * Adobe Commerce Email Reminders): a note element that prints the chosen rule's name and the chooser script, and a
 * second note `chooser<element ID>` that Magento's widget chooser adds with the hidden input and the "Select" button.
 *
 * Read as one select of the rules the chooser grid lists (the same collection and collection event), posted under
 * the element's own name with the chosen rule's ID, and nothing for the second note.
 */
class CartPriceRuleChooserElement implements LegacyElementRecogniserInterface
{
    private const SOURCE = '/sales_rule/promo_quote/chooser/uniq_id/';
    private const EVENT = 'adminhtml_block_promo_widget_chooser_prepare_collection';

    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly ManagerInterface $events,
        private readonly string $collection = Collection::class
    ) {
    }

    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
    {
        if (!$element instanceof Note || !is_string($html = $element->getData('after_element_html')) || $html === '') {
            return null;
        }
        $id = (string) $element->getId();
        if (str_starts_with($id, 'chooser') && ($owner = $element->getForm()?->getElement(substr($id, 7))) instanceof Note
            && $this->chooserId($owner) !== null
        ) {
            $this->hidden($element, $owner, (string) $this->chooserId($owner));
            return [];
        }
        $chooserId = $this->chooserId($element);
        if ($chooserId === null) {
            return null;
        }
        $reject = static fn (string $detail): LegacyFormRejected => new LegacyFormRejected(
            'form.legacy.element_chooser',
            ['element' => $id, 'detail' => $detail]
        );
        $companion = $element->getForm()?->getElement('chooser' . $id);
        if (!$companion instanceof Note || !class_exists($this->collection)) {
            throw $reject('chooser');
        }
        $value = $this->hidden($companion, $element, $chooserId);
        if ($element->getReadonly() || $element->getDisabled()) {
            throw $reject('readonly');
        }

        $options = [['value' => '', 'label' => (string) __('Not Selected')]];
        $collection = $this->objects->create($this->collection);
        $this->events->dispatch(self::EVENT, ['collection' => $collection]);
        $known = false;
        foreach ($collection as $rule) {
            $ruleId = (string) $rule->getId();
            $known = $known || $ruleId === $value;
            $options[] = ['value' => $ruleId, 'label' => (string) $rule->getName()];
        }
        if ($value !== '' && !$known) {
            throw $reject('value');
        }

        // Read as the text input the hidden input is, then given the chooser's choices.
        $field = LegacyElementRecognisers::without($element, static fn (): array => $elements->field($element, 'text'));
        $name = (string) $element->getData('name');
        if (($field['name'] ?? null) !== $name) {
            throw $reject('name');
        }

        return [array_replace($field, [
            'type' => 'select',
            'name' => $name,
            'scope' => $name,
            'value' => $value,
            'options' => $options,
            'required' => (bool) $element->getRequired(),
        ])];
    }

    /**
     * The chooser ID when the note's markup is exactly the chooser's label, advice container and script.
     */
    private function chooserId(Note $element): ?string
    {
        $html = $element->getData('after_element_html');
        $dom = $this->dom(is_string($html) ? $html : '');
        if ($dom === null) {
            return null;
        }
        $nodes = $this->children($dom);
        if (count($nodes) !== 3 || $nodes[0]->tagName !== 'label' || $nodes[1]->tagName !== 'div' || $nodes[2]->tagName !== 'script') {
            return null;
        }
        $chooserId = (string) preg_replace('/label\z/', '', $nodes[0]->getAttribute('id'));
        // Math\Random::getUniqueHash(): the element's HTML ID and 32 random letters and digits.
        $prefix = (string) $element->getId();
        if (!preg_match('/\A' . preg_quote($prefix, '/') . '[A-Za-z0-9]{32}\z/', $chooserId) || $nodes[1]->getAttribute('id') !== $chooserId . 'advice-container') {
            return null;
        }
        $script = $nodes[2]->textContent;
        if (!str_contains($script, 'window.' . $chooserId . ' = new WysiwygWidget.chooser(')
            || !preg_match('~"(https?://[^"\s]+' . preg_quote(self::SOURCE, '~') . $chooserId . '/(?:key/[a-f0-9]+/)?)"~', $script)
        ) {
            return null;
        }
        return $chooserId;
    }

    /**
     * The chosen rule ID from the hidden input the chooser's second note prints.
     *
     * @throws LegacyFormRejected
     */
    private function hidden(Note $companion, Note $element, string $chooserId): string
    {
        $reject = new LegacyFormRejected('form.legacy.element_chooser', ['element' => (string) $element->getId(), 'detail' => 'hidden']);
        $dom = $this->dom((string) $companion->getData('after_element_html'));
        $nodes = $dom ? $this->children($dom) : [];
        if ($companion->getData('value') || $companion->getData('text') || count($nodes) !== 3
            || $nodes[0]->tagName !== 'input' || $nodes[0]->getAttribute('type') !== 'hidden'
            || $nodes[0]->getAttribute('id') !== $chooserId . 'value'
            || $nodes[0]->getAttribute('name') !== (string) $element->getName()
            || $nodes[1]->tagName !== 'button' || $nodes[1]->getAttribute('id') !== $chooserId . 'control'
            || !$this->isOpenScript($nodes[2], $chooserId, $nodes[1]->getAttribute('backend-button-widget-hook-id'))
        ) {
            throw $reject;
        }
        $value = $nodes[0]->getAttribute('value');
        if ($value !== '' && !ctype_digit($value)) {
            throw $reject;
        }
        return $value;
    }

    /**
     * The click handler Magento's secure renderer prints for the "Select" button: it only opens the chooser.
     */
    private function isOpenScript(DOMElement $script, string $chooserId, string $hook): bool
    {
        $text = (string) preg_replace('/\s+/', ' ', trim($script->textContent));
        $pattern = '/\Afunction (eventListener[A-Za-z0-9]+) \(\) \{ ' . preg_quote($chooserId, '/') . '\.choose\(\); \} '
            . 'var (listenedElement[A-Za-z0-9]+Array) = document\.querySelectorAll\("\*\[backend-button-widget-hook-id=\'' . preg_quote($hook, '/') . '\'\]"\); '
            . 'if\(\2\.length !== \'undefined\'\)\{ \2\.forEach\(function\(element\) \{ if \(element\) \{ '
            . 'element\.onclick = function \(event\) \{ var targetElement = element; if \(event && event\.target\) \{ '
            . 'targetElement = event\.target; \} return \1\.apply\(targetElement\); \}; \} \}\); \}\z/';
        return $script->tagName === 'script' && preg_match('/\AbuttonId[A-Za-z0-9]+\z/', $hook) === 1
            && preg_match($pattern, $text) === 1;
    }

    private function dom(string $html): ?DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $dom->loadHTML('<?xml encoding="UTF-8"><div id="hyva-root">' . $html . '</div>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return $loaded ? $dom : null;
    }

    /**
     * @return DOMElement[]
     */
    private function children(DOMDocument $dom): array
    {
        $root = (new DOMXPath($dom))->query('//*[@id="hyva-root"]')->item(0);
        $nodes = [];
        foreach ($root?->childNodes ?? [] as $node) {
            if ($node instanceof DOMElement) {
                $nodes[] = $node;
            } elseif (trim((string) $node->textContent) !== '') {
                return [];
            }
        }
        return $nodes;
    }
}
