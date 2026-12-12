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
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form;
use Magento\Framework\Serialize\Serializer\Serialize;

class AccountDraft
{
    public const PROOF = 'hyva_admin_account_draft';
    public const FIELDS = ['username', 'firstname', 'lastname', 'email', 'interface_locale'];
    private const RESET = 'hyva_admin_account_reset';

    public function __construct(
        private readonly Serialize $serializer,
        private readonly Session $session,
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function accountId(): int
    {
        return (int) $this->session->getUser()?->getId();
    }

    public function proof(int $id): string
    {
        return $this->slot($id)->sign(self::PROOF);
    }

    public function matches(Http $request, int $id): bool
    {
        $proof = $request->getPostValue(self::PROOF);
        if (!$id || $request->getPostValue('user_id') !== (string) $id || !$this->slot($id)->verifies(self::PROOF, $proof)) {
            return false;
        }
        foreach (self::FIELDS as $name) {
            $value = $request->getPostValue($name);
            if (!is_string($value) || strlen($value) > 1024 || $value !== $request->getParam($name)) {
                return false;
            }
        }

        return true;
    }

    public function remember(int $id, array $submitted, array $original): void
    {
        $values = array_intersect_key($submitted, array_fill_keys(self::FIELDS, true));
        $version = $this->version($original);
        if (hash_equals($version, $this->version($values))) {
            $this->clear($id);
            return;
        }

        $this->slot($id)->save($values, ['original' => $version]);
    }

    public function restore(Http $request, int $id, Form $form): ?string
    {
        $slot = $this->slot($id);
        $draft = $slot->entry();
        if ($draft === null || !is_string($draft['original'] ?? null)) {
            return null;
        }
        $original = [];
        foreach (self::FIELDS as $name) {
            $original[$name] = $form->getElement($name)->getValue();
        }
        $reset = $slot->discardProof(self::RESET);
        $provided = $request->getQueryValue(self::RESET);
        if (!hash_equals($draft['original'], $this->version($original))
            || (is_string($provided) && hash_equals($reset, $provided))
        ) {
            $this->clear($id);
            return null;
        }
        foreach ($draft['values'] as $name => $value) {
            $field = $form->getElement($name);
            if (!$field->getDisabled() && !$field->getReadonly()
                && ($name !== 'interface_locale' || in_array($value, array_column($field->getValues(), 'value'), true))
            ) {
                $field->setValue($value);
            }
        }

        return $this->urls->getUrl('adminhtml/system_account/index', ['_query' => [self::RESET => $reset]]);
    }

    public function clear(int $id): void
    {
        $this->slot($id)->clear();
    }

    private function version(array $data): string
    {
        $values = array_map(static fn (string $name): string => (string) ($data[$name] ?? ''), self::FIELDS);

        return hash('sha256', $this->serializer->serialize($values));
    }

    private function slot(int $id): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id);
    }
}
