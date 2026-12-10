<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Widget\Button\Item;

/**
 * Maps the buttons of a Widget\Form\Container to the native toolbar, through the same translator UI forms use.
 *
 * Only Magento's stock behaviours are recognised: back and other navigation links, reset, delete with a confirmation
 * that posts, save, and save and continue. Any other button keeps the form on the original page.
 */
class LegacyFormButtons
{
    // Button data that only affects how Magento draws the button.
    private const PRESENTATION = ['id', 'button_key', 'region', 'level', 'sort_order', 'title', 'class', 'style', 'type'];

    public function __construct(private readonly UiFormButtons $buttons)
    {
    }

    /**
     * @param array<string, Item> $items the container's buttons, keyed by button id
     * @throws LegacyFormRejected
     */
    public function translate(array $items, string $formId, string $saveUrl): array
    {
        $buttons = [];
        $deleteFields = [];
        $confirmations = [];
        foreach ($items as $id => $item) {
            $id = (string) $id;
            $data = $item->getData();
            foreach (array_keys($data) as $key) {
                if (!in_array($key, [...self::PRESENTATION, 'label', 'onclick', 'data_attribute'], true)) {
                    throw new LegacyFormRejected('form.legacy.button', ['button' => $id, 'key' => (string) $key]);
                }
            }
            if (($data['type'] ?? 'button') !== 'button') {
                throw new LegacyFormRejected('form.legacy.button', ['button' => $id, 'key' => 'type']);
            }
            [$name, $button, $fields] = $this->button($id, $data, $formId);
            $deleteFields = $name === 'delete' ? $fields : $deleteFields;
            if (isset($fields['confirm'])) {
                $confirmations[$button['url']] = $fields['confirm'];
            }
            if (isset($buttons[$name])) {
                throw new LegacyFormRejected('form.legacy.button', ['button' => $id]);
            }
            $buttons[$name] = $button;
        }
        // After a failed save Magento returns to the form with `back/edit` in its address, which the form action keeps;
        // "Save and Continue Edit" adds that parameter itself.
        $toolbar = $this->buttons->translate($buttons, '', preg_replace('~/back/[\w-]+(?=/|\z)~', '', $saveUrl));
        if ($toolbar === null) {
            throw new LegacyFormRejected('form.legacy.button', ['button' => (string) implode('.', array_keys($items))]);
        }
        if (!isset($buttons['save'])) {
            throw new LegacyFormRejected('form.legacy.button', ['button' => 'save']);
        }
        if ($deleteFields && isset($toolbar['deletePost'])) {
            $toolbar['deletePost']['fields'] = $deleteFields;
        }
        foreach ($toolbar['links'] ?? [] as $index => $link) {
            if (isset($confirmations[$link['url']])) {
                $toolbar['links'][$index]['confirm'] = $confirmations[$link['url']];
            }
        }

        return $toolbar;
    }

    /**
     * @return array{0: string, 1: array, 2: array<string, string>}
     */
    private function button(string $id, array $data, string $formId): array
    {
        $button = ['label' => $data['label'] ?? null];
        $click = $data['onclick'] ?? null;
        $attributes = $data['data_attribute'] ?? null;
        if ($click !== null && $click !== '') {
            $button['on_click'] = $click;
        }
        $event = is_array($attributes) ? $attributes['mage-init']['button']['event'] ?? null : null;
        if ($attributes !== null && $attributes !== []) {
            $init = $attributes['mage-init']['button'] ?? null;
            // Magento's container targets its own form; the native save button submits the form it sits in.
            if (!is_array($init) || array_keys($attributes) !== ['mage-init'] || array_keys($attributes['mage-init']) !== ['button']
                || array_diff(array_keys($init), ['event', 'target']) || ($init['target'] ?? '#' . $formId) !== '#' . $formId
                || !in_array($event, ['save', 'saveAndContinueEdit'], true) || isset($button['on_click'])
            ) {
                throw new LegacyFormRejected('form.legacy.button', ['button' => $id]);
            }
            $button['data_attribute'] = ['mage-init' => ['button' => ['event' => $event]]];
        }

        $confirm = $this->confirmedLocation((string) $click);
        if ($confirm !== null && !in_array($id, ['back', 'delete', 'reset', 'save', 'save_and_continue', 'saveandcontinue'], true)) {
            // Magento's confirmSetLocation(): a link the user confirms first.
            unset($button['on_click']);
            $button['url'] = $confirm[1];
            return [$id, $button, ['confirm' => $confirm[0]]];
        }

        $name = match (true) {
            $event === 'save' => 'save',
            $event === 'saveAndContinueEdit' => 'save_and_continue',
            $id === 'reset' => 'reset',
            $id === 'delete' => 'delete',
            $id === 'back' => 'back',
            // Other buttons can only be links to pages the user may open; save-like ids are not links.
            in_array($id, ['save', 'save_and_continue', 'saveandcontinue'], true) => throw new LegacyFormRejected(
                'form.legacy.button',
                ['button' => $id]
            ),
            default => $id,
        };
        if ($name === 'reset') {
            // Magento's reset reloads the page, which shows the stored values again.
            if (!in_array(preg_replace('/\s+/', '', (string) $click), ['setLocation(window.location.href)', 'setLocation(window.location.href);'], true)) {
                throw new LegacyFormRejected('form.legacy.button', ['button' => $id]);
            }
            $button['on_click'] = 'location.reload();';
        }
        $fields = [];
        if ($name === 'delete') {
            // Without post data Magento's deleteConfirm() opens the URL with GET; the native delete always posts, which
            // the toolbar accepts only for a controller that takes POST (one without a method interface takes both).
            [$click, $fields] = $this->deleteData((string) $click) ?? throw new LegacyFormRejected('form.legacy.button', ['button' => $id]);
            $button['on_click'] = $click;
        }

        return [$name, $button, $fields];
    }

    /**
     * confirmSetLocation('message', 'url'): the message as text and the URL.
     *
     * @return array{0: string, 1: string}|null
     */
    private function confirmedLocation(string $click): ?array
    {
        $literal = '\'((?:[^\'\x22\x5c\x00-\x1f]|\x5cu[0-9a-fA-F]{4})+)\'';
        if (!preg_match('~\AconfirmSetLocation\(\s*' . $literal . '\s*,\s*' . $literal . '\s*\);?\z~D', trim($click), $match)) {
            return null;
        }
        $message = json_decode('"' . $match[1] . '"', true);
        $url = json_decode('"' . $match[2] . '"', true);
        return is_string($message) && is_string($url)
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
            ? [html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $url] : null;
    }

    /**
     * deleteConfirm() with its post data: the call with empty data, and the scalar values it posts (Customer
     * Segments post their ID beside the URL's).
     *
     * @return array{0: string, 1: array<string, string>}|null
     */
    private function deleteData(string $click): ?array
    {
        if (!preg_match('~\A(.*?),\s*\{\s*([\x22\x27]?)data\2\s*:\s*\{(.*)\}\s*\}\s*\)\s*;?\s*\z~s', $click, $match)) {
            return str_starts_with(trim($click), 'deleteConfirm(') ? [$click, []] : null;
        }
        $fields = [];
        $pairs = trim($match[3]);
        $pair = '~\A([\x22\x27]?)([A-Za-z_][A-Za-z0-9_]*)\1\s*:\s*(-?[0-9]+|\x27[^\x27\x5c]*\x27|\x22[^\x22\x5c]*\x22)\s*(?:,\s*|\z)~';
        while ($pairs !== '') {
            if (!preg_match($pair, $pairs, $found) || isset($fields[$found[2]]) || $found[2] === 'form_key') {
                return null;
            }
            $fields[$found[2]] = trim($found[3], '\'"');
            $pairs = (string) substr($pairs, strlen($found[0]));
        }
        return [$match[1] . ', {"data": {}});', $fields];
    }
}
