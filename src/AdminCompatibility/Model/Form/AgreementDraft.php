<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

class AgreementDraft
{
    private const FLOW = 'hyva_admin_agreement_flow';
    private const PROOF = 'hyva_admin_agreement_draft';
    private const DISCARD = 'hyva_admin_agreement_discard';
    private const FIELDS = ['name', 'content', 'checkbox_text', 'content_height', 'is_active', 'is_html', 'mode'];

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, self::PROOF, self::PROOF, $id);
    }

    public function apply(Http $request, int $id, array $editor): array
    {
        $flow = $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $slot = $this->slot($id, $flow);
        $draft = $slot->entry();
        $reset = $this->parameters($id, $flow);
        if ($slot->discardIfRequested($request, self::DISCARD)) {
            $draft = null;
        } elseif ($draft !== null) {
            $reset['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }

        $editor['action'] = $this->urls->getUrl('checkout/agreement/save', ['_query' => [
            self::FLOW => $flow,
            self::PROOF => $slot->sign(self::PROOF),
        ]]);
        $editor['reset'] = $this->urls->getUrl('checkout/agreement/edit', $reset);
        if ($draft) {
            // Values of a refused save: the form starts with unsaved changes.
            $editor['draft'] = true;
            foreach ($editor['groups'] as &$group) {
                foreach ($group['fields'] as &$field) {
                    $this->restore($field, $draft['values']);
                }
                unset($field);
            }
            unset($group);
        }

        return $editor;
    }

    public function remember(int $id, string $flow, array $post): void
    {
        $values = [];
        foreach (self::FIELDS as $name) {
            $value = $post[$name] ?? null;
            if (is_string($value) || is_int($value)) {
                $values[$name] = (string) $value;
            }
        }
        $stores = $post['stores'] ?? [];
        $values['stores'] = array_values(array_filter(
            (array) $stores,
            static fn ($store): bool => (is_string($store) || is_int($store)) && ctype_digit((string) $store)
        ));

        $this->slot($id, $flow)->save($values);
    }

    public function clear(int $id, string $flow): void
    {
        $this->slot($id, $flow)->clear();
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl('checkout/agreement/edit', $this->parameters($id, $flow));
    }

    private function restore(array &$field, array $values): void
    {
        $value = $values[$field['name'] ?? ''] ?? null;
        if ($value === null || $field['disabled']) {
            return;
        }
        if (in_array($field['type'], ['text', 'textarea'], true) && is_string($value)) {
            $field['value'] = $value;
        } elseif (in_array($field['type'], ['select', 'multiselect'], true)) {
            $options = array_merge(...array_values(PickerConfig::optionGroups($field['options'])));
            $available = array_column(array_filter($options, static fn (array $option): bool => !$option['disabled']), 'value');
            if ($field['type'] === 'select' && in_array($value, array_map('strval', $available), true)) {
                $field['value'] = $value;
            } elseif ($field['type'] === 'multiselect' && is_array($value)) {
                $field['value'] = array_values(array_intersect($value, $available));
                if (array_diff($value, $available)) {
                    $field['notice'] = trim($field['notice'] . ' ' . __('Some selected store views are no longer available.'));
                }
            }
        }
    }

    private function parameters(int $id, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($id ? ['id' => $id] : []);
    }

    private function slot(int $id, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id, $flow);
    }
}
