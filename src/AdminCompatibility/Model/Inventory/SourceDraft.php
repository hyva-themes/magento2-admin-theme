<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Inventory;

use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class SourceDraft
{
    private const FLOW = 'hyva_admin_source_flow';
    private const PROOF = 'hyva_admin_source_draft';
    private const DISCARD = 'hyva_admin_source_discard';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    public function matches(Http $request, ?string $code, ?string $flow): bool
    {
        $proof = $request->getQueryValue(self::PROOF);

        return ($code !== null || $flow !== null) && is_string($proof)
            && hash_equals($this->sign($code, $flow, self::PROOF), $proof);
    }

    public function prepare(Http $request, ?string $code): array
    {
        $flow = $code === null ? ($this->flow($request) ?? bin2hex(random_bytes(16))) : null;
        $key = $this->key($code, $flow);
        $draft = $this->data->get($key);
        $reset = $this->parameters($code, $flow);
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($code, $flow, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->data->clear($key);
                $draft = null;
            } else {
                $reset['_query'][self::DISCARD] = $proof;
            }
        }

        $save = ['_query' => $flow === null ? [] : [self::FLOW => $flow]];
        $save['_query'][self::PROOF] = $this->sign($code, $flow, self::PROOF);
        $route = 'inventory/source/save';

        return [
            'values' => $draft['values'] ?? [],
            'action' => $this->urls->getUrl($route, $save + ['back' => 1]),
            'reset' => $this->urls->getUrl($this->route($code), $reset),
            'saveOptions' => [
                ['url' => $this->urls->getUrl($route, $save), 'label' => __('Save & Close')],
                ['url' => $this->urls->getUrl($route, $save + ['redirect_to_new' => 1]), 'label' => __('Save & New')],
            ],
        ];
    }

    public function remember(?string $code, ?string $flow, array $values): void
    {
        $this->data->set($this->key($code, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => array_diff_key($values, ['id_field_name' => true, 'disable_source_code' => true])
                + ['latitude' => '', 'longitude' => ''],
        ]);
    }

    public function clear(?string $code, ?string $flow): void
    {
        $this->data->clear($this->key($code, $flow));
    }

    public function editUrl(?string $code, ?string $flow): string
    {
        return $this->urls->getUrl($this->route($code), $this->parameters($code, $flow));
    }

    private function route(?string $code): string
    {
        return $code === null ? 'inventory/source/new' : 'inventory/source/edit';
    }

    private function parameters(?string $code, ?string $flow): array
    {
        return $code === null ? ['_query' => [self::FLOW => $flow]] : ['source_code' => $code];
    }

    private function key(?string $code, ?string $flow): string
    {
        $owner = $code === null ? 'new:' . $flow : 'edit:' . $code;

        return self::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . hash('sha256', $owner);
    }

    private function sign(?string $code, ?string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($code, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
