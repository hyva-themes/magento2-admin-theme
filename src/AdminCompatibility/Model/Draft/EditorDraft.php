<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Draft;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

/**
 * Draft recovery for a record editor whose edit, save and "save and continue" URLs are signed per editing tab.
 *
 * A subclass names its query parameters (FLOW, PROOF, DISCARD), how a record is addressed (route() and
 * recordParams()) and exposes its own public methods; the owner is the list of values that identify the record
 * (for example [$id], or [$kind, $id]).
 */
abstract class EditorDraft
{
    protected const FLOW = '';
    protected const PROOF = '';
    protected const DISCARD = '';

    public function __construct(
        protected readonly DraftStore $drafts,
        protected readonly UrlInterface $urls
    ) {
    }

    /**
     * The route of an editor action ("edit", "save") for the record.
     */
    abstract protected function route(array $owner, string $action): string;

    /**
     * The route parameters that address an existing record on its edit page.
     */
    abstract protected function recordParams(array $owner): array;

    /**
     * Opens the editor: an owned flow (signed edit link), its stored entry and whether this request discards it.
     */
    protected function open(Http $request, array $owner): array
    {
        $flow = $this->signedFlowFor($request, $owner, 'edit');
        $owned = $flow !== null;
        $flow ??= $this->drafts->newFlow();
        $slot = $this->slot($owner, $flow);
        $entry = $owned ? $slot->entry() : null;
        $proof = $entry === null ? null : $slot->discardProof(static::DISCARD);
        $discard = $request->getQueryValue(static::DISCARD);
        $discarding = $proof !== null && is_string($discard) && hash_equals($proof, $discard);

        return [
            'owned' => $owned,
            'flow' => $flow,
            'discarding' => $discarding,
            'discardProof' => $proof,
            'values' => $discarding ? [] : ($entry['values'] ?? []),
            'entry' => $discarding ? null : $entry,
        ];
    }

    protected function signedFlowFor(Http $request, array $owner, string $intent): ?string
    {
        return $this->drafts->signedFlow($request, static::FLOW, static::PROOF, $intent, static::PROOF, ...$owner);
    }

    protected function signedUrl(
        array $owner,
        string $flow,
        string $action,
        string $intent,
        array $params = [],
        array $query = []
    ): string {
        return $this->urls->getUrl($this->route($owner, $action), $params + ['_query' => [
            static::FLOW => $flow,
            static::PROOF => $this->slot($owner, $flow)->sign($intent),
        ] + $query]);
    }

    protected function editUrlFor(array $owner, string $flow, ?string $discard = null): string
    {
        $query = $discard === null ? [] : [static::DISCARD => $discard];

        return $this->signedUrl($owner, $flow, 'edit', 'edit', $this->recordParams($owner), $query);
    }

    protected function slot(array $owner, string $flow): DraftSlot
    {
        return $this->drafts->slot(static::PROOF, ...[...$owner, $flow]);
    }
}
