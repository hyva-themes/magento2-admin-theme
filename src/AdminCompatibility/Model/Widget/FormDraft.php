<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Serialize\Serializer\Serialize;

class FormDraft
{
    public const PROOF = 'hyva_admin_widget_draft';
    public const RETRY = 'hyva_admin_widget_retry';
    public const DISCARD = 'hyva_admin_widget_discard';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly FormKey $formKey,
        private readonly Serialize $serializer
    ) {
    }

    public function entry(Http $request): ?array
    {
        $id = $request->getParam('instance_id');
        if ($id !== null) {
            return $this->isId($id) ? ['instance_id' => (int) $id] : null;
        }
        $code = $request->getParam('code');
        $theme = $request->getParam('theme_id');

        return is_string($code) && preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/', $code) && $this->isId($theme)
            ? ['code' => $code, 'theme_id' => (int) $theme]
            : null;
    }

    public function proof(array $entry): string
    {
        return $this->slot($entry)->sign(self::PROOF);
    }

    public function submitted(Http $request, array $entry): ?array
    {
        $post = $request->getPostValue();
        if (!$request->isPost() || $request->isAjax() || !is_array($post)
            || !is_string($post['form_key'] ?? null) || !hash_equals($this->formKey->getFormKey(), $post['form_key'])
            || !$this->slot($entry)->verifies(self::PROOF, $post[self::PROOF] ?? null)
        ) {
            return null;
        }
        $fields = [
            'title' => $post['title'] ?? null,
            'sort_order' => $post['sort_order'] ?? '0',
            'store_ids' => $post['store_ids'] ?? ['0'],
            'widget_parameters' => $post['parameters'] ?? [],
            'placements' => $post['widget_instance'] ?? [],
        ];
        if ($fields['store_ids'] === '') {
            $fields['store_ids'] = [];
        }
        if (!is_string($fields['title']) || !is_string($fields['sort_order']) || !is_array($fields['store_ids'])
            || !array_is_list($fields['store_ids']) || array_filter($fields['store_ids'], static fn ($id): bool =>
                !is_string($id) || !preg_match('/\A[0-9]{1,10}\z/', $id))
            || !is_array($fields['widget_parameters']) || !is_array($fields['placements'])
            || strlen($this->serializer->serialize($fields)) > 262144
        ) {
            return null;
        }

        return $fields;
    }

    public function get(array $entry): ?array
    {
        return $this->slot($entry)->entry()['values'] ?? null;
    }

    public function save(array $entry, array $fields): void
    {
        $this->slot($entry)->save($fields);
    }

    public function clear(array $entry): void
    {
        $this->slot($entry)->clear();
    }

    private function slot(array $entry): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, hash('sha256', implode(':', $entry)));
    }

    private function isId(mixed $value): bool
    {
        return (is_string($value) || is_int($value)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value);
    }
}
