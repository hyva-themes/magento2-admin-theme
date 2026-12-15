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
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

class SitemapDraft
{
    private const ROUTE = 'adminhtml/sitemap/';
    private const FLOW = 'hyva_admin_sitemap_flow';
    private const PROOF = 'hyva_admin_sitemap_draft';
    private const DISCARD = 'hyva_admin_sitemap_discard';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id, string $intent): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, $intent, self::PROOF, $id);
    }

    public function remember(int $id, string $flow, array $post): void
    {
        $this->slot($id, $flow)->save(array_intersect_key($post, array_flip(['sitemap_filename', 'sitemap_path', 'store_id'])));
    }

    public function clear(int $id, string $flow): void
    {
        $this->slot($id, $flow)->clear();
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl(self::ROUTE . 'edit', $this->editParameters($id, $flow));
    }

    public function prepare(Http $request, int $id, array $editor): array
    {
        $flow = $this->signedFlow($request, $id, 'edit') ?? $this->drafts->newFlow();
        $parameters = $this->editParameters($id, $flow);
        $slot = $this->slot($id, $flow);
        $draft = $slot->entry();
        if ($slot->discardIfRequested($request, self::DISCARD)) {
            $draft = null;
        } elseif ($draft !== null) {
            $parameters['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }

        $editor['action'] = $this->urls->getUrl(self::ROUTE . 'save', $this->signedParameters($id, $flow, 'save'));
        $editor['generate'] = $this->urls->getUrl(
            self::ROUTE . 'save',
            ['generate' => '1'] + $this->signedParameters($id, $flow, 'generate')
        );
        $editor['reset'] = $this->urls->getUrl(self::ROUTE . 'edit', $parameters);
        // Only refused values the form shows make it start with unsaved changes.
        if (!$draft || empty($draft['values'])) {
            return $editor;
        }
        // Values of a refused save: the form starts with unsaved changes.
        $editor['draft'] = true;
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $value = $draft['values'][$field['name']] ?? null;
                if ($value === null || $field['disabled']) {
                    continue;
                }
                if ($field['type'] === 'text') {
                    $field['value'] = $value;
                } elseif ($field['name'] === 'store_id' && $field['type'] === 'select') {
                    if ($this->hasStore($field['options'], $value)) {
                        $field['value'] = $value;
                    } else {
                        $field['notice'] = trim($field['notice'] . ' ' . __('The submitted store view is no longer available.'));
                    }
                }
            }
            unset($field);
        }
        unset($group);

        return $editor;
    }

    private function hasStore(array $options, string $value): bool
    {
        foreach (PickerConfig::optionGroups($options) as $group) {
            foreach ($group as $option) {
                if (!$option['disabled'] && (string) $option['value'] === $value) {
                    return true;
                }
            }
        }

        return false;
    }

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[a-f0-9]{32}\z/', $flow) ? $flow : null;
    }

    private function signedParameters(int $id, string $flow, string $intent): array
    {
        return ['_query' => [self::FLOW => $flow, self::PROOF => $this->slot($id, $flow)->sign($intent)]];
    }

    private function editParameters(int $id, string $flow): array
    {
        return $this->signedParameters($id, $flow, 'edit') + ($id ? ['sitemap_id' => $id] : []);
    }

    private function slot(int $id, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id, $flow);
    }
}
