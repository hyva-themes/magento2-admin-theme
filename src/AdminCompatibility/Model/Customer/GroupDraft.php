<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

class GroupDraft
{
    private const FLOW = 'hyva_admin_group_flow';
    private const PROOF = 'hyva_admin_group_draft';
    private const DISCARD = 'hyva_admin_group_discard';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function owner(Http $request, ?int $id): int|string|null
    {
        return $id ?? $this->drafts->flow($request, self::FLOW);
    }

    public function matches(Http $request, int|string $owner): bool
    {
        return $this->slot($owner)->verifies(self::PROOF, $request->getQueryValue(self::PROOF));
    }

    public function has(int|string $owner): bool
    {
        return $this->slot($owner)->entry() !== null;
    }

    public function remember(int|string $owner, array $fields): void
    {
        $this->slot($owner)->save($fields);
    }

    public function clear(int|string $owner): void
    {
        $this->slot($owner)->clear();
    }

    public function editUrl(int|string $owner): string
    {
        return $this->urls->getUrl($this->route($owner), $this->parameters($owner));
    }

    public function apply(Http $request, ?int $id, array $form): array
    {
        $owner = $this->owner($request, $id) ?? $this->drafts->newFlow();
        $slot = $this->slot($owner);
        $params = $this->parameters($owner);
        $draft = $slot->discardIfRequested($request, self::DISCARD) ? [] : $slot->values();
        if ($draft) {
            $params['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }
        $saveQuery = $this->parameters($owner)['_query'] ?? [];
        $saveQuery[self::PROOF] = $slot->sign(self::PROOF);
        $form['action'] = $this->urls->getUrl('customer/group/save', ['_query' => $saveQuery]);
        $form['reset'] = $this->urls->getUrl($this->route($owner), $params);

        if (!$draft) {
            return $form;
        }
        // Values of a refused save: the form starts with unsaved changes.
        $form['draft'] = true;
        foreach ($form['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $this->restore($field, $draft);
            }
            unset($field);
        }
        unset($group);

        return $form;
    }

    private function restore(array &$field, array $draft): void
    {
        $name = $field['name'];
        if ($field['disabled'] || !isset($draft[$name])) {
            return;
        }
        $value = $draft[$name];
        if ($name === 'code' && $field['type'] === 'text') {
            $field['value'] = $value;
        } elseif ($name === 'tax_class' && $field['type'] === 'select') {
            if ($this->hasOption($field['options'], $value)) {
                $field['value'] = $value;
            } else {
                $field['notice'] = trim($field['notice'] . ' ' . __('The submitted tax class is no longer available.'));
            }
        } elseif ($name === 'customer_group_excluded_websites' && $field['type'] === 'multiselect') {
            $available = array_values(array_filter($value, fn (string $id): bool => $this->hasOption($field['options'], $id)));
            $field['value'] = $available;
            if (count($available) !== count($value)) {
                $field['notice'] = trim($field['notice'] . ' ' . __('Some submitted websites are no longer available.'));
            }
        }
    }

    private function hasOption(array $options, string $value): bool
    {
        foreach ($options as $option) {
            if (empty($option['disabled']) && (is_array($option['value'])
                ? $this->hasOption($option['value'], $value) : (string) $option['value'] === $value)
            ) {
                return true;
            }
        }

        return false;
    }

    private function route(int|string $owner): string
    {
        return is_int($owner) ? 'customer/group/edit' : 'customer/group/new';
    }

    private function parameters(int|string $owner): array
    {
        return is_int($owner) ? ['id' => $owner] : ['_query' => [self::FLOW => $owner]];
    }

    private function slot(int|string $owner): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, is_int($owner) ? 'edit' : 'new', $owner);
    }
}
