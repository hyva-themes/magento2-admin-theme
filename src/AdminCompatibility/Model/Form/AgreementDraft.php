<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class AgreementDraft
{
    private const FLOW = 'hyva_admin_agreement_flow';
    private const PROOF = 'hyva_admin_agreement_draft';
    private const DISCARD = 'hyva_admin_agreement_discard';
    private const FIELDS = ['name', 'content', 'checkbox_text', 'content_height', 'is_active', 'is_html', 'mode'];

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id): ?string
    {
        $flow = $this->flow($request);
        $proof = $request->getQueryValue(self::PROOF);

        return $flow !== null && is_string($proof) && hash_equals($this->sign($id, $flow, self::PROOF), $proof)
            ? $flow : null;
    }

    public function apply(Http $request, int $id, array $editor): array
    {
        $flow = $this->flow($request) ?? bin2hex(random_bytes(16));
        $draft = $this->data->get($this->key($id, $flow));
        $reset = $this->parameters($id, $flow);
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($id, $flow, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->clear($id, $flow);
                $draft = null;
            } else {
                $reset['_query'][self::DISCARD] = $proof;
            }
        }

        $editor['action'] = $this->urls->getUrl('checkout/agreement/save', ['_query' => [
            self::FLOW => $flow,
            self::PROOF => $this->sign($id, $flow, self::PROOF),
        ]]);
        $editor['reset'] = $this->urls->getUrl('checkout/agreement/edit', $reset);
        if ($draft) {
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

        $this->data->set($this->key($id, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => $values,
        ]);
    }

    public function clear(int $id, string $flow): void
    {
        $this->data->clear($this->key($id, $flow));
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

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    private function parameters(int $id, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($id ? ['id' => $id] : []);
    }

    private function key(int $id, string $flow): string
    {
        return self::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . $id . '_' . $flow;
    }

    private function sign(int $id, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($id, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
