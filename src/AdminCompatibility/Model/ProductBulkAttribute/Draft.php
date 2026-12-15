<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\ProductBulkAttribute;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Ui\PickerConfig;

class Draft
{
    public const TOKEN = 'hyva_admin_bulk_draft';
    public const RESET = 'hyva_admin_bulk_draft_reset';
    private const SESSION_KEY = 'hyva_admin_product_bulk_attribute_draft';

    public function __construct(private readonly DraftStore $drafts)
    {
    }

    public function get(mixed $token, string $fingerprint): ?array
    {
        $draft = $this->slot()->claim($token);

        return ($draft['fingerprint'] ?? null) === $fingerprint && is_array($draft['data'] ?? null) ? $draft['data'] : null;
    }

    public function clear(mixed $token, string $fingerprint): void
    {
        if ($this->get($token, $fingerprint) !== null) {
            $this->slot()->clear();
        }
    }

    public function remember(string $fingerprint, array $post): ?string
    {
        $data = array_intersect_key($post, array_flip(['attributes', 'add_website_ids', 'remove_website_ids']));
        if (empty($data['attributes'])) {
            return null;
        }
        foreach (array_keys($data['attributes']) as $code) {
            if (($post['toggle_' . $code] ?? null) !== '1') {
                return null;
            }
        }
        $json = json_encode($data);
        if ($json === false || strlen($json) > 262144) {
            return null;
        }

        return $this->slot()->stash(['fingerprint' => $fingerprint, 'data' => $data]);
    }

    public function restore(array $draft, array $fields, array $websites): ?array
    {
        $pending = $draft['attributes'];
        foreach ($fields as &$field) {
            $code = $field['scope'];
            if (!array_key_exists($code, $pending)) {
                continue;
            }
            $value = $pending[$code];
            if ($field['disabled'] || !$this->canDisplay($field, $value)) {
                return null;
            }
            $field['value'] = $field['type'] === 'datetime-local' ? str_replace(' ', 'T', $value) : $value;
            $field['changed'] = true;
            unset($pending[$code]);
        }
        unset($field);
        if ($pending) {
            return null;
        }

        $allowed = array_map('strval', array_column(array_filter($websites, static fn (array $website): bool =>
            !$website['disabled']), 'id'));
        $assign = $draft['add_website_ids'] ?? [];
        $remove = $draft['remove_website_ids'] ?? [];
        foreach ([...$assign, ...$remove] as $id) {
            if (!in_array($id, $allowed, true)) {
                return null;
            }
        }
        if (array_intersect($assign, $remove)) {
            return null;
        }

        foreach ($websites as &$website) {
            $id = (string) $website['id'];
            $website['operation'] = in_array($id, $assign, true) ? 'add' : (in_array($id, $remove, true) ? 'remove' : '');
        }
        unset($website);

        return ['attributes' => $fields, 'websites' => $websites];
    }

    private function canDisplay(array $field, mixed $value): bool
    {
        if ($field['type'] === 'multiselect' ? !is_array($value) || !array_is_list($value) : !is_string($value)) {
            return false;
        }
        if (!in_array($field['type'], ['select', 'multiselect'], true)) {
            return true;
        }

        $options = [];
        foreach (PickerConfig::optionGroups($field['options']) as $group) {
            foreach ($group as $option) {
                if (empty($option['disabled'])) {
                    $options[] = (string) $option['value'];
                }
            }
        }
        foreach ((array) $value as $entry) {
            if (!in_array($entry, $options, true)) {
                return false;
            }
        }

        return true;
    }

    private function slot(): DraftSlot
    {
        return $this->drafts->slot(self::SESSION_KEY);
    }
}
