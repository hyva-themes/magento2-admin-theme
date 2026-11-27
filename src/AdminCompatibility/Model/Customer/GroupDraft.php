<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class GroupDraft
{
    private const FLOW = 'hyva_admin_group_flow';
    private const PROOF = 'hyva_admin_group_draft';
    private const DISCARD = 'hyva_admin_group_discard';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function owner(Http $request, ?int $id): int|string|null
    {
        $flow = $request->getQueryValue(self::FLOW);

        return $id ?? (is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow) ? $flow : null);
    }

    public function matches(Http $request, int|string $owner): bool
    {
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($proof) && hash_equals($this->sign($owner, self::PROOF), $proof);
    }

    public function has(int|string $owner): bool
    {
        return is_array($this->data->get($this->key($owner)));
    }

    public function remember(int|string $owner, array $fields): void
    {
        $this->data->set($this->key($owner), ['revision' => bin2hex(random_bytes(16)), 'fields' => $fields]);
    }

    public function clear(int|string $owner): void
    {
        $this->data->clear($this->key($owner));
    }

    public function editUrl(int|string $owner): string
    {
        return $this->urls->getUrl($this->route($owner), $this->parameters($owner));
    }

    public function apply(Http $request, ?int $id, array $form): array
    {
        $owner = $this->owner($request, $id) ?? bin2hex(random_bytes(16));
        $params = $this->parameters($owner);
        $draft = $this->data->get($this->key($owner));
        if (is_array($draft)) {
            $proof = $this->sign($owner, self::DISCARD . ':' . $draft['revision']);
            $discard = $request->getQueryValue(self::DISCARD);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->clear($owner);
                $draft = null;
            } else {
                $params['_query'][self::DISCARD] = $proof;
            }
        }
        $saveQuery = $this->parameters($owner)['_query'] ?? [];
        $saveQuery[self::PROOF] = $this->sign($owner, self::PROOF);
        $form['action'] = $this->urls->getUrl('customer/group/save', ['_query' => $saveQuery]);
        $form['reset'] = $this->urls->getUrl($this->route($owner), $params);

        if (!$draft) {
            return $form;
        }
        foreach ($form['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $this->restore($field, $draft['fields']);
            }
            unset($field);
        }
        unset($group);

        return $form;
    }

    private function restore(array &$field, array $draft): void
    {
        $name = $field['name'];
        if ($field['disabled'] || !isset($draft[$name])) {
            return;
        }
        $value = $draft[$name];
        if ($name === 'code' && $field['type'] === 'text') {
            $field['value'] = $value;
        } elseif ($name === 'tax_class' && $field['type'] === 'select') {
            if ($this->hasOption($field['options'], $value)) {
                $field['value'] = $value;
            } else {
                $field['notice'] = trim($field['notice'] . ' ' . __('The submitted tax class is no longer available.'));
            }
        } elseif ($name === 'customer_group_excluded_websites' && $field['type'] === 'multiselect') {
            $available = array_values(array_filter($value, fn (string $id): bool => $this->hasOption($field['options'], $id)));
            $field['value'] = $available;
            if (count($available) !== count($value)) {
                $field['notice'] = trim($field['notice'] . ' ' . __('Some submitted websites are no longer available.'));
            }
        }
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

    private function route(int|string $owner): string
    {
        return is_int($owner) ? 'customer/group/edit' : 'customer/group/new';
    }

    private function parameters(int|string $owner): array
    {
        return is_int($owner) ? ['id' => $owner] : ['_query' => [self::FLOW => $owner]];
    }

    private function key(int|string $owner): string
    {
        return self::PROOF . '_' . (is_int($owner) ? 'edit_' : 'new_') . $owner;
    }

    private function sign(int|string $owner, string $intent): string
    {
        return $this->encryptor->hash($this->key($owner) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
