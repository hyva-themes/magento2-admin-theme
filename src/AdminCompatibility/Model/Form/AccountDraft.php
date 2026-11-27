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
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Serialize;

class AccountDraft
{
    public const PROOF = 'hyva_admin_account_draft';
    public const FIELDS = ['username', 'firstname', 'lastname', 'email', 'interface_locale'];
    private const RESET = 'hyva_admin_account_reset';

    public function __construct(
        private readonly Serialize $serializer,
        private readonly Session $session,
        private readonly DataPersistorInterface $data,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function accountId(): int
    {
        return (int) $this->session->getUser()?->getId();
    }

    public function proof(int $id): string
    {
        return $this->sign($id, self::PROOF);
    }

    public function matches(Http $request, int $id): bool
    {
        $proof = $request->getPostValue(self::PROOF);
        if (!$id || $request->getPostValue('user_id') !== (string) $id || !is_string($proof)
            || !hash_equals($this->proof($id), $proof)
        ) {
            return false;
        }
        foreach (self::FIELDS as $name) {
            $value = $request->getPostValue($name);
            if (!is_string($value) || strlen($value) > 1024 || $value !== $request->getParam($name)) {
                return false;
            }
        }

        return true;
    }

    public function remember(int $id, array $submitted, array $original): void
    {
        $values = array_intersect_key($submitted, array_fill_keys(self::FIELDS, true));
        $version = $this->version($original);
        if (hash_equals($version, $this->version($values))) {
            $this->clear($id);
            return;
        }

        $this->data->set($this->key($id), [
            'values' => $values,
            'original' => $version,
            'revision' => bin2hex(random_bytes(16)),
        ]);
    }

    public function restore(Http $request, int $id, Form $form): ?string
    {
        $draft = $this->data->get($this->key($id));
        if (!is_array($draft)) {
            return null;
        }
        $original = [];
        foreach (self::FIELDS as $name) {
            $original[$name] = $form->getElement($name)->getValue();
        }
        $reset = $this->sign($id, self::RESET . ':' . $draft['revision']);
        $provided = $request->getQueryValue(self::RESET);
        if (!hash_equals($draft['original'], $this->version($original))
            || (is_string($provided) && hash_equals($reset, $provided))
        ) {
            $this->clear($id);
            return null;
        }
        foreach ($draft['values'] as $name => $value) {
            $field = $form->getElement($name);
            if (!$field->getDisabled() && !$field->getReadonly()
                && ($name !== 'interface_locale' || in_array($value, array_column($field->getValues(), 'value'), true))
            ) {
                $field->setValue($value);
            }
        }

        return $this->urls->getUrl('adminhtml/system_account/index', ['_query' => [self::RESET => $reset]]);
    }

    public function clear(int $id): void
    {
        $this->data->clear($this->key($id));
    }

    private function version(array $data): string
    {
        $values = array_map(static fn (string $name): string => (string) ($data[$name] ?? ''), self::FIELDS);

        return hash('sha256', $this->serializer->serialize($values));
    }

    private function sign(int $id, string $intent): string
    {
        return $this->encryptor->hash($this->key($id) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }

    private function key(int $id): string
    {
        return self::PROOF . '_' . $id;
    }
}
