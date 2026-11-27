<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class SitemapDraft
{
    private const ROUTE = 'adminhtml/sitemap/';
    private const FLOW = 'hyva_admin_sitemap_flow';
    private const PROOF = 'hyva_admin_sitemap_draft';
    private const DISCARD = 'hyva_admin_sitemap_discard';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id, string $intent): ?string
    {
        $flow = $this->flow($request);
        $proof = $request->getQueryValue(self::PROOF);

        return $flow !== null && is_string($proof) && hash_equals($this->sign($id, $flow, $intent), $proof)
            ? $flow : null;
    }

    public function remember(int $id, string $flow, array $post): void
    {
        $this->data->set($this->key($id, $flow), [
            'revision' => bin2hex(random_bytes(16)),
            'values' => array_intersect_key($post, array_flip(['sitemap_filename', 'sitemap_path', 'store_id'])),
        ]);
    }

    public function clear(int $id, string $flow): void
    {
        $this->data->clear($this->key($id, $flow));
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl(self::ROUTE . 'edit', $this->editParameters($id, $flow));
    }

    public function prepare(Http $request, int $id, array $editor): array
    {
        $flow = $this->signedFlow($request, $id, 'edit') ?? bin2hex(random_bytes(16));
        $parameters = $this->editParameters($id, $flow);
        $draft = $this->data->get($this->key($id, $flow));
        if (is_array($draft)) {
            $discard = $request->getQueryValue(self::DISCARD);
            $proof = $this->sign($id, $flow, self::DISCARD . ':' . $draft['revision']);
            if (is_string($discard) && hash_equals($proof, $discard)) {
                $this->clear($id, $flow);
                $draft = null;
            } else {
                $parameters['_query'][self::DISCARD] = $proof;
            }
        }

        $editor['action'] = $this->urls->getUrl(self::ROUTE . 'save', $this->signedParameters($id, $flow, 'save'));
        $editor['generate'] = $this->urls->getUrl(
            self::ROUTE . 'save',
            ['generate' => '1'] + $this->signedParameters($id, $flow, 'generate')
        );
        $editor['reset'] = $this->urls->getUrl(self::ROUTE . 'edit', $parameters);
        if (!$draft) {
            return $editor;
        }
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
        return ['_query' => [self::FLOW => $flow, self::PROOF => $this->sign($id, $flow, $intent)]];
    }

    private function editParameters(int $id, string $flow): array
    {
        return $this->signedParameters($id, $flow, 'edit') + ($id ? ['sitemap_id' => $id] : []);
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
