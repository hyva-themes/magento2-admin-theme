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

class VirtualThemeDraft
{
    private const FLOW = 'hyva_admin_virtual_theme_flow';
    private const PROOF = 'hyva_admin_virtual_theme_draft';
    private const DISCARD = 'hyva_admin_virtual_theme_discard';
    private const EDIT = 'adminhtml/system_design_theme/edit';
    private const SAVE = 'adminhtml/system_design_theme/save';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, self::PROOF, self::PROOF, $id);
    }

    public function apply(Http $request, int $id, array $editor): array
    {
        $flow = $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $slot = $this->slot($id, $flow);
        $draft = $slot->entry();
        $reset = $this->parameters($id, $flow);
        if ($slot->discardIfRequested($request, self::DISCARD)) {
            $draft = null;
        } elseif ($draft !== null) {
            $reset['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }
        $save = ['_query' => [self::FLOW => $flow, self::PROOF => $slot->sign(self::PROOF)]];
        $editor['action'] = $this->urls->getUrl(self::SAVE, $save);
        $editor['continue'] = $this->urls->getUrl(self::SAVE, $save + ['back' => 'edit']);
        $editor['reset'] = $this->urls->getUrl(self::EDIT, $reset);

        // Values of a refused save: the form starts with unsaved changes.
        return $draft ? $this->restore($editor, $draft['values']) + ['draft' => true] : $editor;
    }

    public function remember(int $id, string $flow, array $post, bool $reselectPreview): void
    {
        $theme = $post['theme'];
        $this->slot($id, $flow)->save([
            'title' => is_string($theme['theme_title'] ?? null) ? $theme['theme_title'] : null,
            'css' => is_string($post['custom_css_content'] ?? null) ? $post['custom_css_content'] : null,
            'removePreview' => ($theme['preview']['delete'] ?? null) === '1',
            'reselectPreview' => $reselectPreview,
            'jsOrder' => $this->ids(array_keys((array) ($post['js_order'] ?? []))),
            'removeScripts' => $this->ids((array) ($post['js_removed_files'] ?? [])),
        ]);
    }

    public function clear(int $id, string $flow): void
    {
        $this->slot($id, $flow)->clear();
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl(self::EDIT, $this->parameters($id, $flow));
    }

    private function restore(array $editor, array $draft): array
    {
        $editor['general']['title']['value'] = $draft['title'] ?? $editor['general']['title']['value'];
        $editor['general']['preview']['remove'] = $draft['removePreview'];
        $editor['general']['preview']['reselect'] = $draft['reselectPreview'];
        $editor['css']['content'] = $draft['css'] ?? $editor['css']['content'];

        $files = array_column($editor['scripts']['files'], null, 'id');
        $editor['scripts']['files'] = [];
        foreach (array_unique(array_merge($draft['jsOrder'], array_keys($files))) as $id) {
            if (isset($files[$id])) {
                $editor['scripts']['files'][] = $files[$id] + ['remove' => in_array($id, $draft['removeScripts'], true)];
            }
        }

        return $editor;
    }

    private function ids(array $input): array
    {
        $ids = [];
        foreach ($input as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function parameters(int $id, string $flow): array
    {
        return ['id' => $id, '_query' => [self::FLOW => $flow]];
    }

    private function slot(int $id, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id, $flow);
    }
}
