<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\IntegrationDraft;
use Hyva\AdminCompatibility\Model\Form\IntegrationExchange;
use Hyva\AdminCompatibility\Model\Form\IntegrationPermissions;
use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Integration\Block\Adminhtml\Integration\Activate\Permissions\Tab\Webapi as ReadonlyWebapi;
use Magento\Integration\Block\Adminhtml\Integration\Edit;
use Magento\Integration\Block\Adminhtml\Integration\Edit\Tab\Info;
use Magento\Integration\Block\Adminhtml\Integration\Edit\Tabs;
use Magento\Integration\Block\Adminhtml\Integration\Tokens;
use Magento\Integration\Controller\Adminhtml\Integration as Controller;
use Magento\Integration\Model\Integration;
use Psr\Log\LoggerInterface;

class IntegrationPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const INDEX = 'adminhtml_integration_index';
    private const NEW = 'adminhtml_integration_new';
    private const EDIT = 'adminhtml_integration_edit';
    private const TABS = 'integration_edit_tabs';
    private const INFO = 'integration_edit_tab_info';
    private const FORM = 'integration_edit_content';
    private const TOKENS = 'integration_tokens';
    private const POPUP = 'integration.popup.container';
    private const TREE_JS = 'adminhtml.integration.webapi.tree.js';

    private ?array $prepared = null;
    private bool $controllerReady = false;

    public function __construct(
        private readonly Http $request,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly IntegrationPermissions $permissions,
        private readonly LoggerInterface $logger,
        private readonly IntegrationDraft $drafts,
        private readonly IntegrationExchange $exchange
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        $action = $this->request->getFullActionName();
        if (in_array($action, [self::INDEX, self::NEW, self::EDIT], true)) {
            $this->controllerReady = true;
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $action = $request instanceof Http ? $request->getFullActionName() : '';
        if (!$this->controllerReady || !in_array($action, [self::NEW, self::EDIT], true) || !$request->isGet()
            || $request->isAjax() || !$this->authorization->isAllowed(Controller::ADMIN_RESOURCE)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $current = Controller::REGISTRY_KEY_CURRENT_INTEGRATION;
        $record = $this->registry->registry($current);
        $id = $this->drafts->id($request->getParam('id'));
        if ($action === self::EDIT && (!$id || !is_array($record) || (int) ($record[Integration::ID] ?? 0) !== $id)
        ) {
            return false;
        }
        if ($action === self::NEW && ($request->getParam('id') !== null || $record !== null)) {
            return false;
        }

        // NewAction restores the draft after layout creation.
        $draft = $action === self::NEW ? $this->session->getIntegrationData() : null;
        if (is_array($draft) && $draft) {
            $this->registry->register($current, $draft);
        }
        try {
            $editor = $this->prepare($theme, $action, $record ?? (is_array($draft) ? $draft : []), (int) $id);
            $this->prepared = $editor === null ? null : $this->drafts->apply($request, (int) $id, $editor);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento integration editor.', ['class' => $error::class]);
        } finally {
            if (is_array($draft) && $draft) {
                $this->registry->unregister($current);
            }
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepare(ThemeInterface $theme, string $action, array $record, int $id): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_integration']);
        $update->load(['admin-2columns-left', 'default', $action]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        $info = $layout->getBlock(self::INFO);
        $editor = $layout->getBlock(self::FORM);
        $tabs = $layout->getBlock(self::TABS);
        $tokens = $layout->getBlock(self::TOKENS);
        $js = $layout->getBlock(self::TREE_JS);
        $children = $layout->getChildNames(self::TABS);
        $expected = [self::INFO, IntegrationPermissions::API, IntegrationPermissions::CONFIG_API];
        if (!$this->matches($info, Info::class, 'Magento_Backend::widget/form.phtml')
            || !$this->matches($editor, Edit::class, 'Magento_Backend::widget/form/container.phtml')
            || !$this->matches($tabs, Tabs::class, 'Magento_Backend::widget/tabs.phtml')
            || !$this->matches($tokens, Tokens::class, 'Magento_Backend::widget/form.phtml')
            || !$js || $js->getTemplate() !== 'Magento_User::user/roles_grid_js.phtml'
            || $layout->getChildNames('left') !== [self::TABS]
            || array_diff($layout->getChildNames('content'), [self::FORM, self::POPUP])
            || array_diff($expected, $children)
            || array_diff($children, [...$expected, IntegrationPermissions::SCOPE, IntegrationPermissions::EFFECTIVE])
            || $layout->getChildNames(self::INFO) !== [self::TOKENS] || $layout->getChildNames(self::TOKENS)
        ) {
            return null;
        }
        $readOnly = (int) ($record[Integration::SETUP_TYPE] ?? 0) === Integration::TYPE_CONFIG;
        $actions = $this->actions($editor, $tokens, $update, $record, $id, $readOnly);
        $review = $actions['activation']['review'] ?? false;
        $reviewingExchange = $review && $actions['activation']['external'];
        $permissions = $this->permissions->prepare($layout, $readOnly, $reviewingExchange);
        $info->setTemplate('')->toHtml();
        $form = $info->getForm();
        if (!$form instanceof Form || $permissions === null) {
            return null;
        }
        $password = $form->getElement(Info::DATA_CONSUMER_PASSWORD);
        if (!$password || $password->getType() !== 'password' || !$password->getRequired()) {
            return null;
        }
        $form->getElements()->remove('details_fieldset');
        if ($readOnly || $review) {
            $form->getElements()->remove('current_user_verification_fieldset');
        }
        if ($review) {
            foreach ($form->getElement('base_fieldset')->getElements() as $element) {
                $element->setDisabled(true);
            }
        }
        $fields = $this->fields->translate($form);
        if ($fields === null || $editor->getFormActionUrl() !== $editor->getUrl('adminhtml/integration/save')) {
            return null;
        }
        if ($reviewingExchange) {
            $actions['activation']['exchange'] = [
                'confirmation' => $this->exchange->prepare($id, $record),
                'identity' => $record[Integration::IDENTITY_LINK_URL],
                'callback' => $editor->getUrl('adminhtml/integration/loginSuccessCallback'),
            ];
        }

        return $fields + $permissions + $actions;
    }

    private function actions(Edit $editor, Tokens $tokens, ProcessorInterface $update, array $record, int $id, bool $readOnly): array
    {
        $params = ['id' => $id];
        $edit = 'adminhtml/integration/edit';
        $needsPermissionSave = $id && $this->drafts->needsPermissionSave($id, (int) ($record[Integration::CONSUMER_ID] ?? 0));
        $hasExchange = $id && !empty($record[Integration::ENDPOINT]) && !empty($record[Integration::IDENTITY_LINK_URL]);
        $insecure = $hasExchange && (!IntegrationExchange::isHttpsUrl($record[Integration::ENDPOINT])
            || !IntegrationExchange::isHttpsUrl($record[Integration::IDENTITY_LINK_URL]));
        $external = $hasExchange && IntegrationExchange::supports($record) && $this->supportsExchangeReview($update);
        $legacyExchange = $hasExchange && !$external;
        $review = $id && !$legacyExchange && !$needsPermissionSave && $this->request->getQuery('hyva_admin_integration_review') === '1';
        $credentials = [];
        $credentialsUrl = null;
        if ($id && !$needsPermissionSave && !($review && $external)) {
            if ($this->request->getQuery('hyva_admin_integration_credentials') !== '1') {
                $credentialsUrl = $editor->getUrl($edit, $params + ['_query' => ['hyva_admin_integration_credentials' => 1]]);
            } else {
                foreach ($tokens->getFormFields() as $field) {
                    $credentials[$field['name']] = [
                        'label' => $field['metadata']['label'],
                        'value' => (string) ($record[$field['name']] ?? ''),
                    ];
                }
            }
        }

        $status = (int) ($record[Integration::STATUS] ?? Integration::STATUS_INACTIVE);
        $reauthorize = $status !== Integration::STATUS_INACTIVE;
        $exchangeRoute = $external ? 'adminhtml/integration/tokensExchange' : 'adminhtml/integration/tokensDialog';
        $label = $status === Integration::STATUS_ACTIVE ? __('Reauthorize') : __('Activate');
        return [
            'action' => $editor->getFormActionUrl(),
            'readOnly' => $readOnly || $review,
            'saveLabel' => __('Save Integration'),
            'credentials' => $credentials,
            'credentialsUrl' => $credentialsUrl,
            'insecureExchange' => $insecure,
            'activation' => !$id || $needsPermissionSave || $insecure ? null : [
                'label' => $legacyExchange ? __('Manage authorization in Magento') : $label,
                'review' => $review,
                'cancel' => $editor->getUrl($edit, $params),
                'reauthorize' => $reauthorize,
                'warning' => $reauthorize
                    ? __('Reauthorization revokes the current access token and issues replacement credentials.')
                    : __('Activation issues credentials with the permissions currently saved for this integration.'),
                'url' => $editor->getUrl($exchangeRoute, $params + ['reauthorize' => (int) $reauthorize]),
                'reviewUrl' => $legacyExchange ? $editor->getUrl('adminhtml/integration/index', ['_query' => ['hyva_admin_legacy' => 1]])
                    : $editor->getUrl($edit, $params + ['_query' => ['hyva_admin_integration_review' => 1]]),
                'external' => $external,
            ],
            'saveAndActivate' => !$id,
        ];
    }

    private function supportsExchangeReview(ProcessorInterface $update): bool
    {
        $references = $update->getFileLayoutUpdatesXml()->xpath('//referenceBlock[@name="integration.activate.permissions.tabs"]');
        if (!is_array($references) || count($references) !== 1) {
            return false;
        }

        $tabs = $references[0];
        return count($tabs->children()) === 2 && count($tabs->block) === 1 && count($tabs->action) === 1
            && (string) $tabs->block['name'] === 'integration_activate_permissions_tabs_webapi'
            && (string) $tabs->block['class'] === ReadonlyWebapi::class
            && (string) $tabs->block['template'] === 'Magento_Integration::integration/activate/permissions/tab/webapi.phtml'
            && (string) $tabs->action['method'] === 'addTab';
    }

    private function matches(mixed $block, string $class, string $template): bool
    {
        return $block instanceof AbstractBlock && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === $template;
    }
}
