<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Hyva\AdminCompatibility\Model\Draft\EditorDraft;
use Magento\Framework\App\Request\Http;

abstract class FormDraft extends EditorDraft
{
    protected const ROUTE = '';
    protected const RECORD_PARAM = 'id';
    protected const CONTINUE_VALUE = 'edit';

    public function enter(Http $request, int $id): array
    {
        return $this->open($request, [$id]);
    }

    public function decorate(int $id, array $editor, array $context): array
    {
        $flow = $context['flow'];
        if ($context['discarding']) {
            $this->clear($id, $flow);
        }
        $editor['action'] = $this->signedUrl([$id], $flow, 'save', 'save');
        if ($editor['continueUrl']) {
            $editor['continueUrl'] = $this->signedUrl([$id], $flow, 'save', 'continue', ['back' => static::CONTINUE_VALUE]);
        }
        if ($editor['reset'] && !$context['discarding'] && $context['discardProof'] !== null) {
            $editor['reset'] = $this->editUrl($id, $flow, $context['discardProof']);
        }

        return $editor;
    }

    public function flow(Http $request, int $id, string $intent): ?string
    {
        return $this->signedFlowFor($request, [$id], $intent);
    }

    public function remember(int $id, string $flow, array $values): void
    {
        unset($values['form_key']);
        foreach (['from_date', 'to_date'] as $field) {
            if (($values[$field] ?? null) instanceof \DateTimeInterface) {
                $values[$field] = $values[$field]->format('Y-m-d');
            }
        }
        $this->slot([$id], $flow)->save($values);
    }

    public function clear(int $id, string $flow): void
    {
        $this->slot([$id], $flow)->clear();
    }

    public function editUrl(int $id, string $flow, ?string $discard = null): string
    {
        return $this->editUrlFor([$id], $flow, $discard);
    }

    protected function route(array $owner, string $action): string
    {
        return static::ROUTE . $action;
    }

    protected function recordParams(array $owner): array
    {
        return $owner[0] ? [static::RECORD_PARAM => $owner[0]] : [];
    }
}
