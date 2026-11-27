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
use Magento\Directory\Model\Config\Source\Country;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class TaxRateDraft
{
    private const FLOW = 'hyva_admin_tax_rate_flow';
    private const PROOF = 'hyva_admin_tax_rate_draft';
    private const DISCARD = 'hyva_admin_tax_rate_discard';
    private const TEXT = ['code', 'tax_postcode', 'zip_from', 'zip_to', 'rate'];

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls,
        private readonly Country $countries
    ) {
    }

    public function signedFlow(Http $request, int $id): ?string
    {
        $flow = $this->flow($request);
        $proof = $request->getQueryValue(self::PROOF);

        return $flow !== null && is_string($proof) && hash_equals($this->sign($id, $flow, self::PROOF), $proof) ? $flow : null;
    }

    public function prepare(Http $request, int $id): array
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

        return [
            'values' => $draft['values'] ?? [],
            'action' => $this->urls->getUrl('tax/rate/save', ['_query' => [
                self::FLOW => $flow,
                self::PROOF => $this->sign($id, $flow, self::PROOF),
            ]]),
            'resetUrl' => $this->urls->getUrl($this->route($id), $reset),
        ];
    }

    public function remember(int $id, string $flow, array $post): void
    {
        $values = ['zip_is_range' => ($post['zip_is_range'] ?? null) === '1' ? '1' : ''];
        foreach (self::TEXT as $name) {
            if (is_string($post[$name] ?? null)) {
                $values[$name] = $post[$name];
            }
        }
        $country = $post['tax_country_id'] ?? null;
        if (is_string($country) && preg_match('/\A[A-Z]{2}\z/', $country)) {
            $values['tax_country_id'] = $country;
        }
        $region = $post['tax_region_id'] ?? null;
        if (is_string($region) && ($region === '' || ctype_digit($region))) {
            $values['tax_region_id'] = $region;
        }
        $titles = $post['title'] ?? [];
        $values['title'] = is_array($titles) ? array_filter($titles, 'is_string') : [];

        $this->data->set($this->key($id, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => $values,
        ]);
    }

    public function formContext(array $values): array
    {
        $country = $values['tax_country_id'] ?? null;
        if ($country === null || !in_array($country, array_column($this->countries->toOptionArray(false, 'US'), 'value'), true)) {
            return [];
        }

        return array_intersect_key($values, ['tax_country_id' => true, 'tax_region_id' => true]);
    }

    public function clear(int $id, string $flow): void
    {
        $this->data->clear($this->key($id, $flow));
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl($this->route($id), $this->parameters($id, $flow));
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    private function route(int $id): string
    {
        return $id ? 'tax/rate/edit' : 'tax/rate/add';
    }

    private function parameters(int $id, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($id ? ['rate' => $id] : []);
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
