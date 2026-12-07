<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\PermissionScope;
use Hyva\AdminCompatibility\Model\Form\RoleGwsScope;
use Hyva\AdminCompatibility\Model\Form\RoleMemberGrid;
use Hyva\AdminCompatibility\Model\Form\UserRoleDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Authorization\Model\Acl\Role\Group;
use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\User\Block\Buttons;
use Magento\User\Block\Role\Edit;
use Magento\User\Block\Role\Tab\Edit as Resources;
use Magento\User\Block\Role\Tab\Info;
use Magento\User\Controller\Adminhtml\User\Role as RoleController;
use Magento\User\Controller\Adminhtml\User\Role\SaveRole;
use Psr\Log\LoggerInterface;

class UserRolePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'adminhtml_user_role_editrole';
    private const TABS = 'adminhtml.user.editroles';
    private const RESOURCES = 'adminhtml.user.tab.rolesedit';
    private const BUTTONS = 'adminhtml.user.role.buttons';
    private const USERS_SCRIPT = 'adminhtml.user.roles.users.grid.js';
    // Magento's role users grid registers the role id under this key and fails if it is registered twice.
    private const USERS_GRID_REGISTRY_KEY = 'RID';
    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly PermissionScope $scope,
        private readonly LoggerInterface $logger,
        private readonly UserRoleDraft $drafts,
        private readonly RoleGwsScope $gwsScope,
        private readonly array $restrictionProvider = []
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->matchesRequest($this->request) && $this->registry->registry('current_role') instanceof Role) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function afterLoadLayout(View $view, View $result): View
    {
        if ($this->prepared !== null && $this->matchesRequest($this->request)
            && $view->getLayout()->getBlock('hyva.admin.user.role.editor')
        ) {
            $toolbar = $view->getLayout()->getBlock('page.actions.toolbar');
            if ($toolbar) {
                foreach (['backButton', 'resetButton', 'deleteButton', 'saveButton'] as $name) {
                    $toolbar->unsetChild($name);
                }
            }
        }

        return $result;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->matchesRequest($request) || !$this->authorization->isAllowed(RoleController::ADMIN_RESOURCE)) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $role = $this->registry->registry('current_role');
        $id = $request->getParam('rid');
        if (!$role instanceof Role
            || ($id !== null && ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1))
            || (int) $role->getId() !== (int) $id
            || ($id !== null && ($role->getRoleType() !== Group::ROLE_TYPE
                || (int) $role->getUserType() !== UserContextInterface::USER_TYPE_ADMIN))
        ) {
            return false;
        }

        $registered = $this->registry->registry(self::USERS_GRID_REGISTRY_KEY) !== null;
        try {
            $this->prepared = $this->prepare($theme, $role);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento user role editor.', ['exception' => $error]);
        }
        if ($this->prepared === null && !$registered) {
            // The original page renders the users grid again.
            $this->registry->unregister(self::USERS_GRID_REGISTRY_KEY);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function matchesRequest(RequestInterface $request): bool
    {
        return $request instanceof Http && $request->isGet() && !$request->isAjax()
            && strtolower($request->getFullActionName()) === self::ACTION;
    }

    private function prepare(ThemeInterface $theme, Role $role): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_user_role_form']);
        $update->load(['admin-2columns-left', 'default', self::ACTION]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $tabs = $layout->getBlock(self::TABS);
        $resources = $layout->getBlock(self::RESOURCES);
        $buttons = $layout->getBlock(self::BUTTONS);
        if ($layout->getChildNames('left') !== [self::TABS]
            || $layout->getChildNames('content') !== [self::USERS_SCRIPT, self::BUTTONS]
            || $layout->getChildNames(self::BUTTONS)
            || $layout->getChildNames(self::USERS_SCRIPT)
            || $layout->getChildNames(self::TABS) !== [self::RESOURCES]
            || $this->baseClass($tabs) !== Edit::class
            || $this->baseClass($resources) !== Resources::class
            || $resources->getTemplate() !== 'Magento_User::role/edit.phtml'
            || $this->baseClass($buttons) !== Buttons::class
            || $buttons->getTemplate() !== 'Magento_User::role/info.phtml'
            || $layout->getBlock(self::USERS_SCRIPT)->getTemplate() !== 'Magento_User::role/users_grid_js.phtml'
            || $tabs->getTemplate() !== 'Magento_Backend::widget/tabs.phtml'
        ) {
            return null;
        }

        $tabs->setTemplate('')->toHtml();
        $expected = $role->getId() ? ['info', 'account', 'roles'] : ['info', 'account'];
        $scope = null;
        if (in_array('scope_restriction', $tabs->getTabsIds(), true)) {
            $scope = $this->scope->prepare($layout->getBlock('role_scope_tab'));
            if ($scope === null) {
                return null;
            }
            $expected[] = 'scope_restriction';
        }
        if (array_diff($tabs->getTabsIds(), $expected) || array_diff($expected, $tabs->getTabsIds())) {
            return null;
        }

        $roleInfo = $this->roleInfo($layout);
        if ($roleInfo === null || ($tree = $this->resourceTree($resources->getTree())) === null
            || ($extensions = $this->resourceExtensions($layout)) === null
        ) {
            return null;
        }
        $members = $role->getId() ? $this->members($layout, $role) : null;
        if ($role->getId() && $members === null) {
            return null;
        }
        foreach ($roleInfo['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if ($field['name'] === 'in_role_user') {
                    $field['value'] = $members['current'] ?? '';
                } elseif ($field['name'] === 'in_role_user_old') {
                    $field['value'] = $members['old'] ?? '';
                }
            }
            unset($field);
        }
        unset($group);

        $id = (int) $role->getId();
        $params = $id ? ['rid' => $id] : [];
        $owner = $id ?: ($this->drafts->flow($this->request->getQueryValue(UserRoleDraft::FLOW))
            ?? bin2hex(random_bytes(16)));
        $query = $id ? [] : [UserRoleDraft::FLOW => $owner];
        $reset = $params + ['_query' => $query];
        $discard = $this->drafts->discardProof($owner, $this->request->getQueryValue(UserRoleDraft::DISCARD));
        if ($discard !== null) {
            $reset['_query'][UserRoleDraft::DISCARD] = $discard;
        }
        $query[UserRoleDraft::PROOF] = $this->drafts->proof($owner);

        return $this->drafts->restore($owner, $roleInfo + [
            'action' => $buttons->getUrl('adminhtml/user_role/saverole', ['_query' => $query]),
            'reset' => $buttons->getUrl('adminhtml/user_role/editrole', $reset),
            'saveLabel' => __('Save Role'),
            'deletePost' => $id ? [
                'url' => $buttons->getUrl('adminhtml/user_role/delete', $params),
                'label' => __('Delete Role'),
                'prompt' => __('Delete this role?'),
            ] : null,
            'all' => $resources->isEverythingAllowed(),
            'resources' => $tree,
            'restrictive' => $extensions['restrictive'],
            'gws' => $extensions['gws'],
            'members' => $members,
            'scope' => $scope,
        ]);
    }

    private function roleInfo(LegacyLayout $layout): ?array
    {
        $blocks = array_filter($layout->getAllBlocks(), fn ($block): bool => $this->baseClass($block) === Info::class);
        if (count($blocks) !== 1) {
            return null;
        }
        $info = reset($blocks);
        if ($info->getTemplate() !== 'Magento_Backend::widget/form.phtml' || $layout->getChildNames($info->getNameInLayout())) {
            return null;
        }
        $info->setTemplate('')->toHtml();
        $form = $info->getForm();
        $password = $form instanceof Form ? $form->getElement(Info::IDENTITY_VERIFICATION_PASSWORD_FIELD) : null;
        if (!$password || $password->getType() !== 'password' || !$password->getRequired()
            || (string) $password->getName() !== Info::IDENTITY_VERIFICATION_PASSWORD_FIELD
            || ($data = $this->fields->translate($form)) === null
        ) {
            return null;
        }

        return $data;
    }

    private function resourceTree(array $nodes): ?array
    {
        $tree = [];
        foreach ($nodes as $node) {
            if (!is_string($node['id'] ?? null) || $node['id'] === '' || !isset($node['text'])
                || !is_array($node['children'] ?? null)
                || ($children = $this->resourceTree($node['children'])) === null
            ) {
                return null;
            }
            $tree[] = [
                'id' => $node['id'],
                'label' => (string) $node['text'],
                'selected' => (bool) ($node['state']['selected'] ?? false),
                'children' => $children,
            ];
        }
        return $tree;
    }

    /**
     * Blocks other modules add to the role resources tab: the restrictive flag of Hyvä Advanced Admin Permissions
     * and the Role Scopes of Adobe Commerce. Any other child keeps the original page.
     */
    private function resourceExtensions(LegacyLayout $layout): ?array
    {
        $extensions = ['restrictive' => [], 'gws' => null];
        $name = $this->restrictionProvider['block'] ?? '';
        foreach ($layout->getChildNames(self::RESOURCES) as $child) {
            $block = $layout->getBlock($child);
            if ($name !== '' && $child === $name) {
                if (!$block || $this->baseClass($block) !== $this->restrictionProvider['class']
                    || $block->getTemplate() !== $this->restrictionProvider['template']
                    || $layout->getChildNames($name)
                ) {
                    return null;
                }
                $extensions['restrictive'] = ['checked' => $block->isRestrictive()];
            } elseif ($extensions['gws'] === null && $this->gwsScope->supports($block)) {
                $extensions['gws'] = $this->gwsScope->prepare($block);
                if ($extensions['gws'] === null) {
                    return null;
                }
            } else {
                return null;
            }
        }

        return $extensions;
    }

    private function members(LegacyLayout $layout, Role $role): ?array
    {
        $grid = $layout->getBlock('roleUsersGrid');
        if (!RoleMemberGrid::supports($grid) || !is_array($selected = $grid->getUsers())) {
            return null;
        }
        $old = $this->registry->registry(SaveRole::IN_ROLE_OLD_USER_FORM_DATA_SESSION_KEY);
        if ($old === null) {
            $old = $this->encodeUsers((array) $role->getRoleUsers());
        }
        if (!is_string($old)) {
            return null;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- The stock serialized selection uses PHP query-string semantics.
        parse_str($old, $oldUsers);
        $available = array_map('intval', $grid->getCollection()->getAllIds());
        if (array_diff($selected, $available)) {
            return null;
        }

        return RoleMemberGrid::project($grid, $oldUsers, array_fill_keys($selected, true)) + [
            'old' => $old,
            'current' => $this->encodeUsers($selected),
            'available' => $available,
        ];
    }

    private function encodeUsers(array $ids): string
    {
        return http_build_query(array_fill_keys($ids, 'true'), '', '&');
    }

    private function baseClass(mixed $block): ?string
    {
        if (!is_object($block)) {
            return null;
        }
        $parent = get_parent_class($block);
        return $parent && $block::class === $parent . '\\Interceptor' ? $parent : $block::class;
    }
}
