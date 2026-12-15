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
use Magento\Framework\App\Request\Http;

class VariableDraft
{
    private const FLOW = 'hyva_admin_variable_flow';
    private const PROOF = 'hyva_admin_variable_draft';
    private const DISCARD = 'hyva_admin_variable_discard';
    private const EDIT = 'adminhtml/system_variable/edit';
    private const VALUES = ['variable[html_value]' => 'html_value', 'variable[plain_value]' => 'plain_value'];
    private const TEXT = ['variable[code]' => 'code', 'variable[name]' => 'name'];
    private const INHERIT = 'variable[use_default_value]';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id, int $store): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, self::PROOF, self::PROOF, $id, $store);
    }

    public function apply(Http $request, int $id, int $store, array $editor, bool $canInherit): array
    {
        $flow = $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $slot = $this->slot($id, $store, $flow);
        $draft = $slot->entry();
        $reset = $this->params($id, $store, $flow);
        if ($slot->discardIfRequested($request, self::DISCARD)) {
            $draft = null;
        } elseif ($draft !== null) {
            $reset['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }

        $query = http_build_query([self::FLOW => $flow, self::PROOF => $slot->sign(self::PROOF)]);
        foreach (['action', 'continueUrl'] as $name) {
            $editor[$name] .= (str_contains($editor[$name], '?') ? '&' : '?') . $query;
        }
        $editor['reset'] = $this->urls->getUrl(self::EDIT, $reset);
        if ($draft) {
            // Values of a refused save: the form starts with unsaved changes.
            $editor['draft'] = true;
            $this->restore($editor, $draft['values'], $canInherit);
        }

        return $editor;
    }

    public function remember(int $id, int $store, string $flow, array $input): void
    {
        $values = [];
        foreach (array_merge(self::TEXT, self::VALUES) as $key) {
            if (is_string($input[$key] ?? null)) {
                $values[$key] = $input[$key];
            }
        }
        if ($id && $store && in_array($input['use_default_value'] ?? null, ['0', '1'], true)) {
            $values['use_default_value'] = $input['use_default_value'];
        }
        $this->slot($id, $store, $flow)->save($values);
    }

    public function clear(int $id, int $store, string $flow): void
    {
        $this->slot($id, $store, $flow)->clear();
    }

    public function editUrl(int $id, int $store, string $flow): string
    {
        return $this->urls->getUrl(self::EDIT, $this->params($id, $store, $flow));
    }

    private function restore(array &$editor, array $values, bool $canInherit): void
    {
        $inherit = $canInherit ? ($values['use_default_value'] ?? null) : null;
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $name = $field['name'] ?? '';
                if (isset(self::VALUES[$name]) && $field['type'] === 'textarea' && $inherit !== null) {
                    $field['disabled'] = $inherit === '1';
                }
                if ($field['disabled'] ?? true) {
                    continue;
                }
                if ($name === self::INHERIT && $field['type'] === 'select' && $inherit !== null) {
                    $field['value'] = $inherit;
                }
                $key = self::TEXT[$name] ?? self::VALUES[$name] ?? '';
                if (isset($values[$key]) && in_array($field['type'], ['text', 'textarea'], true)) {
                    $field['value'] = $values[$key];
                }
            }
            unset($field);
        }
        unset($group);
    }

    private function params(int $id, int $store, string $flow): array
    {
        return ['_query' => [self::FLOW => $flow]] + ($id ? ['variable_id' => $id] : []) + ($store ? ['store' => $store] : []);
    }

    private function slot(int $id, int $store, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id, $store, $flow);
    }
}
