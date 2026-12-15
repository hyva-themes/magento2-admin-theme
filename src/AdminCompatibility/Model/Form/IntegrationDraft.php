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
use Magento\Integration\Block\Adminhtml\Integration\Edit\Tab\Info;

class IntegrationDraft
{
    private const FLOW = 'hyva_admin_integration_flow';
    private const PROOF = 'hyva_admin_integration_draft';
    private const DISCARD = 'hyva_admin_integration_discard';
    private const FIELDS = [Info::DATA_NAME, Info::DATA_EMAIL, Info::DATA_ENDPOINT, Info::DATA_IDENTITY_LINK_URL];

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls,
        private readonly PermissionScope $permissionScope,
        private readonly array $accessModeFields = []
    ) {
    }

    public function id(mixed $value): ?int
    {
        return (is_string($value) || is_int($value)) && preg_match('/\A[1-9]\d{0,9}\z/', (string) $value)
            ? (int) $value : null;
    }

    public function flow(Http $request): ?string
    {
        return $this->drafts->flow($request, self::FLOW);
    }

    public function matches(Http $request, int|string $owner): bool
    {
        return $this->slot($owner)->verifies(self::PROOF, $request->getQueryValue(self::PROOF));
    }

    public function apply(Http $request, int $id, array $editor): array
    {
        if ($editor['readOnly']) {
            return $editor;
        }

        $owner = $id ?: ($this->flow($request) ?? $this->drafts->newFlow());
        $slot = $this->slot($owner);
        $query = is_int($owner) ? [] : [self::FLOW => $owner];
        $editor['action'] = $this->urls->getUrl('adminhtml/integration/save', ['_query' => $query + [
            self::PROOF => $slot->sign(self::PROOF),
        ]]);

        $draft = $slot->discardIfRequested($request, self::DISCARD) ? [] : $slot->values();
        if ($draft) {
            $query[self::DISCARD] = $slot->discardProof(self::DISCARD);
            // Values of a refused save: the form starts with unsaved changes.
            $editor['draft'] = true;
        }
        $editor['reset'] = $this->editUrl($owner, $query);

        return $draft ? $this->restore($editor, $draft) : $editor;
    }

    public function remember(int|string $owner, array $post): void
    {
        $fields = array_filter(array_intersect_key($post, array_fill_keys(self::FIELDS, true)), 'is_string');
        foreach ([Info::DATA_ENDPOINT, Info::DATA_IDENTITY_LINK_URL] as $name) {
            if (isset($fields[$name]) && $this->containsUrlCredentials($fields[$name])) {
                unset($fields[$name]);
            }
        }

        $resources = $post['resource'] ?? null;
        $roles = $post[$this->accessModeFields['roles'] ?? ''] ?? null;
        $mode = $post[$this->accessModeFields['mode'] ?? ''] ?? null;
        $this->slot($owner)->save([
            'fields' => $fields,
            'all' => ($post['all_resources'] ?? null) === '1',
            'resources' => is_array($resources) ? array_fill_keys(array_filter($resources, 'is_string'), true) : [],
            'mode' => is_string($mode) ? $mode : null,
            'roles' => is_array($roles) ? array_values(array_filter(array_map($this->id(...), $roles))) : [],
            'scope' => $this->permissionScope->submitted($post),
        ]);
    }

    public function clear(int|string $owner): void
    {
        $this->slot($owner)->clear();
    }

    public function bindCreated(string $flow, array $identity, bool $needsPermissionSave = false): void
    {
        $this->slot($flow . '_created')->write($identity);
        if ($needsPermissionSave) {
            $this->slot($identity['id'] . '_pending')->write($identity['consumer']);
        }
    }

    public function created(string $flow): ?array
    {
        $identity = $this->slot($flow . '_created')->read();

        return is_array($identity) ? $identity : null;
    }

    public function needsPermissionSave(int $id, int $consumer): bool
    {
        return $consumer > 0 && $this->slot($id . '_pending')->read() === $consumer;
    }

    public function complete(int|string $owner): void
    {
        $this->clear($owner);
        if (is_int($owner)) {
            $this->slot($owner . '_pending')->clear();
        }
    }

    public function editUrl(int|string $owner, array $query = []): string
    {
        if (is_int($owner)) {
            return $this->urls->getUrl('adminhtml/integration/edit', ['id' => $owner, '_query' => $query]);
        }

        return $this->urls->getUrl('adminhtml/integration/new', ['_query' => [self::FLOW => $owner] + $query]);
    }

    private function restore(array $editor, array $draft): array
    {
        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                $value = $draft['fields'][$field['name']] ?? null;
                if ($value !== null && !$field['disabled'] && in_array($field['type'], ['text', 'email'], true)) {
                    $field['value'] = $value;
                }
            }
            unset($field);
        }
        unset($group);

        $mode = $editor['modeName'] && in_array($draft['mode'], array_column($editor['options'], 'value'), true)
            ? $draft['mode'] : ($draft['all'] ? 'all' : 'custom');
        $editor['mode'] = $mode;
        $editor['all'] = $mode === 'all';
        $editor['resources'] = $this->selectResources($editor['resources'], $draft['resources']);
        $editor['selectedRoles'] = array_values(array_intersect($draft['roles'], array_column($editor['roles'], 'value')));
        $editor['scope'] = PermissionScope::restore($editor['scope'], $draft['scope']);

        return $editor;
    }

    private function selectResources(array $nodes, array $selected): array
    {
        foreach ($nodes as &$node) {
            $node['children'] = $this->selectResources($node['children'], $selected);
            $node['selected'] = isset($selected[$node['id']]);
        }
        unset($node);

        return $nodes;
    }

    private function containsUrlCredentials(string $url): bool
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $parts = parse_url($url);

        return $parts === false || isset($parts['user']) || isset($parts['pass']) || (bool) preg_match(
            '/(?:^|[&;])[^=&;]*(?:password|passwd|token|secret|credential|api[-_]?key)[^=&;]*=/i',
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep literal plus signs in encoded data.
            rawurldecode(($parts['query'] ?? '') . '&' . ($parts['fragment'] ?? ''))
        );
    }

    private function slot(int|string $owner): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $owner);
    }
}
