<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\RoleMemberGrid;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Authorization\Model\Acl\Role\Group;
use Magento\Authorization\Model\RoleFactory;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Backend\Block\Template;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\View\Result\Page;
use Magento\User\Block\Role\Grid\User;
use Magento\User\Controller\Adminhtml\User\Role\Editrolegrid;

class RoleMemberFragment implements RouteCapabilityInterface
{
    private const HEADER = 'X-Hyva-Admin-Role-Members';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ScopeConfigInterface $config,
        private readonly RoleFactory $roles,
        private readonly RawFactory $responses
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        return $request instanceof Http && $request->isGet() && $request->getHeader(self::HEADER) === 'fragment'
            && !in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
            && $this->config->isSetFlag(SelectTheme::XML_PATH_ENABLED)
            && $this->authorization->isAllowed(Editrolegrid::ADMIN_RESOURCE);
    }

    public function aroundExecute(Editrolegrid $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$this->prepare($request)) {
            return $proceed();
        }

        $id = $request->getParam('rid');
        $page = $request->getQueryValue('page', '1');
        $filter = $request->getQueryValue('filter', []);
        $sort = $request->getQueryValue('sort', 'role_user_id');
        $direction = $request->getQueryValue('dir', 'asc');
        if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1
            || !is_string($page) || !ctype_digit($page) || (int) $page < 1
            || (int) $page > intdiv(PHP_INT_MAX, RoleMemberGrid::PAGE_SIZE)
            || !in_array($sort, RoleMemberGrid::COLUMNS, true) || $sort === 'in_role_users'
            || !in_array($direction, ['asc', 'desc'], true)
            || !$this->validFilter($filter) || $request->getParam('in_role_user') !== null
        ) {
            return $this->responses->create()->setHttpResponseCode(400);
        }

        $role = $this->roles->create()->load((int) $id);
        if (!$role->getId() || $role->getRoleType() !== Group::ROLE_TYPE
            || (int) $role->getUserType() !== UserContextInterface::USER_TYPE_ADMIN
        ) {
            return $this->responses->create()->setHttpResponseCode(404);
        }

        $request->setParams([
            'limit' => RoleMemberGrid::PAGE_SIZE,
            'page' => (int) $page,
            'sort' => $sort,
            'dir' => $direction,
            'filter' => $filter,
        ]);
        $result = $proceed();
        if (!$result instanceof Page) {
            return $result;
        }
        $layout = $result->getLayout();
        $grid = $layout->getBlock('adminhtml.user.role.grid.user');
        if (!$grid instanceof User || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml') {
            return $this->responses->create()->setHttpResponseCode(409);
        }
        $grid->setTemplate('')->toHtml();
        if (!RoleMemberGrid::supports($grid)) {
            return $this->responses->create()->setHttpResponseCode(409);
        }

        $assigned = array_fill_keys((array) $role->getRoleUsers(), true);
        $block = $layout->createBlock(Template::class, 'hyva.admin.user.role.member.rows');
        $block->setTemplate('Hyva_AdminCompatibility::role/member-rows.phtml');
        $block->setData('members', RoleMemberGrid::project($grid, $assigned, $assigned));

        return $this->responses->create()
            ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Vary', self::HEADER, true)
            ->setHeader(self::HEADER, 'fragment', true)
            ->setContents($block->toHtml());
    }

    private function validFilter(mixed $filter): bool
    {
        if (!is_array($filter) || array_diff(array_keys($filter), RoleMemberGrid::COLUMNS)) {
            return false;
        }
        foreach ($filter as $key => $value) {
            if (!is_string($value) || strlen($value) > 255
                || (in_array($key, ['in_role_users', 'role_user_is_active'], true) && !in_array($value, ['0', '1'], true))
            ) {
                return false;
            }
        }

        return true;
    }
}
