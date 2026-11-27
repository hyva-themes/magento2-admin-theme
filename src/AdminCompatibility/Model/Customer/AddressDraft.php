<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Model\Metadata\FormFactory;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class AddressDraft
{
    private const FLOW = 'hyva_address_flow';
    private const PROOF = 'hyva_address_proof';
    private const RESET = 'hyva_address_reset';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormFactory $forms,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function prepare(Http $request, int $customer, int $address): array
    {
        $flow = $this->flow($request) ?? bin2hex(random_bytes(16));
        $key = $this->key($customer, $address, $flow);
        $draft = $this->data->get($key) ?: [];
        $reset = $request->getQueryValue(self::RESET);
        if ($request->isGet() && isset($draft['revision']) && is_string($reset)
            && hash_equals($this->sign($key, $draft['revision']), $reset)
        ) {
            $this->data->clear($key);
            $draft = [];
        }

        return [
            'query' => ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($key, self::PROOF)]],
            'values' => $draft['values'] ?? [],
            'attachments' => $draft['attachments'] ?? [],
            'error' => $draft['error'] ?? '',
            'reset' => $this->links($customer, $address, $flow, $draft['revision'] ?? '')['reset'],
        ];
    }

    public function record(Http $request, int $customer, int $address, array $response, bool $save): array
    {
        $flow = $this->flow($request);
        $proof = $request->getQueryValue(self::PROOF);
        if ($flow === null || !is_string($proof)
            || !hash_equals($this->sign($key = $this->key($customer, $address, $flow), self::PROOF), $proof)
        ) {
            return [];
        }
        if ($save && ($response['error'] ?? null) === false && (int) ($response['data']['entity_id'] ?? 0) > 0) {
            $this->data->clear($key);
            return [];
        }
        if (($response['error'] ?? null) !== true || ($save && !$request->getPostValue(AddressAttachments::PROOF))) {
            return [];
        }

        $attributes = $this->forms->create('customer_address', 'adminhtml_customer_address')->getAttributes();
        $attachments = [];
        foreach ($attributes as $code => $attribute) {
            if (in_array($attribute->getFrontendInput(), ['file', 'image'], true)) {
                $file = AttachmentField::postedPath($request->getPostValue($code));
                if ($file !== null && $file !== '' && !str_contains(ltrim($file, '/'), '/')) {
                    $attachments[] = $code;
                }
                unset($attributes[$code]);
            }
        }
        $fields = $attributes + array_fill_keys(['region_id', 'region', 'default_billing', 'default_shipping'], true);
        unset($fields['entity_id'], $fields['parent_id']);
        $values = array_filter(array_intersect_key($request->getPostValue(), $fields), static fn (mixed $value): bool =>
            is_string($value) || (is_array($value) && array_is_list($value) && array_filter($value, 'is_string') === $value));
        if (!$values) {
            return [];
        }

        $error = implode(' ', array_filter((array) ($response['messages'] ?? []), 'is_string'));
        $revision = bin2hex(random_bytes(16));
        $this->data->set($key, ['revision' => $revision, 'error' => $error, 'values' => $values, 'attachments' => $attachments]);

        return $this->links($customer, $address, $flow, $revision);
    }

    public function attachmentProof(int $customer, int $address, array $paths): string
    {
        ksort($paths);
        return $this->sign('address_attachments_' . $customer . '_' . $address, json_encode($paths, JSON_THROW_ON_ERROR));
    }

    private function links(int $customer, int $address, string $flow, string $revision): array
    {
        $params = Addresses::params($customer) + [Addresses::ID => $address];
        $query = [self::FLOW => $flow];
        $reset = $revision === '' ? [] : $query + [
            self::RESET => $this->sign($this->key($customer, $address, $flow), $revision),
        ];

        return [
            'resume' => $this->urls->getUrl(Addresses::ROUTE, $params + ['_query' => $query]),
            'reset' => $this->urls->getUrl(Addresses::ROUTE, $params + ['_query' => $reset]),
        ];
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    private function key(int $customer, int $address, string $flow): string
    {
        return 'hyva_address_draft_' . (int) $this->session->getUser()?->getId() . '_' . $customer . '_' . $address . '_' . $flow;
    }

    private function sign(string $key, string $intent): string
    {
        return $this->encryptor->hash($key . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
