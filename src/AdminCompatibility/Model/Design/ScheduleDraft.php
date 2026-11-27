<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class ScheduleDraft
{
    private const FLOW = 'hyva_admin_design_schedule_flow';
    private const PROOF = 'hyva_admin_design_schedule_draft';
    private const DISCARD = 'hyva_admin_design_schedule_discard';
    private const EDIT = 'adminhtml/system_design/edit';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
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
        $bound = is_array($draft);
        $params = $id ? ['id' => $id] : [];
        $reset = [self::FLOW => $flow];
        if ($bound) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($id, $flow, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->clear($id, $flow);
                $draft = null;
            } else {
                $reset[self::DISCARD] = $proof;
            }
        }

        return [
            'values' => $draft['values'] ?? [],
            'bound' => $bound,
            'reset' => $this->urls->getUrl(self::EDIT, $params + ['_query' => $reset]),
            'action' => $this->urls->getUrl('adminhtml/system_design/save', $params + ['_query' => [
                self::FLOW => $flow, self::PROOF => $this->sign($id, $flow, self::PROOF),
            ]]),
        ];
    }

    public function remember(int $id, string $flow, array $filtered): void
    {
        $values = [];
        foreach (['store_id', 'design'] as $name) {
            if (is_scalar($filtered[$name] ?? null) && ctype_digit((string) $filtered[$name])) {
                $values[$name] = (string) $filtered[$name];
            }
        }
        foreach (['date_from', 'date_to'] as $name) {
            $date = $filtered[$name] ?? '';
            if (is_string($date) && ($date === '' || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date))) {
                $values[$name] = $date;
            }
        }
        $this->data->set($this->key($id, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => $values,
        ]);
    }

    public function clear(int $id, string $flow): void
    {
        $this->data->clear($this->key($id, $flow));
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl(self::EDIT, ($id ? ['id' => $id] : []) + ['_query' => [self::FLOW => $flow]]);
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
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
