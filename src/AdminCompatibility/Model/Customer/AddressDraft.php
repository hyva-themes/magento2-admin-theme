<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Model\Metadata\FormFactory;
use Magento\Framework\App\Request\Http;

class AddressDraft
{
    private const FLOW = 'hyva_address_flow';
    private const PROOF = 'hyva_address_proof';
    private const RESET = 'hyva_address_reset';
    private const DRAFT = 'hyva_address_draft';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly FormFactory $forms,
        private readonly UrlInterface $urls
    ) {
    }

    public function prepare(Http $request, int $customer, int $address): array
    {
        $flow = $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $slot = $this->slot($customer, $address, $flow);
        if ($request->isGet()) {
            $slot->discardIfRequested($request, self::RESET);
        }
        $draft = $slot->entry() ?? [];

        return [
            'query' => ['_query' => [self::FLOW => $flow, self::PROOF => $slot->sign(self::PROOF)]],
            'values' => $draft['values'] ?? [],
            'attachments' => $draft['attachments'] ?? [],
            'error' => $draft['error'] ?? '',
            'reset' => $this->links($customer, $address, $flow, $slot->discardProof(self::RESET))['reset'],
        ];
    }

    public function record(Http $request, int $customer, int $address, array $response, bool $save): array
    {
        $flow = $this->drafts->signedFlow($request, self::FLOW, self::PROOF, self::PROOF, self::DRAFT, $customer, $address);
        if ($flow === null) {
            return [];
        }
        $slot = $this->slot($customer, $address, $flow);
        if ($save && ($response['error'] ?? null) === false && (int) ($response['data']['entity_id'] ?? 0) > 0) {
            $slot->clear();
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
        $slot->save($values, ['error' => $error, 'attachments' => $attachments]);

        return $this->links($customer, $address, $flow, $slot->discardProof(self::RESET));
    }

    public function attachmentProof(int $customer, int $address, array $paths): string
    {
        ksort($paths);
        return $this->drafts->slot('address_attachments', $customer, $address)->sign(json_encode($paths, JSON_THROW_ON_ERROR));
    }

    private function links(int $customer, int $address, string $flow, ?string $discard): array
    {
        $params = Addresses::params($customer) + [Addresses::ID => $address];
        $query = [self::FLOW => $flow];
        $reset = $discard === null ? [] : $query + [self::RESET => $discard];

        return [
            'resume' => $this->urls->getUrl(Addresses::ROUTE, $params + ['_query' => $query]),
            'reset' => $this->urls->getUrl(Addresses::ROUTE, $params + ['_query' => $reset]),
        ];
    }

    private function slot(int $customer, int $address, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::DRAFT, $customer, $address, $flow);
    }
}
