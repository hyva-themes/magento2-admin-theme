<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class EditDraft
{
    private const FLOW = 'hyva_admin_cms_flow';
    private const PROOF = 'hyva_admin_cms_draft';
    private const DISCARD = 'hyva_admin_cms_discard';
    private const TRANSPORT_FIELDS = [
        'form_key', 'back', 'page_id', 'block_id', 'tailwindcss', 'layout_update_xml', 'custom_layout_update_xml',
    ];

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function enter(Http $request, string $kind, int $id): array
    {
        $flow = $this->flow($request, $kind, $id, 'edit');
        $owned = $flow !== null;
        $flow ??= bin2hex(random_bytes(16));
        $entry = $owned ? $this->data->get($this->key($kind, $id, $flow)) : null;
        $revision = $entry['revision'] ?? null;
        $proof = $revision === null ? null : $this->sign($kind, $id, $flow, self::DISCARD . ':' . $revision);
        $discard = $request->getQueryValue(self::DISCARD);
        $discarding = $proof !== null && is_string($discard) && hash_equals($proof, $discard);

        return [
            'owned' => $owned,
            'flow' => $flow,
            'discarding' => $discarding,
            'discardProof' => $proof,
            'values' => $discarding ? [] : ($entry['values'] ?? []),
            'pageRevision' => $discarding ? null : ($entry['pageRevision'] ?? null),
        ];
    }

    public function decorate(string $kind, int $id, array $editor, array $context): array
    {
        $flow = $context['flow'];
        if ($context['discarding']) {
            $this->clear($kind, $id, $flow);
        }
        if ($context['pageRevision'] !== null) {
            $editor['hidden'][PageRevision::FIELD] = $context['pageRevision'];
        }
        $editor['saveUrl'] = $this->urls->getUrl('cms/' . $kind . '/save', $this->parameters($kind, $id, $flow, 'save'));
        $editor['resetUrl'] = !$context['discarding'] && $context['discardProof'] !== null
            ? $this->editUrl($kind, $id, $flow, $context['discardProof']) : '';

        return $editor;
    }

    public function flow(Http $request, string $kind, int $id, string $intent): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);
        $proof = $request->getQueryValue(self::PROOF);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow) && is_string($proof)
            && hash_equals($this->sign($kind, $id, $flow, $intent), $proof) ? $flow : null;
    }

    public function remember(
        string $kind,
        int $id,
        string $flow,
        array $failed,
        array $posted,
        ?string $pageRevision = null
    ): void {
        $values = array_diff_key(array_intersect_key($failed, $posted), array_fill_keys(self::TRANSPORT_FIELDS, true));
        $values = array_filter($values, static function (mixed $value): bool {
            return $value === null || is_scalar($value) || (is_array($value) && array_filter($value, 'is_scalar') === $value);
        });
        $this->data->set($this->key($kind, $id, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => $values,
            'pageRevision' => $pageRevision,
        ]);
    }

    public function bindFailedPageRevision(int $id, string $flow, \Closure $revision): void
    {
        $key = $this->key('page', $id, $flow);
        $entry = $this->data->get($key);
        if (isset($entry['revision']) && !isset($entry['pageRevision'])) {
            $entry['pageRevision'] = $revision();
            $this->data->set($key, $entry);
        }
    }

    public function clear(string $kind, int $id, string $flow): void
    {
        $this->data->clear($this->key($kind, $id, $flow));
    }

    public function editUrl(string $kind, int $id, string $flow, ?string $discard = null): string
    {
        $params = $this->parameters($kind, $id, $flow, 'edit');
        if ($id) {
            $params[$kind . '_id'] = $id;
        }
        if ($discard !== null) {
            $params['_query'][self::DISCARD] = $discard;
        }

        return $this->urls->getUrl('cms/' . $kind . '/edit', $params);
    }

    private function parameters(string $kind, int $id, string $flow, string $intent): array
    {
        return ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($kind, $id, $flow, $intent)]];
    }

    private function key(string $kind, int $id, string $flow): string
    {
        return self::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . $kind . '_' . $id . '_' . $flow;
    }

    private function sign(string $kind, int $id, string $flow, string $intent): string
    {
        return $this->encryptor->hash($this->key($kind, $id, $flow) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
