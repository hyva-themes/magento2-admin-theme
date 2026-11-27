<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class VirtualThemeDraft
{
    private const FLOW = 'hyva_admin_virtual_theme_flow';
    private const PROOF = 'hyva_admin_virtual_theme_draft';
    private const DISCARD = 'hyva_admin_virtual_theme_discard';
    private const EDIT = 'adminhtml/system_design_theme/edit';
    private const SAVE = 'adminhtml/system_design_theme/save';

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

    public function apply(Http $request, int $id, array $editor): array
    {
        $flow = $this->flow($request) ?? bin2hex(random_bytes(16));
        $draft = $this->data->get($this->key($id, $flow));
        $reset = $this->parameters($id, $flow);
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($id, $flow, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->clear($id, $flow);
                $draft = null;
            } else {
                $reset['_query'][self::DISCARD] = $proof;
            }
        }
        $save = ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($id, $flow, self::PROOF)]];
        $editor['action'] = $this->urls->getUrl(self::SAVE, $save);
        $editor['continue'] = $this->urls->getUrl(self::SAVE, $save + ['back' => 'edit']);
        $editor['reset'] = $this->urls->getUrl(self::EDIT, $reset);

        return $draft ? $this->restore($editor, $draft) : $editor;
    }

    public function remember(int $id, string $flow, array $post, bool $reselectPreview): void
    {
        $theme = $post['theme'];
        $this->data->set($this->key($id, $flow), [
            'revision' => bin2hex(random_bytes(16)),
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
        $this->data->clear($this->key($id, $flow));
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

    private function flow(Http $request): ?string
    {
        $flow = $request->getQueryValue(self::FLOW);

        return is_string($flow) && preg_match('/\A[0-9a-f]{32}\z/', $flow) ? $flow : null;
    }

    private function parameters(int $id, string $flow): array
    {
        return ['id' => $id, '_query' => [self::FLOW => $flow]];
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
