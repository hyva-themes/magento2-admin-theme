<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\Template;

/**
 * Reads the Role Scopes block that Adobe Commerce (Magento_AdminGws) adds to the role resources tab.
 *
 * The native form posts the same gws_is_all, gws_websites[] and gws_store_groups[] fields as the original
 * block, so Magento's observers keep validating and saving the scopes.
 */
class RoleGwsScope
{
    /**
     * @param array<string, string> $blocks Block class => template of the scope blocks this reader understands
     */
    public function __construct(private readonly array $blocks = [])
    {
    }

    public function supports(mixed $block): bool
    {
        if (!$block instanceof Template) {
            return false;
        }
        $class = str_ends_with($block::class, '\\Interceptor') ? get_parent_class($block) : $block::class;

        return isset($this->blocks[$class]) && $block->getTemplate() === $this->blocks[$class];
    }

    public function prepare(mixed $block): ?array
    {
        if (!$this->supports($block) || $block->getLayout()->getChildNames($block->getNameInLayout())) {
            return null;
        }
        $disallowed = json_decode((string) $block->getDisallowedStoreGroupsJson(), true);
        if (!is_array($disallowed)) {
            return null;
        }
        $disallowed = array_map('intval', array_keys($disallowed));
        $selectedWebsites = $this->ids($block->getGwsWebsites());
        $selectedGroups = $this->ids($block->getGwsStoreGroups());
        $websites = [];
        foreach ($block->getWebsites() as $websiteId => $website) {
            $groups = [];
            foreach ($website->getGroups() as $group) {
                $groupId = (int) $group->getId();
                $groups[] = [
                    'id' => $groupId,
                    'name' => (string) $group->getName(),
                    'checked' => in_array($groupId, $selectedGroups, true),
                    'disallowed' => in_array($groupId, $disallowed, true),
                ];
            }
            $websites[] = [
                'id' => (int) $websiteId,
                'name' => (string) $website->getName(),
                'checked' => in_array((int) $websiteId, $selectedWebsites, true),
                'groups' => $groups,
            ];
        }
        $canAssignAll = (bool) $block->canAssignGwsAll();

        return [
            'canAssignAll' => $canAssignAll,
            'all' => $canAssignAll && (bool) $block->getGwsIsAll(),
            'websites' => $websites,
        ];
    }

    /**
     * The scope fields of a rejected save, so the form can show them again.
     */
    public function submitted(array $post): ?array
    {
        if (!array_key_exists('gws_is_all', $post)) {
            return null;
        }

        return [
            'all' => (string) $post['gws_is_all'] === '1',
            'websites' => $this->ids($post['gws_websites'] ?? []),
            'groups' => $this->ids($post['gws_store_groups'] ?? []),
        ];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared permission draft projection.
    public static function restore(?array $scope, ?array $draft): ?array
    {
        if (!$scope || !$draft) {
            return $scope;
        }
        $scope['all'] = $scope['canAssignAll'] && $draft['all'];
        foreach ($scope['websites'] as &$website) {
            $website['checked'] = in_array($website['id'], $draft['websites'], true);
            foreach ($website['groups'] as &$group) {
                $group['checked'] = !$group['disallowed'] && in_array($group['id'], $draft['groups'], true);
            }
            unset($group);
        }
        unset($website);

        return $scope;
    }

    private function ids(mixed $values): array
    {
        if (is_string($values)) {
            $values = $values === '' ? [] : explode(',', $values);
        }

        return is_array($values) ? array_values(array_map('intval', array_filter(
            $values,
            static fn (mixed $value): bool => (is_int($value) || is_string($value)) && ctype_digit((string) $value)
        ))) : [];
    }
}
