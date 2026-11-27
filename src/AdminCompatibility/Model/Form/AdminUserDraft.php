<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class AdminUserDraft
{
    public const PROOF = 'hyva_admin_user_draft';
    public const DISCARD = 'hyva_admin_user_discard';
    public const FLOW = 'hyva_admin_user_flow';

    private const DETAILS = ['username', 'firstname', 'lastname', 'email', 'interface_locale', 'is_active', 'expires_at'];

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly PermissionScope $permissionScope
    ) {
    }

    public function flow(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{32}\z/', $value) ? $value : null;
    }

    public function proof(int|string $owner): string
    {
        return $this->sign($owner, self::PROOF);
    }

    public function matches(int|string $owner, mixed $value): bool
    {
        return $owner !== 0 && is_string($value) && hash_equals($this->proof($owner), $value);
    }

    public function remember(int|string $owner, array $post): void
    {
        $details = array_filter(array_intersect_key($post, array_flip(self::DETAILS)), 'is_string');
        $expiries = is_array($post['role_expiry'] ?? null) ? $post['role_expiry'] : [];
        $roles = $this->ids($post['roles'] ?? []);

        $this->data->set($this->key($owner), [
            'revision' => bin2hex(random_bytes(16)),
            'details' => $details,
            'roles' => $roles,
            'rolesSubmitted' => ($post['hyva_roles_submitted'] ?? null) === '1',
            'expiries' => array_filter(array_intersect_key($expiries, array_flip($roles)), 'is_string'),
            'scope' => $this->permissionScope->submitted($post),
            'providers' => is_array($post['tfa_providers'] ?? null) ? array_filter($post['tfa_providers'], 'is_string') : null,
        ]);
    }

    public function clear(int|string $owner): void
    {
        $this->data->clear($this->key($owner));
    }

    public function discardProof(int|string $owner): ?string
    {
        $draft = $this->data->get($this->key($owner));

        return isset($draft['revision']) ? $this->sign($owner, self::DISCARD . ':' . $draft['revision']) : null;
    }

    public function discard(int|string $owner, mixed $candidate): void
    {
        if (is_string($candidate) && ($proof = $this->discardProof($owner)) && hash_equals($proof, $candidate)) {
            $this->clear($owner);
        }
    }

    public function restore(int|string $owner, array $editor, string $locale): array
    {
        $draft = $this->data->get($this->key($owner));
        if (!is_array($draft)) {
            return $editor;
        }

        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $name = $field['name'] ?? '';
                $value = $draft['details'][$name] ?? null;
                if ($value === null || $field['disabled']) {
                    continue;
                }
                if ($name === 'expires_at' && $field['type'] === 'datetime-local') {
                    $editor['dateFallback'] = $value;
                    $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM, 'UTC');
                    $time = $value === '' ? false : $formatter->parse($value);
                    if ($value !== '' && $time === false) {
                        $field['type'] = 'text';
                        $field['value'] = $value;
                    } else {
                        $field['value'] = $time === false ? '' : gmdate('Y-m-d\TH:i:s', (int) $time);
                    }
                } elseif (in_array($field['type'], ['text', 'email'], true)
                    || ($field['type'] === 'select' && $this->hasOption($field['options'], $value))
                ) {
                    $field['value'] = $value;
                }
            }
            unset($field);
        }
        unset($group);

        $roles = &$editor['roles'];
        if (($roles['multiple'] && $draft['rolesSubmitted']) || (!$roles['multiple'] && count($draft['roles']) === 1)) {
            foreach ($roles['rows'] as $roleId => &$role) {
                $role['checked'] = in_array($roleId, $draft['roles'], true);
                $expiry = $draft['expiries'][$roleId] ?? null;
                if (!$role['checked']) {
                    $role['expiry'] = '';
                } elseif ($expiry !== null) {
                    $role['expiry'] = $expiry;
                }
            }
            unset($role);
        }

        $editor['scope'] = PermissionScope::restore($editor['scope'], $draft['scope'] ?? $draft);

        $mfa = &$editor['mfa'];
        if ($mfa && !$mfa['forced'] && $draft['providers'] !== null) {
            foreach ($mfa['providers'] as $code => &$provider) {
                $provider['checked'] = in_array($code, $draft['providers'], true);
            }
            unset($provider);
        }

        return $editor;
    }

    private function ids(mixed $values): array
    {
        return is_array($values) ? array_values(array_unique(array_map('intval', array_filter(
            $values,
            static fn (mixed $value): bool => (is_string($value) || is_int($value))
                && ctype_digit((string) $value) && (int) $value > 0
        )))) : [];
    }

    private function hasOption(array $options, string $value): bool
    {
        foreach ($options as $option) {
            if (empty($option['disabled']) && (is_array($option['value'])
                ? $this->hasOption($option['value'], $value)
                : (string) $option['value'] === $value)
            ) {
                return true;
            }
        }

        return false;
    }

    private function key(int|string $owner): string
    {
        $record = is_int($owner) ? $owner : 'new_' . $owner;

        return self::PROOF . '_' . (int) $this->session->getUser()?->getId() . '_' . $record;
    }

    private function sign(int|string $owner, string $intent): string
    {
        return $this->encryptor->hash($this->key($owner) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
