<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Design\ScheduleDraft;
use Hyva\AdminCompatibility\Model\Design\ScheduleFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\System\Design\Edit as Editor;
use Magento\Backend\Block\System\Design\Edit\Tab\General;
use Magento\Backend\Block\System\Design\Edit\Tabs;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Controller\Adminhtml\System\Design as DesignController;
use Magento\Backend\Controller\Adminhtml\System\Design\Edit;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\DesignInterfaceFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Theme\Model\Design;
use Psr\Log\LoggerInterface;

class DesignSchedulePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'adminhtml_system_design_edit';
    private const FORM = 'hyva.admin.design.schedule.form';
    private const TOOLBAR = 'page.actions.toolbar';

    private ?array $prepared = null;
    private array $messages = [];
    private mixed $legacyDraft = null;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly DesignInterfaceFactory $changes,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly ScheduleFields $fields,
        private readonly ManagerInterface $messageManager,
        private readonly OriginalPage $original,
        private readonly RedirectFactory $redirects,
        private readonly LoggerInterface $logger,
        private readonly ScheduleDraft $drafts
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($isView || $this->request->getFullActionName() !== self::ACTION) {
            return null;
        }
        $this->messages = $this->messageManager->getMessages()->getItems();
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$isView, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || $request->getFullActionName() !== self::ACTION
            || !$this->authorization->isAllowed(DesignController::ADMIN_RESOURCE)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        $id = $request->getParam('id');
        if (($id !== null && ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id) || (int) $id < 1))
            || $this->registry->registry('design') !== null
        ) {
            return false;
        }

        $registered = false;
        $this->legacyDraft = $this->session->getDesignData();
        try {
            $draft = $this->drafts->prepare($request, (int) $id);
            if ($this->legacyDraft && !$draft['bound']) {
                return false;
            }
            $values = $draft['values'];
            unset($draft['values'], $draft['bound']);
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_design_schedule_edit']);
            $update->load(['admin-2columns-left', 'default', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            if ($layout->getChildNames('content') || $layout->getChildNames('left') || $layout->getChildNames(self::TOOLBAR)) {
                return false;
            }
            $change = $this->changes->create();
            if (!$change instanceof Design) {
                return false;
            }
            if ($id !== null && (int) $change->load((int) $id)->getId() !== (int) $id) {
                return false;
            }
            $this->registry->register('design', $change);
            $registered = true;
            $block = $layout->createBlock(General::class);
            if ($this->blockClass($block) !== General::class || $block->getTemplate() !== 'Magento_Backend::widget/form.phtml') {
                return false;
            }
            if ($this->legacyDraft) {
                $this->session->setDesignData(null);
            }
            $block->setTemplate('')->toHtml();
            $form = $block->getForm();
            if (!$form instanceof Form || ($data = $this->fields->translate($form, $values)) === null) {
                return false;
            }
            $params = $id === null ? [] : ['id' => (int) $id];
            $this->prepared = $data + $draft + [
                'deletePost' => $id === null ? null : [
                    'url' => $block->getUrl('adminhtml/system_design/delete', $params),
                    'label' => __('Delete Schedule'),
                    'prompt' => __('Delete this design schedule?'),
                ],
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento design schedule.', ['exception' => $error]);
        } finally {
            if ($registered) {
                $this->registry->unregister('design');
            }
            if ($this->legacyDraft) {
                $this->session->setDesignData($this->legacyDraft);
            }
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
        $content = array_values(array_diff($layout->getChildNames('content'), [self::FORM]));
        $editor = count($content) === 1 ? $layout->getBlock($content[0]) : null;
        $tabs = $layout->getBlock('design_tabs');
        $buttons = [self::TOOLBAR . '.back_button', self::TOOLBAR . '.save_button'];
        if ($this->prepared['deletePost']) {
            $buttons[] = self::TOOLBAR . '.delete_button';
        }
        $stockButtons = $layout->getChildNames(self::TOOLBAR);
        if (!$layout->getBlock(self::FORM) || $this->blockClass($editor) !== Editor::class
            || $editor->getTemplate() !== 'Magento_Backend::system/design/edit.phtml'
            || $this->blockClass($tabs) !== Tabs::class || $tabs->getTemplate() !== 'Magento_Backend::widget/tabs.phtml'
            || $tabs->getTabsIds() !== ['general'] || $layout->getChildNames('left') !== ['design_tabs']
            || count($stockButtons) !== count($buttons) || array_diff($stockButtons, $buttons)
            || array_filter($stockButtons, fn (string $name): bool => $this->blockClass($layout->getBlock($name)) !== Button::class)
        ) {
            if ($this->legacyDraft) {
                $this->session->setDesignData($this->legacyDraft);
            }
            return $this->redirects->create()->setUrl($this->original->getUrl());
        }
        foreach ([$content[0], 'design_tabs', ...$stockButtons] as $name) {
            $layout->unsetElement($name);
        }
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

    private function blockClass(mixed $block): ?string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : (is_object($block) ? $block::class : null);
    }
}
