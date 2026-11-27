<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Serialize;

class FormDraft
{
    public const PROOF = 'hyva_admin_widget_draft';
    public const RETRY = 'hyva_admin_widget_retry';
    public const DISCARD = 'hyva_admin_widget_discard';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly Serialize $serializer
    ) {
    }

    public function entry(Http $request): ?array
    {
        $id = $request->getParam('instance_id');
        if ($id !== null) {
            return $this->isId($id) ? ['instance_id' => (int) $id] : null;
        }
        $code = $request->getParam('code');
        $theme = $request->getParam('theme_id');

        return is_string($code) && preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/', $code) && $this->isId($theme)
            ? ['code' => $code, 'theme_id' => (int) $theme]
            : null;
    }

    public function proof(array $entry): string
    {
        return $this->encryptor->hash($this->key($entry) . ':' . $this->formKey->getFormKey());
    }

    public function submitted(Http $request, array $entry): ?array
    {
        $post = $request->getPostValue();
        if (!$request->isPost() || $request->isAjax() || !is_array($post)
            || !is_string($post['form_key'] ?? null) || !hash_equals($this->formKey->getFormKey(), $post['form_key'])
            || !is_string($post[self::PROOF] ?? null) || !hash_equals($this->proof($entry), $post[self::PROOF])
        ) {
            return null;
        }
        $fields = [
            'title' => $post['title'] ?? null,
            'sort_order' => $post['sort_order'] ?? '0',
            'store_ids' => $post['store_ids'] ?? ['0'],
            'widget_parameters' => $post['parameters'] ?? [],
            'placements' => $post['widget_instance'] ?? [],
        ];
        if ($fields['store_ids'] === '') {
            $fields['store_ids'] = [];
        }
        if (!is_string($fields['title']) || !is_string($fields['sort_order']) || !is_array($fields['store_ids'])
            || !array_is_list($fields['store_ids']) || array_filter($fields['store_ids'], static fn ($id): bool =>
                !is_string($id) || !preg_match('/\A[0-9]{1,10}\z/', $id))
            || !is_array($fields['widget_parameters']) || !is_array($fields['placements'])
            || strlen($this->serializer->serialize($fields)) > 262144
        ) {
            return null;
        }

        return $fields;
    }

    public function get(array $entry): ?array
    {
        $draft = $this->data->get($this->key($entry));

        return is_array($draft) && is_string($draft['proof'] ?? null) && is_array($draft['fields'] ?? null)
            && hash_equals($this->proof($entry), $draft['proof']) ? $draft['fields'] : null;
    }

    public function save(array $entry, array $fields): void
    {
        $this->data->set($this->key($entry), ['proof' => $this->proof($entry), 'fields' => $fields]);
    }

    public function clear(array $entry): void
    {
        $this->data->clear($this->key($entry));
    }

    private function key(array $entry): string
    {
        return self::PROOF . '_' . hash('sha256', implode(':', $entry));
    }

    private function isId(mixed $value): bool
    {
        return (is_string($value) || is_int($value)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value);
    }
}
