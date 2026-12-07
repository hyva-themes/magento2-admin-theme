<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block;

use Hyva\AdminShell\Block\Appearance\SortedChildren;
use Hyva\AdminShell\Block\Shortcuts\Group;
use Hyva\AdminShell\Block\Shortcuts\Shortcut;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * The Keyboard shortcuts dialog and the registry behind it. Its groups and shortcuts are Group and Shortcut children
 * declared in layout XML (hyva_admin_shortcuts.xml declares the built-in ones), so a module adds its own without
 * replacing the template. The accepted set is printed as JSON for shortcuts.js, which dispatches and lists them.
 */
class Shortcuts extends Template
{
    use SortedChildren;

    public const ELEMENT_ID = 'hyva-admin-shortcuts-registry';

    /** @var array<string, array{0: Group, 1: Shortcut}>|null */
    private ?array $accepted = null;

    public function __construct(
        Context $context,
        private readonly Session $authSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getUserName(): string
    {
        $user = $this->authSession->getUser();

        return $user ? trim((string) $user->getFirstName()) : '';
    }

    /**
     * @return Group[]
     */
    public function getGroups(): array
    {
        /** @var Group[] $groups */
        $groups = $this->getSortedChildren(Group::class);

        return array_values(array_filter($groups, static fn (Group $group): bool => $group->getLabel() !== ''));
    }

    /**
     * Groups with at least one usable shortcut, and those shortcuts, in sort order.
     *
     * @return array{groups: list<array{id: string, label: string}>, shortcuts: list<array<string, mixed>>}
     */
    public function getDefinitions(): array
    {
        $groups = $shortcuts = [];
        $accepted = $this->acceptedShortcuts();
        foreach ($this->getGroups() as $group) {
            $members = array_filter($accepted, static fn (array $entry): bool => $entry[0] === $group);
            if (!$members) {
                continue;
            }
            $groups[] = ['id' => $group->getGroupId(), 'label' => $group->getLabel()];
            foreach ($members as [, $shortcut]) {
                $shortcuts[] = $shortcut->getDefinition($group->getGroupId());
            }
        }

        return ['groups' => $groups, 'shortcuts' => $shortcuts];
    }

    public function getDefinitionsJson(): string
    {
        return json_encode(
            $this->getDefinitions(),
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /**
     * The usable Shortcut blocks of the labelled groups, by name in layout and in display order: the first
     * declaration of each id. The rest are logged once.
     *
     * @return array<string, array{0: Group, 1: Shortcut}>
     */
    private function acceptedShortcuts(): array
    {
        if ($this->accepted !== null) {
            return $this->accepted;
        }
        $accepted = $seen = [];
        foreach ($this->getGroups() as $group) {
            foreach ($group->getShortcuts() as $shortcut) {
                $name = (string) $shortcut->getNameInLayout();
                $problem = $shortcut->getProblem();
                $id = $shortcut->getShortcutId();
                if ($problem === '' && isset($seen[$id])) {
                    $problem = sprintf('"%s" is already declared by %s', $id, $seen[$id]);
                }
                if ($problem !== '') {
                    $this->_logger->warning(sprintf('Keyboard shortcut %s left out: %s', $name, $problem));
                    continue;
                }
                $seen[$id] = $name;
                $accepted[$name] = [$group, $shortcut];
            }
        }

        return $this->accepted = $accepted;
    }
}
