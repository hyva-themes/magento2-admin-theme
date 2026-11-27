<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class VariableDraft
{
    private const FLOW = 'hyva_admin_variable_flow';
    private const PROOF = 'hyva_admin_variable_draft';
    private const DISCARD = 'hyva_admin_variable_discard';
    private const EDIT = 'adminhtml/system_variable/edit';
    private const VALUES = ['variable[html_value]' => 'html_value', 'variable[plain_value]' => 'plain_value'];
    private const TEXT = ['variable[code]' => 'code', 'variable[name]' => 'name'];
    private const INHERIT = 'variable[use_default_value]';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id, int $store): ?string
    {
        $flow = $this->flow($request);
        $proof = $request->getQueryValue(self::PROOF);

        return $flow !== null && is_string($proof) && hash_equals($this->sign($id, $store, $flow, self::PROOF), $proof)
            ? $flow : null;
    }

    public function apply(Http $request, int $id, int $store, array $editor, bool $canInherit): array
    {
        $flow = $this->flow($request) ?? bin2hex(random_bytes(16));
        $draft = $this->data->get($this->key($id, $store, $flow));
        $reset = $this->params($id, $store, $flow);
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($id, $store, $flow, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->clear($id, $store, $flow);
                $draft = null;
            } else {
                $reset['_query'][self::DISCARD] = $proof;
            }
        }

        $query = http_build_query([self::FLOW => $flow, self::PROOF => $this->sign($id, $store, $flow, self::PROOF)]);
        foreach (['action', 'continueUrl'] as $name) {
            $editor[$name] .= (str_contains($editor[$name], '?') ? '&' : '?') . $query;
        }
        $editor['reset'] = $this->urls->getUrl(self::EDIT, $reset);
        if ($draft) {
            $this->restore($editor, $draft['values'], $canInherit);
        }

        return $editor;
    }

    public function remember(int $id, int $store, string $flow, array $input): void
    {
        $values = [];
        foreach (array_merge(self::TEXT, self::VALUES) as $key) {
            if (is_string($input[$key] ?? null)) {
                $values[$key] = $input[$key];
            }
        }
        if ($id && $store && in_array($input['use_default_value'] ?? null, ['0', '1'], true)) {
            $values['use_default_value'] = $input['use_default_value'];
        }
        $this->data->set($this->key($id, $store, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => $values,
        ]);
    }

    public function clear(int $id, int $store, string $flow): void
    {
        $this->data->clear($this->key($id, $store, $flow));
    }

    public function editUrl(int $id, int $store, string $flow): string
    {
        return $this->urls->getUrl(self::EDIT, $this->params($id, $store, $flow));
    }

    private function restore(array &$editor, array $values, bool $canInherit): void
    {
        $inherit = $canInherit ? ($values['use_default_value'] ?? null) : null;
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $name = $field['name'] ?? '';
                if (isset(self::VALUES[$name]) && $field['type'] === 'textarea' && $inherit !== null) {
                    $field['disabled'] = $inherit === '1';
                }
                if ($field['disabled'] ?? true) {
                    continue;
                }
                if ($name === self::INHERIT && $field['type'] === 'select' && $inherit !== null) {
                    $field['value'] = $inherit;
                }
                $key = self::TEXT[$name] ?? self::VALUES[$name] ?? '';
                if (isset($values[$key]) && in_array($field['type'], ['text', 'textarea'], true)) {
                    $field['value'] = $values[$key];
                }
            }
            unset($field);
        }
        unset($group);
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    private function params(int $id, int $store, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($id ? ['variable_id' => $id] : []) + ($store ? ['store' => $store] : []);
    }

    private function key(int $id, int $store, string $flow): string
    {
        return self::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . $id . '_' . $store . '_' . $flow;
    }

    private function sign(int $id, int $store, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($id, $store, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
