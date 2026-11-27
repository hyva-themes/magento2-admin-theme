<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\VirtualTheme;
use Hyva\AdminCompatibility\Model\Form\VirtualThemeDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Form\Renderer;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Theme\Block\Html\Title as PageTitle;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Tab;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Tabs;
use Magento\Theme\Controller\Adminhtml\System\Design\Theme as ThemeController;
use Magento\Theme\Model\Theme;
use Psr\Log\LoggerInterface;

class ThemeViewPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'adminhtml_system_design_theme_edit';
    private const BLOCK = 'hyva.admin.theme.view';

    private array $details = [];
    private array $messages = [];

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LoggerInterface $logger,
        private readonly Session $session,
        private readonly VirtualTheme $virtualTheme,
        private readonly VirtualThemeDraft $drafts,
        private readonly ManagerInterface $messageManager
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::ACTION) {
            $this->messages = $this->messageManager->getMessages()->getItems();
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function afterLoadLayout(View $view, View $result): View
    {
        if ($this->details && $result->getLayout()->getBlock(self::BLOCK)) {
            $result->getPage()->getConfig()->getTitle()->set($this->details['title']);
            $title = $result->getLayout()->getBlock('page.title');
            if ($title instanceof PageTitle) {
                $title->setPageTitle($this->details['title']);
            }
            if (isset($this->details['editor'])) {
                $layout = $result->getLayout();
                $layout->initMessages();
                $messages = $layout->getMessagesBlock();
                foreach ($this->messages as $message) {
                    if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                        $messages->addMessage($message);
                    }
                }
            }
        }

        return $result;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || $request->getFullActionName() !== self::ACTION || !$this->authorization->isAllowed(ThemeController::ADMIN_RESOURCE)
            || $this->session->getThemeData()
        ) {
            return false;
        }

        $id = $request->getParam('id');
        $current = $this->registry->registry('current_theme');
        if ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id) || (int) $id < 1
            || !$current instanceof Theme || (int) $current->getId() !== (int) $id
            || $current->getArea() !== Area::AREA_FRONTEND || (!$current->isPhysical() && !$current->isVirtual())
        ) {
            return false;
        }
        if (!$this->details) {
            try {
                $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_theme_view']);
                // Preparing default chrome can build the controller's layout before its handles are added.
                $update->load(['admin-2columns-left', self::ACTION]);
                $layout = $this->layouts->create(['cacheable' => false]);
                $layout->prepare($update);
                $this->details = $this->prepare($layout, $current);
            } catch (\Throwable $error) {
                $this->logger->debug('Cannot translate the Magento theme details.', ['exception' => $error]);
            }
        }

        return $this->details !== [];
    }

    public function getDetails(): array
    {
        return $this->details;
    }

    private function prepare(LayoutInterface $layout, Theme $theme): array
    {
        $editor = $layout->getBlock('theme_edit');
        $tabs = $layout->getBlock('theme_edit_tabs');
        $general = $layout->getBlock('theme_edit_tabs_tab_general_section');
        $css = $layout->getBlock('theme_edit_tabs_tab_css_tab');
        $js = $layout->getBlock('theme_edit_tabs_tab_js_tab');
        $editable = $theme->isVirtual() && $theme->isEditable();
        if ($this->blockClass($editor) !== Edit::class || $this->blockClass($tabs) !== Tabs::class
            || $this->blockClass($general) !== Tab\General::class || $this->blockClass($css) !== Tab\Css::class
            || $this->blockClass($js) !== Tab\Js::class || (bool) $css->canShowTab() !== $editable
            || (bool) $js->canShowTab() !== $editable || !$general->canShowTab()
            || $editor->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            || $tabs->getTemplate() !== 'Magento_Backend::widget/tabs.phtml'
            || $general->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $tabs->getTabsIds() !== ['general_section', 'css_tab', 'js_tab']
            || $layout->getChildNames('content') !== ['theme_edit'] || $layout->getChildNames('left') !== ['theme_edit_tabs']
        ) {
            return [];
        }
        $buttons = [];
        $allowed = $editable ? ['save_button', 'save_and_continue_button', 'reset_button', 'delete_button'] : [];
        foreach ($layout->getAllBlocks() as $block) {
            if (!$block instanceof ToolbarButton || $block->getContext() !== $editor) {
                continue;
            }
            $button = $block->getButtonItem();
            $key = $button?->getButtonKey();
            if (!in_array($key, ['back', 'back_button', ...$allowed], true)) {
                return [];
            }
            $buttons[$key] = (string) $button->getLabel();
        }
        $header = ['title' => (string) $editor->getHeaderText(), 'back' => $editor->getBackUrl()];
        if ($editable) {
            $edit = $this->virtualTheme->prepare($editor, $general, $css, $js, $theme, $buttons);
            return $edit ? $header + ['editor' => $this->drafts->apply($this->request, (int) $theme->getId(), $edit)] : [];
        }

        $general->setTemplate('')->toHtml();
        $form = $general->getForm();
        if (!$form instanceof Form) {
            return [];
        }

        $preview = $theme->hasPreviewImage() ? $theme->getThemeImage()->getPreviewImageUrl() : '';
        $groups = $this->readGroups($form, (string) $preview);

        return $groups ? $header + ['groups' => $groups] : [];
    }

    private function readGroups(Form $form, string $preview): array
    {
        $groups = [];
        foreach ($form->getElements() as $group) {
            if (!$group instanceof Fieldset || !$this->supportsRenderer($group->getRenderer())
                || $group->getBeforeElementHtml() || $group->getAfterElementHtml()
            ) {
                return [];
            }
            $fields = [];
            foreach ($group->getElements() as $element) {
                if ($element->getType() === 'hidden' && $element->getId() === 'theme_id') {
                    continue;
                }
                if (!$this->supportsRenderer($element->getRenderer()) || $element->getBeforeElementHtml()
                    || $element->getOnclick() || $element->getOnchange()
                ) {
                    return [];
                }
                $type = $element->getType();
                $value = $type === 'note' ? $element->getText() : $element->getValue();
                $after = $element->getAfterElementHtml();
                if ($type === 'note' && $element->getId() === 'preview_image' && $preview !== '') {
                    $stock = '<a href="' . $preview . '" onclick="imagePreview(\'theme_preview_image\'); return false;">'
                        . '<img width="50" src="' . $preview . '" id="theme_preview_image" /></a>';
                    if ($after !== $stock) {
                        return [];
                    }
                    $fields[] = ['label' => (string) $element->getLabel(), 'image' => $preview];
                    continue;
                }
                if (!in_array($type, ['label', 'note'], true) || $after
                    || ($value !== null && !is_scalar($value) && !$value instanceof Phrase)
                ) {
                    return [];
                }
                $fields[] = ['label' => (string) $element->getLabel(), 'value' => (string) $value];
            }
            if ($fields) {
                $groups[] = ['label' => (string) $group->getLegend(), 'fields' => $fields];
            }
        }

        return $groups;
    }

    private function supportsRenderer(mixed $renderer): bool
    {
        return !$renderer || in_array($this->blockClass($renderer), [
            Renderer\Element::class, Renderer\Fieldset::class, Renderer\Fieldset\Element::class,
        ], true);
    }

    private function blockClass(mixed $block): ?string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : (is_object($block) ? $block::class : null);
    }
}
