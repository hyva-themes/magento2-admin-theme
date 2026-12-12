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
use Hyva\AdminFoundation\Model\Value;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

class TaxRuleDraft
{
    private const FLOW = 'hyva_admin_tax_rule_flow';
    private const PROOF = 'hyva_admin_tax_rule_draft';
    private const DISCARD = 'hyva_admin_tax_rule_discard';
    private const TEXT = ['code' => 255, 'priority' => 32, 'position' => 32];
    private const MULTISELECT = ['tax_customer_class', 'tax_product_class', 'tax_rate'];

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $ruleId): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, self::PROOF, self::PROOF, $ruleId);
    }

    public function prepare(Http $request, int $ruleId): array
    {
        $flow = $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $slot = $this->slot($ruleId, $flow);
        $draft = $slot->entry();
        $parameters = $this->parameters($ruleId, $flow);
        if ($slot->discardIfRequested($request, self::DISCARD)) {
            $draft = null;
        } elseif ($draft !== null) {
            $parameters['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }

        $save = ['_query' => [self::FLOW => $flow, self::PROOF => $slot->sign(self::PROOF)]];

        return [
            'values' => $draft['values'] ?? [],
            'action' => $this->urls->getUrl('tax/rule/save', $save),
            'continueUrl' => $this->urls->getUrl('tax/rule/save', $save + ['back' => 1]),
            'reset' => $this->urls->getUrl($this->route($ruleId), $parameters),
        ];
    }

    public function remember(int $ruleId, string $flow, array $post): void
    {
        $values = [];
        foreach (self::TEXT as $name => $length) {
            $value = $post[$name] ?? null;
            if (is_string($value) || is_int($value)) {
                $values[$name] = mb_substr((string) $value, 0, $length);
            }
        }
        foreach (self::MULTISELECT as $name) {
            $selection = $post[$name] ?? [];
            $values[$name] = array_values(array_unique(array_filter(
                is_array($selection) ? $selection : [],
                static fn ($id) => Value::id($id) !== null
            )));
        }
        $values['calculate_subtotal'] = in_array($post['calculate_subtotal'] ?? null, [1, '1'], true) ? '1' : '';

        $this->slot($ruleId, $flow)->save($values);
    }

    public function clear(int $ruleId, string $flow): void
    {
        $this->slot($ruleId, $flow)->clear();
    }

    public function editUrl(int $ruleId, string $flow): string
    {
        return $this->urls->getUrl($this->route($ruleId), $this->parameters($ruleId, $flow));
    }

    private function route(int $ruleId): string
    {
        return $ruleId ? 'tax/rule/edit' : 'tax/rule/new';
    }

    private function parameters(int $ruleId, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($ruleId ? ['rule' => $ruleId] : []);
    }

    private function slot(int $ruleId, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $ruleId, $flow);
    }
}
