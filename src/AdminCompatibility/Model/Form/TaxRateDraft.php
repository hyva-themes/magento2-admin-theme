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
use Magento\Backend\Model\UrlInterface;
use Magento\Directory\Model\Config\Source\Country;
use Magento\Framework\App\Request\Http;

class TaxRateDraft
{
    private const FLOW = 'hyva_admin_tax_rate_flow';
    private const PROOF = 'hyva_admin_tax_rate_draft';
    private const DISCARD = 'hyva_admin_tax_rate_discard';
    private const TEXT = ['code', 'tax_postcode', 'zip_from', 'zip_to', 'rate'];

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls,
        private readonly Country $countries
    ) {
    }

    public function signedFlow(Http $request, int $id): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, self::PROOF, self::PROOF, $id);
    }

    public function prepare(Http $request, int $id): array
    {
        $flow = $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $slot = $this->slot($id, $flow);
        $slot->discardIfRequested($request, self::DISCARD);
        $reset = $this->parameters($id, $flow);
        $proof = $slot->discardProof(self::DISCARD);
        if ($proof !== null) {
            $reset['_query'][self::DISCARD] = $proof;
        }

        return [
            'values' => $slot->values(),
            'action' => $this->urls->getUrl('tax/rate/save', ['_query' => [
                self::FLOW => $flow,
                self::PROOF => $slot->sign(self::PROOF),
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

        $this->slot($id, $flow)->save($values);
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
        $this->slot($id, $flow)->clear();
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl($this->route($id), $this->parameters($id, $flow));
    }

    private function route(int $id): string
    {
        return $id ? 'tax/rate/edit' : 'tax/rate/add';
    }

    private function parameters(int $id, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($id ? ['rate' => $id] : []);
    }

    private function slot(int $id, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id, $flow);
    }
}
