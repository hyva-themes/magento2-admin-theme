<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

abstract class FormDraft
{
    protected const ROUTE = '';
    protected const FLOW = '';
    protected const PROOF = '';
    protected const DISCARD = '';
    protected const RECORD_PARAM = 'id';
    protected const CONTINUE_VALUE = 'edit';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function enter(Http $request, int $id): array
    {
        $flow = $this->flow($request, $id, 'edit');
        $owned = $flow !== null;
        $flow ??= bin2hex(random_bytes(16));
        $entry = $owned ? $this->data->get($this->key($id, $flow)) : null;
        $revision = $entry['revision'] ?? null;
        $proof = $revision === null ? null : $this->sign($id, $flow, static::DISCARD . ':' . $revision);
        $discard = $request->getQueryValue(static::DISCARD);
        $discarding = $proof !== null && is_string($discard) && hash_equals($proof, $discard);

        return [
            'owned' => $owned,
            'flow' => $flow,
            'discarding' => $discarding,
            'discardProof' => $proof,
            'values' => $discarding ? [] : ($entry['values'] ?? []),
        ];
    }

    public function decorate(int $id, array $editor, array $context): array
    {
        $flow = $context['flow'];
        if ($context['discarding']) {
            $this->clear($id, $flow);
        }
        $editor['action'] = $this->urls->getUrl(static::ROUTE . 'save', $this->parameters($id, $flow, 'save'));
        if ($editor['continueUrl']) {
            $editor['continueUrl'] = $this->urls->getUrl(
                static::ROUTE . 'save',
                ['back' => static::CONTINUE_VALUE] + $this->parameters($id, $flow, 'continue')
            );
        }
        if ($editor['reset'] && !$context['discarding'] && $context['discardProof'] !== null) {
            $editor['reset'] = $this->editUrl($id, $flow, $context['discardProof']);
        }

        return $editor;
    }

    public function flow(Http $request, int $id, string $intent): ?string
    {
        $flow = $request->getQueryValue(static::FLOW);
        $proof = $request->getQueryValue(static::PROOF);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow) && is_string($proof)
            && hash_equals($this->sign($id, $flow, $intent), $proof) ? $flow : null;
    }

    public function remember(int $id, string $flow, array $values): void
    {
        unset($values['form_key']);
        foreach (['from_date', 'to_date'] as $field) {
            if (($values[$field] ?? null) instanceof \DateTimeInterface) {
                $values[$field] = $values[$field]->format('Y-m-d');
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

    public function editUrl(int $id, string $flow, ?string $discard = null): string
    {
        $params = $this->parameters($id, $flow, 'edit');
        if ($id) {
            $params[static::RECORD_PARAM] = $id;
        }
        if ($discard !== null) {
            $params['_query'][static::DISCARD] = $discard;
        }

        return $this->urls->getUrl(static::ROUTE . 'edit', $params);
    }

    private function parameters(int $id, string $flow, string $intent): array
    {
        return ['_query' => [static::FLOW => $flow, static::PROOF => $this->sign($id, $flow, $intent)]];
    }

    private function key(int $id, string $flow): string
    {
        return static::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . $id . '_' . $flow;
    }

    private function sign(int $id, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($id, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
