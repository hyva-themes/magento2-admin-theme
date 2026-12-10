<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\AdminPasswordLength;
use Hyva\AdminCompatibility\Model\Form\AdminUserDraft;
use Hyva\AdminCompatibility\Model\Form\AdminUserFields;
use Hyva\AdminCompatibility\Model\Form\AdminUserMfa;
use Hyva\AdminCompatibility\Model\Form\AdminUserRoles;
use Hyva\AdminCompatibility\Model\Form\PermissionScope;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\User\Block\User\Edit;
use Magento\User\Block\User\Edit\Form as StockForm;
use Magento\User\Block\User\Edit\Tab\Main;
use Magento\User\Block\User\Edit\Tabs;
use Magento\User\Controller\Adminhtml\User as UserController;
use Magento\User\Model\User;
use Psr\Log\LoggerInterface;

class AdminUserPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const EDIT = 'adminhtml_user_edit';
    private const CONTAINER = 'adminhtml.user.edit';
    private const TABS = 'adminhtml.user.edit.tabs';
    private const ROLES_SCRIPT = 'adminhtml.user.roles.grid.js';

    private ?array $prepared = null;
    private bool $controllerReady = false;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Session $session,
        private readonly Registry $registry,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly AdminUserFields $fields,
        private readonly AdminUserRoles $roles,
        private readonly AdminUserMfa $mfa,
        private readonly LoggerInterface $logger,
        private readonly Manager $modules,
        private readonly PermissionScope $scope,
        private readonly ResolverInterface $locale,
        private readonly AdminUserDraft $drafts,
        private readonly AdminPasswordLength $passwordLength,
        private readonly array $roleScriptTemplates = [],
        private readonly array $scopeProvider = []
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::EDIT && $this->registry->registry('permissions_user') instanceof User) {
            $this->controllerReady = true;
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $user = $this->registry->registry('permissions_user');
        if (!$this->controllerReady || !$request instanceof Http || !$request->isGet() || $request->isAjax()
            || !$this->authorization->isAllowed(UserController::ADMIN_RESOURCE)
            || !$user instanceof User || $request->getFullActionName() !== self::EDIT
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        $id = $request->getParam('user_id');
        if ($id !== null && ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1)
            || (int) $id !== (int) $user->getId()
        ) {
            return false;
        }
        foreach (['user_roles', 'limit', 'page', 'sort', 'dir', 'filter'] as $parameter) {
            if ($request->getParam($parameter) !== null) {
                return false;
            }
        }

        try {
            $this->prepared = $this->prepareEditor($theme, $user);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento admin user editor.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareEditor(ThemeInterface $theme, User $user): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_user_editor']);
        $update->load(['admin-2columns-left', 'default', self::EDIT]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $editor = $layout->getBlock(self::CONTAINER);
        $formBlock = $editor ? $editor->getChildBlock('form') : null;
        $tabs = $layout->getBlock(self::TABS);
        $roleScript = $layout->getBlock(self::ROLES_SCRIPT);
        if ($this->blockClass($editor) !== Edit::class || $this->blockClass($formBlock) !== StockForm::class
            || $this->blockClass($tabs) !== Tabs::class || !$roleScript
            || $editor->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            || $formBlock->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $layout->getChildNames('content') !== [self::CONTAINER]
            || $layout->getChildNames('left') !== [self::TABS]
            || $tabs->getTabsIds() || $layout->getChildNames(self::TABS) || $layout->getChildNames($formBlock->getNameInLayout())
            || !in_array($roleScript->getTemplate(), ['Magento_User::user/roles_grid_js.phtml', ...$this->roleScriptTemplates], true)
        ) {
            return null;
        }
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() === $editor
                && !in_array(
                    preg_replace('/_button$/', '', (string) $block->getButtonItem()?->getButtonKey()),
                    ['back', 'reset', 'save', 'delete', 'invalidate'],
                    true
                )
            ) {
                return null;
            }
        }
        $main = $layout->createBlock(Main::class);
        if ($this->blockClass($main) !== Main::class || $main->getTemplate() !== 'Magento_Backend::widget/form.phtml') {
            return null;
        }
        $main->setTemplate('')->toHtml();
        $main->getFormHtml();
        $form = $main->getForm();
        $action = $editor->getSaveUrl();
        $validation = $editor->getValidationUrl();
        if (!$form instanceof Form || $action !== $editor->getUrl('adminhtml/user/save')
            || $validation !== $editor->getUrl('adminhtml/user/validate', ['_current' => true])
            || ($data = $this->fields->translate($form)) === null
            || ($roles = $this->roles->prepare($layout, $user)) === null
            || ($mfa = $this->mfa->prepare($user, (bool) $layout->getBlock(AdminUserMfa::COMPONENT))) === null
        ) {
            return null;
        }
        $scope = null;
        if ($this->scopeProvider && $this->modules->isEnabled($this->scopeProvider['module'])) {
            $scopeBlock = $layout->createBlock($this->scopeProvider['class']);
            if ($scopeBlock->canShowTab() && ($scope = $this->scope->prepare($scopeBlock)) === null) {
                return null;
            }
        }
        $id = (int) $user->getId();
        $current = (int) $this->session->getUser()->getId();
        $locale = $this->locale->getLocale();

        $owner = $id ?: ($this->drafts->flow($this->request->getQueryValue(AdminUserDraft::FLOW))
            ?? bin2hex(random_bytes(16)));
        $query = $id ? [] : [AdminUserDraft::FLOW => $owner];
        $reset = $id ? ['user_id' => $id] : ['_query' => $query];
        $this->drafts->discard($owner, $this->request->getQueryValue(AdminUserDraft::DISCARD));
        $discardProof = $this->drafts->discardProof($owner);
        if ($discardProof !== null) {
            $reset['_query'][AdminUserDraft::DISCARD] = $discardProof;
        }
        $query[AdminUserDraft::PROOF] = $this->drafts->proof($owner);
        $data += [
            'action' => $editor->getUrl('adminhtml/user/save', ['_query' => $query]),
            'validationUrl' => $validation,
            'reset' => $editor->getUrl('adminhtml/user/edit', $reset),
            'id' => $id,
            'minimum' => $this->passwordLength->getMinimum(),
            'dateLocale' => str_replace('_', '-', $locale),
            'dateSamples' => $this->dateSamples($locale),
            'dateFallback' => (string) $form->getElement('expires_at')?->getValue(),
            'roles' => $roles,
            'mfa' => $mfa,
            'scope' => $scope,
            'delete' => $id && $id !== $current ? $editor->getDeleteUrl() : null,
            'invalidate' => $id ? $editor->getInvalidateUrl() : null,
        ];

        return $this->drafts->restore($owner, $data, $locale);
    }

    private function dateSamples(string $locale): array
    {
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM, 'UTC');
        $samples = [];
        for ($month = 1; $month <= 12; $month++) {
            $value = sprintf('2036-%02d-%02dT%02d:20:00Z', $month, $month + 1, $month % 2 ? 8 : 17);
            $samples[$value] = $formatter->format(new \DateTimeImmutable($value));
        }

        return $samples;
    }

    private function blockClass(mixed $block): ?string
    {
        if (!is_object($block)) {
            return null;
        }

        return str_ends_with($block::class, '\\Interceptor') ? get_parent_class($block) : $block::class;
    }
}
