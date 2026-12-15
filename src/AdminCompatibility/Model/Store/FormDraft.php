<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Store;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Magento\Framework\Data\Form\FormKey;

class FormDraft
{
    public const PROOF = 'hyva_admin_store_draft';
    public const DISCARD = 'hyva_admin_store_discard';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly FormKey $formKey
    ) {
    }

    public function proof(string $type, string $action, int $id): string
    {
        return $this->slot($type, $action, $id)->sign(self::PROOF);
    }

    public function trusted(mixed $post): ?array
    {
        if (!is_array($post)) {
            return null;
        }
        $type = $post['store_type'] ?? null;
        $action = $post['store_action'] ?? null;
        if (!in_array($type, ['website', 'group', 'store'], true)
            || !in_array($action, ['add', 'edit'], true) || !is_array($fields = $post[$type] ?? null)
            || !is_string($post['form_key'] ?? null) || !hash_equals($this->formKey->getFormKey(), $post['form_key'])
            || !is_string($post[self::PROOF] ?? null)
            || array_diff(array_keys($post), ['store_type', 'store_action', $type, 'form_key', self::PROOF])
            || array_filter($fields, static fn (mixed $value): bool => !is_scalar($value))
        ) {
            return null;
        }
        $id = $fields[$type . '_id'] ?? null;
        if ((!is_string($id) && !is_int($id)) || !preg_match('/\A(?:0|[1-9][0-9]{0,9})?\z/', (string) $id)
            || ($action === 'add') !== ((int) $id === 0)
            || !$this->slot($type, $action, (int) $id)->verifies(self::PROOF, $post[self::PROOF])
        ) {
            return null;
        }

        return ['type' => $type, 'action' => $action, 'id' => (int) $id, 'fields' => $fields, 'post' => $post];
    }

    public function get(string $type, string $action, int $id): ?array
    {
        return $this->trusted($this->slot($type, $action, $id)->read());
    }

    public function save(array $draft): void
    {
        $this->slot($draft['type'], $draft['action'], $draft['id'])->write($draft['post']);
    }

    public function clear(string $type, string $action, int $id): void
    {
        $this->slot($type, $action, $id)->clear();
    }

    public function entry(string $type, string $action, int $id): array
    {
        return [
            'adminhtml/system_store/' . ($action === 'add' ? 'new' : 'edit') . ucfirst($type),
            $id ? [$type . '_id' => $id] : [],
        ];
    }

    public function restore(array $form, array $draft): ?array
    {
        $remaining = [];
        foreach ($draft['fields'] as $key => $value) {
            $remaining[$draft['type'] . '[' . $key . ']'] = (string) $value;
        }
        foreach ($form['hidden'] as &$field) {
            if (!$this->restoreField($field, $remaining)) {
                return null;
            }
        }
        unset($field);
        foreach ($form['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if (!$this->restoreField($field, $remaining)) {
                    return null;
                }
            }
            unset($field);
        }
        unset($group);

        return $remaining ? null : $form;
    }

    private function restoreField(array &$field, array &$remaining): bool
    {
        $name = $field['name'] ?? '';
        if (!isset($remaining[$name]) || $field['disabled']) {
            return true;
        }
        $value = $remaining[$name];
        unset($remaining[$name]);
        if ($field['type'] === 'hidden') {
            return $value === (string) $field['value'];
        }
        if ($field['type'] === 'checkbox' && !in_array($value, array_map('strval', $field['valueMap']), true)) {
            return false;
        }
        if ($field['type'] === 'select' && !$this->hasOption($field['options'], $value)) {
            return false;
        }
        if (!in_array($field['type'], ['text', 'textarea', 'select', 'checkbox'], true)) {
            return false;
        }
        $field['value'] = $value;

        return true;
    }

    private function hasOption(array $options, string $value): bool
    {
        foreach ($options as $option) {
            if (empty($option['disabled']) && (is_array($option['value'])
                ? $this->hasOption($option['value'], $value) : (string) $option['value'] === $value)
            ) {
                return true;
            }
        }

        return false;
    }

    private function slot(string $type, string $action, int $id): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $type, $action, $id);
    }
}
