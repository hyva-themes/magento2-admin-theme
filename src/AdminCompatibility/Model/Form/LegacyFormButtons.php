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
            [$name, $button] = $this->button($id, $data, $formId);
            if (isset($buttons[$name])) {
                throw new LegacyFormRejected('form.legacy.button', ['button' => $id]);
            }
            $buttons[$name] = $button;
        }
        $toolbar = $this->buttons->translate($buttons, '', $saveUrl);
        if ($toolbar === null) {
            throw new LegacyFormRejected('form.legacy.button', ['button' => (string) implode('.', array_keys($items))]);
        }
        if (!isset($buttons['save'])) {
            throw new LegacyFormRejected('form.legacy.button', ['button' => 'save']);
        }

        return $toolbar;
    }

    /**
     * @return array{0: string, 1: array}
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
        if ($name === 'delete' && !preg_match('~,\s*\{\s*"?data"?\s*:\s*\{\s*\}\s*\}\s*\)\s*;?\s*\z~', (string) $click)) {
            // Without post data Magento's deleteConfirm() opens the URL with GET; the native delete always posts.
            throw new LegacyFormRejected('form.legacy.button', ['button' => $id]);
        }

        return [$name, $button];
    }
}
