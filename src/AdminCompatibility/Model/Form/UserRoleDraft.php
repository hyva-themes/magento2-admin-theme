<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\User\Controller\Adminhtml\User\Role\SaveRole;

class UserRoleDraft
{
    public const PROOF = 'hyva_admin_role_draft';
    public const FLOW = 'hyva_admin_role_flow';
    public const DISCARD = 'hyva_admin_role_discard';

    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly AuthSession $auth,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly Validator $validator,
        private readonly EncryptorInterface $encryptor,
        private readonly AuthorizationInterface $authorization,
        private readonly ManagerInterface $messages,
        private readonly PermissionScope $permissionScope,
        private readonly RoleGwsScope $gwsScope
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

    public function discardProof(int|string $owner, mixed $candidate): ?string
    {
        $draft = $this->data->get($this->key($owner));
        if (!isset($draft['revision'])) {
            return null;
        }
        $proof = $this->sign($owner, self::DISCARD . ':' . $draft['revision']);
        if (is_string($candidate) && hash_equals($proof, $candidate)) {
            $this->data->clear($this->key($owner));
            return null;
        }

        return $proof;
    }

    public function aroundExecute(SaveRole $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        $post = $request instanceof Http && $request->isPost() ? $request->getPostValue() : null;
        $id = is_array($post) ? ($post['role_id'] ?? null) : null;
        $owner = $id === '' ? $this->flow($request->getQueryValue(self::FLOW))
            : (is_string($id) && ctype_digit($id) && (int) $id > 0 ? (int) $id : null);
        if ($owner === null || $id !== $request->getParam('role_id')
            || !is_string($post['form_key'] ?? null) || $post['form_key'] !== $request->getParam('form_key')
            || !$this->authorization->isAllowed(SaveRole::ADMIN_RESOURCE) || !$this->validator->validate($request)
        ) {
            return $proceed();
        }
        $proof = $request->getQueryValue(self::PROOF);
        $native = is_string($proof) && hash_equals($this->proof($owner), $proof);
        if (!$native && !is_int($owner)) {
            return $proceed();
        }

        $successes = $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_SUCCESS);
        $result = $proceed();
        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        $target = is_int($owner) ? '/rid/' . $owner : '';
        $name = $post['rolename'] ?? null;
        if ($native && preg_match('~/user_role/editrole' . $target . '/(?:key/[^/]+/)?$~i', $path)
            && is_string($name)
            && $this->session->getData(SaveRole::ROLE_EDIT_FORM_DATA_SESSION_KEY) === ['rolename' => $name]
        ) {
            $this->remember($owner, $name, $post);
            foreach ([
                SaveRole::ROLE_EDIT_FORM_DATA_SESSION_KEY, SaveRole::IN_ROLE_USER_FORM_DATA_SESSION_KEY,
                SaveRole::IN_ROLE_OLD_USER_FORM_DATA_SESSION_KEY, SaveRole::RESOURCE_ALL_FORM_DATA_SESSION_KEY,
                SaveRole::RESOURCE_FORM_DATA_SESSION_KEY,
            ] as $key) {
                $this->session->unsetData($key);
            }
            if (is_string($owner)) {
                $result->setPath('adminhtml/user_role/editrole', ['_query' => [self::FLOW => $owner]]);
            }
        } elseif (preg_match('~/user_role/index(?:/|$)~i', $path)
            && $this->messages->getMessages()->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes
        ) {
            $this->data->clear($this->key($owner));
        }

        return $result;
    }

    public function restore(int|string $owner, array $editor): array
    {
        $draft = $this->data->get($this->key($owner));
        if (!is_array($draft)) {
            return $editor;
        }

        $selected = [];
        if ($editor['members'] !== null) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Match Magento’s parsing of nested form fields.
            parse_str($editor['members']['old'], $assigned);
            foreach ($editor['members']['available'] as $id) {
                if (isset($draft['added'][$id]) || (isset($assigned[$id]) && !isset($draft['removed'][$id]))) {
                    $selected[$id] = 'true';
                }
            }
            foreach ($editor['members']['rows'] as &$member) {
                $member['selected'] = isset($selected[$member['id']]);
            }
            unset($member);
        }
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if ($field['name'] === 'rolename' && $field['type'] === 'text' && !$field['disabled']) {
                    $field['value'] = $draft['name'];
                } elseif ($field['name'] === 'in_role_user' && $field['type'] === 'hidden') {
                    $field['value'] = http_build_query($selected, '', '&');
                }
            }
            unset($field);
        }
        unset($group);
        $editor['resources'] = $this->resourceSelection($editor['resources'], $draft['resources']);
        $editor['all'] = $draft['all'];
        if ($editor['restrictive']) {
            $editor['restrictive']['checked'] = $draft['restrictive'];
        }
        $editor['scope'] = PermissionScope::restore($editor['scope'], $draft['scope']);
        $editor['gws'] = RoleGwsScope::restore($editor['gws'] ?? null, $draft['gws'] ?? null);

        return $editor;
    }

    private function remember(int|string $owner, string $name, array $post): void
    {
        $old = $this->members($post['in_role_user_old'] ?? null);
        $selected = $this->members($post['in_role_user'] ?? null);
        $resources = $post['resource'] ?? [];
        $this->data->set($this->key($owner), [
            'revision' => bin2hex(random_bytes(16)),
            'name' => $name,
            'resources' => is_array($resources) ? array_fill_keys(array_filter($resources, 'is_string'), true) : [],
            'all' => ($post['all'] ?? null) === '1',
            'added' => array_diff_key($selected, $old),
            'removed' => array_diff_key($old, $selected),
            'restrictive' => ($post['is_restrictive'] ?? null) === '1',
            'scope' => $this->permissionScope->submitted($post),
            'gws' => $this->gwsScope->submitted($post),
        ]);
    }

    private function members(mixed $value): array
    {
        if (!is_string($value)) {
            return [];
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Match Magento’s parsing of nested form fields.
        parse_str($value, $members);

        return array_filter($members, static fn (mixed $value, mixed $id): bool =>
            is_int($id) && $id > 0 && $value === 'true', ARRAY_FILTER_USE_BOTH);
    }

    private function resourceSelection(array $nodes, array $selected): array
    {
        foreach ($nodes as &$node) {
            $children = $this->resourceSelection($node['children'], $selected);
            $node['selected'] = isset($selected[$node['id']]) && !in_array(false, array_column($children, 'selected'), true);
            $node['children'] = $children;
        }
        unset($node);

        return $nodes;
    }

    private function key(int|string $owner): string
    {
        $role = is_int($owner) ? $owner : 'new_' . $owner;

        return self::PROOF . '_' . (int) $this->auth->getUser()?->getId() . '_' . $role;
    }

    private function sign(int|string $owner, string $intent): string
    {
        return $this->encryptor->hash($this->key($owner) . ':' . $intent . ':' . $this->formKey->getFormKey());
    }
}
