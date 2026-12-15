<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Hyva\AdminCompatibility\Model\Draft\EditorDraft;
use Magento\Framework\App\Request\Http;

class EditDraft extends EditorDraft
{
    protected const FLOW = 'hyva_admin_cms_flow';
    protected const PROOF = 'hyva_admin_cms_draft';
    protected const DISCARD = 'hyva_admin_cms_discard';
    private const TRANSPORT_FIELDS = [
        'form_key', 'back', 'page_id', 'block_id', 'tailwindcss', 'layout_update_xml', 'custom_layout_update_xml',
    ];

    public function enter(Http $request, string $kind, int $id): array
    {
        $context = $this->open($request, [$kind, $id]);

        return $context + ['pageRevision' => $context['entry']['pageRevision'] ?? null];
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
        $editor['saveUrl'] = $this->signedUrl([$kind, $id], $flow, 'save', 'save');
        $editor['resetUrl'] = !$context['discarding'] && $context['discardProof'] !== null
            ? $this->editUrl($kind, $id, $flow, $context['discardProof']) : '';

        return $editor;
    }

    public function flow(Http $request, string $kind, int $id, string $intent): ?string
    {
        return $this->signedFlowFor($request, [$kind, $id], $intent);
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
        $this->slot([$kind, $id], $flow)->save($values, ['pageRevision' => $pageRevision]);
    }

    public function bindFailedPageRevision(int $id, string $flow, \Closure $revision): void
    {
        $slot = $this->slot(['page', $id], $flow);
        $entry = $slot->entry();
        if ($entry !== null && !isset($entry['pageRevision'])) {
            $slot->amend(['pageRevision' => $revision()]);
        }
    }

    public function clear(string $kind, int $id, string $flow): void
    {
        $this->slot([$kind, $id], $flow)->clear();
    }

    public function editUrl(string $kind, int $id, string $flow, ?string $discard = null): string
    {
        return $this->editUrlFor([$kind, $id], $flow, $discard);
    }

    protected function route(array $owner, string $action): string
    {
        return 'cms/' . $owner[0] . '/' . $action;
    }

    protected function recordParams(array $owner): array
    {
        return $owner[1] ? [$owner[0] . '_id' => $owner[1]] : [];
    }
}
