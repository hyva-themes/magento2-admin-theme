<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\VariableDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Variable\Block\System\Variable\Edit as Editor;
use Magento\Variable\Block\System\Variable\Edit\Form as EditorForm;
use Magento\Variable\Controller\Adminhtml\System\Variable as VariableController;
use Magento\Variable\Controller\Adminhtml\System\Variable\Edit;
use Magento\Variable\Model\Variable;
use Psr\Log\LoggerInterface;

class VariablePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'adminhtml_system_variable_edit';
    private const FORM = 'hyva.admin.variable.form';

    private ?array $prepared = null;
    private array $messages = [];

    public function __construct(
        private readonly Http $request,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly OriginalPage $original,
        private readonly RedirectFactory $redirects,
        private readonly LoggerInterface $logger,
        private readonly VariableDraft $drafts,
        private readonly ManagerInterface $messageManager
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($isView || $this->request->getFullActionName() !== self::ACTION
            || !$this->registry->registry('current_variable') instanceof Variable
        ) {
            return null;
        }
        $this->messages = $this->messageManager->getMessages()->getItems();
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$isView, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $variable = $this->registry->registry('current_variable');
        $id = $request->getParam('variable_id');
        $store = $request->getParam('store', '0');
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || $request->getFullActionName() !== self::ACTION
            || !$this->authorization->isAllowed(VariableController::ADMIN_RESOURCE) || !$variable instanceof Variable
            || ($id !== null && !$this->isId($id)) || (int) $variable->getId() !== (int) $id
            || !$this->isId($store, true) || (int) $variable->getStoreId() !== (int) $store
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_variable']);
            $update->load(['admin-1column', 'default', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $switcher = $layout->getBlock('store_switcher');
            if ($layout->getChildNames('content') || !$this->supportsSwitcher($switcher)) {
                return false;
            }
            $editor = $layout->createBlock(Editor::class);
            if ($this->supportsEditor($editor)) {
                $this->prepared = $this->prepareForm($editor, $switcher, (int) $id, (int) $store);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento custom variable form.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function afterExecute(Edit $action, ResultInterface $result): ResultInterface
    {
        if (!$result instanceof Page || $this->prepared === null
            || !$this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            return $result;
        }

        $layout = $result->getLayout();
        $children = array_values(array_diff($layout->getChildNames('content'), [self::FORM]));
        $editor = count($children) === 1 ? $layout->getBlock($children[0]) : null;
        if (!$layout->getBlock(self::FORM) || !$this->supportsEditor($editor)) {
            return $this->redirects->create()->setUrl($this->original->getUrl());
        }
        foreach ($layout->getAllBlocks() as $block) {
            if (($block instanceof ToolbarButton && $block->getContext() === $editor)
                || ($block instanceof Template && $block->getTemplate() === 'Magento_Variable::system/variable/js.phtml')
            ) {
                $layout->unsetElement($block->getNameInLayout());
            }
        }
        $layout->unsetElement($editor->getNameInLayout());
        $layout->initMessages();
        $messages = $layout->getMessagesBlock();
        foreach ($this->messages as $message) {
            if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                $messages->addMessage($message);
            }
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareForm(Editor $editor, Switcher $switcher, int $id, int $store): ?array
    {
        $url = $editor->getSaveUrl();
        $block = $editor->getChildBlock('form');
        $block->setData('action', $url)->setTemplate('')->toHtml();
        $form = $block->getForm();
        if (!$form instanceof Form || $form->getMethod() !== 'post' || $form->getAction() !== $url) {
            return null;
        }

        $inherit = $form->getElement('use_default_value');
        if ($inherit && ($inherit->getType() !== 'select' || $inherit->getOnchange() !== 'toggleValueElement(this);')) {
            return null;
        }
        if ($inherit) {
            foreach (['html_value', 'plain_value'] as $name) {
                $value = $form->getElement($name);
                if ($value?->getType() !== 'textarea' || (bool) $value->getDisabled() !== ((string) $inherit->getValue() === '1')) {
                    return null;
                }
            }
        }
        $inherit?->setOnchange(null);
        $code = $form->getElement('code');
        $classes = preg_split('/\s+/', trim((string) $code?->getClass()), -1, PREG_SPLIT_NO_EMPTY);
        $xmlIdentifier = $code?->getType() === 'text' && in_array('validate-xml-identifier', $classes, true);
        if ($xmlIdentifier) {
            $classes = array_diff($classes, ['validate-xml-identifier']);
            if (array_filter($classes, static fn (string $name) => str_starts_with($name, 'validate-') && $name !== 'validate-length')) {
                return null;
            }
            $code->setClass(implode(' ', $classes));
        }

        $data = $this->fields->translate($form);
        $scope = $this->prepareScope($switcher, $store);
        if ($data === null || $scope === null) {
            return null;
        }

        return $this->drafts->apply($this->request, $id, $store, $data + [
            'action' => $url,
            'backUrl' => $editor->getBackUrl(),
            'continueUrl' => $editor->getSaveAndContinueUrl(),
            'validationUrl' => $editor->getValidationUrl(),
            'xmlIdentifier' => $xmlIdentifier,
            'scope' => $scope,
            'deletePost' => $id ? [
                'url' => $editor->getDeleteUrl(),
                'label' => __('Delete Variable'),
                'prompt' => __('Delete this custom variable?'),
            ] : null,
        ], $inherit !== null && !$inherit->getDisabled());
    }

    private function prepareScope(Switcher $switcher, int $current): ?array
    {
        $groups = [];
        $storeIds = [];
        $url = static fn (?int $id): string => $switcher->getUrl('*/*/*', [
            '_current' => true,
            'store' => $id,
            'group' => null,
            'website' => null,
        ]);
        if ($switcher->isShow() && ($websites = $switcher->getWebsites())) {
            if ($switcher->hasDefaultOption()) {
                $groups[''][] = ['id' => 0, 'label' => $switcher->getDefaultSelectionName(), 'url' => $url(null)];
                $storeIds[] = 0;
            }
            foreach ($websites as $website) {
                foreach ($website->getGroups() as $group) {
                    foreach ($switcher->getStores($group) as $store) {
                        $id = (int) $store->getId();
                        $groups[$website->getName() . ' / ' . $group->getName()][] = [
                            'id' => $id,
                            'label' => $store->getName(),
                            'url' => $url($id),
                        ];
                        $storeIds[] = $id;
                    }
                }
            }
        }
        if ($groups ? !in_array($current, $storeIds, true) : $current !== 0) {
            return null;
        }

        return ['groups' => $groups, 'store' => $current, 'confirm' => (bool) $switcher->getUseConfirm()];
    }

    private function supportsEditor(mixed $editor): bool
    {
        if (!$editor instanceof Editor || !$this->isClass($editor, Editor::class)
            || $editor->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
        ) {
            return false;
        }
        $form = $editor->getChildBlock('form');
        if (!$form instanceof EditorForm || !$this->isClass($form, EditorForm::class)
            || $form->getTemplate() !== 'Magento_Backend::widget/form.phtml' || $form->getChildNames()
            || $editor->getChildNames() !== [$form->getNameInLayout()] || $editor->getFormScripts()
        ) {
            return false;
        }
        foreach ($editor->getLayout()->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() === $editor
                && !in_array(
                    preg_replace('/_button$/', '', (string) $block->getButtonItem()?->getButtonKey()),
                    ['back', 'reset', 'delete', 'save', 'save_and_edit'],
                    true
                )) {
                return false;
            }
        }

        return true;
    }

    private function supportsSwitcher(mixed $switcher): bool
    {
        return $switcher instanceof Switcher && $this->isClass($switcher, Switcher::class)
            && $switcher->getTemplate() === 'Magento_Backend::store/switcher.phtml'
            && !$switcher->getChildNames() && !$switcher->isUsingIframe() && !$switcher->getShowManageStoresLink()
            && !$switcher->isWebsiteSwitchEnabled() && !$switcher->isStoreGroupSwitchEnabled()
            && $switcher->isStoreSwitchEnabled() && $switcher->getStoreVarName() === 'store'
            && !$switcher->getData('switch_url');
    }

    private function isId(mixed $id, bool $allowZero = false): bool
    {
        return (is_int($id) || is_string($id)) && preg_match('/\A\d{1,10}\z/', (string) $id)
            && ($allowZero || (int) $id > 0);
    }

    private function isClass(object $block, string $class): bool
    {
        return in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
