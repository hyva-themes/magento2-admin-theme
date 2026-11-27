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

class TaxRuleDraft
{
    private const FLOW = 'hyva_admin_tax_rule_flow';
    private const PROOF = 'hyva_admin_tax_rule_draft';
    private const DISCARD = 'hyva_admin_tax_rule_discard';
    private const TEXT = ['code' => 255, 'priority' => 32, 'position' => 32];
    private const MULTISELECT = ['tax_customer_class', 'tax_product_class', 'tax_rate'];

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $ruleId): ?string
    {
        $flow = $this->flow($request);
        $proof = $request->getQueryValue(self::PROOF);

        return $flow !== null && is_string($proof) && hash_equals($this->sign($ruleId, $flow, self::PROOF), $proof)
            ? $flow : null;
    }

    public function prepare(Http $request, int $ruleId): array
    {
        $flow = $this->flow($request) ?? bin2hex(random_bytes(16));
        $draft = $this->data->get($this->key($ruleId, $flow));
        $parameters = $this->parameters($ruleId, $flow);
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($ruleId, $flow, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->clear($ruleId, $flow);
                $draft = null;
            } else {
                $parameters['_query'][self::DISCARD] = $proof;
            }
        }

        $save = ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($ruleId, $flow, self::PROOF)]];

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
                static fn ($id) => (is_string($id) || is_int($id)) && ctype_digit((string) $id) && (int) $id > 0
            )));
        }
        $values['calculate_subtotal'] = in_array($post['calculate_subtotal'] ?? null, [1, '1'], true) ? '1' : '';

        $this->data->set($this->key($ruleId, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => $values,
        ]);
    }

    public function clear(int $ruleId, string $flow): void
    {
        $this->data->clear($this->key($ruleId, $flow));
    }

    public function editUrl(int $ruleId, string $flow): string
    {
        return $this->urls->getUrl($this->route($ruleId), $this->parameters($ruleId, $flow));
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    private function route(int $ruleId): string
    {
        return $ruleId ? 'tax/rule/edit' : 'tax/rule/new';
    }

    private function parameters(int $ruleId, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($ruleId ? ['rule' => $ruleId] : []);
    }

    private function key(int $ruleId, string $flow): string
    {
        return self::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . $ruleId . '_' . $flow;
    }

    private function sign(int $ruleId, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($ruleId, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
