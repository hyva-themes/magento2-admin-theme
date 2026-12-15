<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFormElements;
use Hyva\AdminCompatibility\Model\Form\LegacyFormExtensions;
use Hyva\AdminCompatibility\Model\Form\LegacyFormRejected;
use Hyva\AdminCompatibility\Model\Form\ThemeEditorExtensions;
use Hyva\AdminCompatibility\Model\Form\VirtualTheme;
use Hyva\AdminCompatibility\Model\Form\VirtualThemeDraft;
use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Model\Value;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Widget\Button\Item;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Tabs as WidgetTabs;
use Magento\Backend\Block\Widget\Form\Renderer;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\DataObject;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Theme\Block\Html\Title as PageTitle;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Tab;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Tabs;
use Magento\Theme\Controller\Adminhtml\System\Design\Theme as ThemeController;
use Magento\Theme\Helper\Theme as ThemeAssets;
use Magento\Theme\Model\Theme;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

class ThemeViewPage implements ThemeRouteCapabilityInterface, ArgumentInterface, PageHooksInterface
{
    private const ACTION = 'adminhtml_system_design_theme_edit';
    private const BLOCK = 'hyva.admin.theme.view';
    public const TAB_PARAM = 'hyva_admin_theme_tab';
    private const TAB_HANDLE = 'hyva_admin_theme_tab_frame';
    private const STOCK_BUTTONS = ['back', 'back_button', 'save_button', 'save_and_continue_button', 'reset_button', 'delete_button'];

    private array $details = [];
    private array $handles = [];
    private array $messages = [];

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly LayoutProbe $probe,
        private readonly LoggerInterface $logger,
        private readonly Session $session,
        private readonly VirtualTheme $virtualTheme,
        private readonly VirtualThemeDraft $drafts,
        private readonly ManagerInterface $messageManager,
        private readonly ThemeAssets $assets,
        private readonly ThemeEditorExtensions $extensions,
        private readonly LegacyFormExtensions $legacyExtensions,
        private readonly LegacyFormElements $elements,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::ACTION) {
            $this->messages = $this->messageManager->getMessages()->getItems();
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->details && $this->handles) {
                $view->getLayout()->getUpdate()->addHandle($this->handles);
            }
            if ($this->isTabFrame($this->request)) {
                $view->getLayout()->getUpdate()->addHandle(self::TAB_HANDLE);
            }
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
            || $this->isTabFrame($request)
        ) {
            return false;
        }
        if ($this->session->getThemeData()) {
            // A refused save left its values for Magento's General tab, which only the original page shows.
            $this->diagnostics->record('theme.editor.session_data');
            return false;
        }

        $id = $request->getParam('id');
        $current = $this->registry->registry('current_theme');
        if (Value::id($id) === null
            || !$current instanceof Theme || (int) $current->getId() !== (int) $id
            || $current->getArea() !== Area::AREA_FRONTEND || (!$current->isPhysical() && !$current->isVirtual())
        ) {
            return false;
        }
        if (!$this->details) {
            try {
                // Preparing default chrome can build the controller's layout before its handles are added.
                $layout = $this->probe->build($theme, 'hyva_admin_theme_view', ['admin-2columns-left', self::ACTION]);
                $this->details = $this->prepare($layout, $current);
            } catch (LegacyFormRejected $rejection) {
                $this->handles = [];
                $this->diagnostics->record($rejection->reason, $rejection->context);
            } catch (\Throwable $error) {
                $this->handles = [];
                $this->logger->debug('Cannot translate the Magento theme details.', ['exception' => $error]);
            }
        }

        return $this->details !== [];
    }

    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function prepare(LayoutInterface $layout, Theme $theme): array
    {
        $editor = $layout->getBlock('theme_edit');
        $tabs = $layout->getBlock('theme_edit_tabs');
        $general = $layout->getBlock('theme_edit_tabs_tab_general_section');
        if ($this->blockClass($editor) !== Edit::class || $this->blockClass($tabs) !== Tabs::class
            || $this->blockClass($general) !== Tab\General::class
            || $editor->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            || $tabs->getTemplate() !== 'Magento_Backend::widget/tabs.phtml'
            || $general->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $layout->getChildNames('content') !== ['theme_edit'] || $layout->getChildNames('left') !== ['theme_edit_tabs']
        ) {
            throw new LegacyFormRejected('theme.editor.layout');
        }

        $buttons = $this->readButtons($layout, $editor);
        $editable = isset($buttons['save_button']);
        $header = ['title' => (string) $editor->getHeaderText(), 'back' => $editor->getBackUrl()];
        $css = $layout->getBlock('theme_edit_tabs_tab_css_tab');
        if ($css instanceof Tab\Css && $css->canShowTab()) {
            // As Magento's edit action does: the deprecated CSS tab cannot render without the theme's files.
            $css->setFiles($this->assets->getCssAssets($theme));
        }
        $order = $this->readTabs($tabs, $general, $theme, $editable);
        if (!$editable) {
            return $this->readOnly($general, $theme, $header)
                + ['tabs' => array_values(array_filter($order, fn (array $entry): bool => $entry['type'] === 'legacy'))];
        }

        $edit = $this->virtualTheme->prepare(
            $editor,
            $general,
            $theme,
            array_intersect_key($buttons, array_flip(self::STOCK_BUTTONS))
        );
        $edit['order'] = $order;
        $edit['buttons'] = [];
        foreach (array_diff_key($buttons, array_flip(self::STOCK_BUTTONS)) as $key => $button) {
            $control = $this->extensions->button((string) $key)?->translate($button, $theme);
            if (!is_array($control) || !is_string($control['template'] ?? null) || !is_array($control['data'] ?? null)) {
                throw new LegacyFormRejected('theme.editor.button', ['button' => (string) $key]);
            }
            $edit['buttons'][] = $control;
        }
        $this->handles = array_values(array_unique(array_merge(...array_column($order, 'handles'))));

        return $header + ['editor' => $this->drafts->apply($this->request, (int) $theme->getId(), $edit)];
    }

    /**
     * The visible tabs in Magento's order. A tab a tab adapter on LegacyFormExtensions translates renders natively;
     * any other tab, Magento's deprecated CSS and JavaScript tabs included, renders as itself in a legacy frame.
     *
     * @throws LegacyFormRejected
     */
    private function readTabs(Tabs $tabs, Tab\General $general, Theme $theme, bool $editable): array
    {
        // Tabs settle their order, and modules add late tabs, only while the tab list renders.
        $tabs->toHtml();
        $entries = (array) (new ReflectionProperty(WidgetTabs::class, '_tabs'))->getValue($tabs);
        $order = [];
        foreach ($entries as $id => $tab) {
            $id = (string) $id;
            if (!$tab instanceof DataObject || !$tabs->canShowTab($tab)) {
                continue;
            }
            if ($id === 'general_section') {
                if ($tab !== $general) {
                    throw new LegacyFormRejected('theme.editor.layout', ['tab' => $id]);
                }
                $order[] = ['type' => 'general', 'id' => $id, 'handles' => []];
                continue;
            }

            $class = $this->blockClass($tab) ?? '';
            // Native fields need the editor's form, which a read-only theme does not have.
            $adapter = $editable && $tab instanceof AbstractBlock ? $this->legacyExtensions->tab($class) : null;
            $label = trim((string) $tabs->getTabLabel($tab));
            if ($adapter === null) {
                $order[] = $this->legacyTab($tabs, $tab, $id, $label, $theme);
                $this->diagnostics->record('theme.editor.legacy_tab', ['tab' => $id, 'class' => $class]);
                $this->diagnostics->useFallback('embedded');
                continue;
            }
            $section = $adapter->translate($tab, $label, $this->elements);
            if ($tabs->getTabIsHidden($tab) && $section['groups']) {
                throw new LegacyFormRejected('form.legacy.tab_hidden', ['tab' => $id]);
            }
            $order[] = [
                'type' => 'section',
                'id' => $id,
                'groups' => (array) ($section['groups'] ?? []),
                'hidden' => (array) ($section['hidden'] ?? []),
                'handles' => array_values(array_filter((array) ($section['handles'] ?? []), 'is_string')),
            ];
        }
        if (!in_array('general', array_column($order, 'type'), true)) {
            throw new LegacyFormRejected('theme.editor.layout', ['tab' => 'general_section']);
        }

        return $order;
    }

    /**
     * Magento's own editor in a frame, showing only this tab. The native save adds the fields of its tab panel.
     *
     * @throws LegacyFormRejected
     */
    private function legacyTab(Tabs $tabs, DataObject $tab, string $id, string $label, Theme $theme): array
    {
        if (!preg_match('/\A[\w-]+\z/', $id)) {
            throw new LegacyFormRejected('theme.editor.tab', ['tab' => 'invalid']);
        }

        return [
            'type' => 'legacy',
            'id' => $id,
            'label' => $label,
            'panel' => $tabs->getTabId($tab) . '_content',
            'url' => $tabs->getUrl('adminhtml/system_design_theme/edit', [
                'id' => $theme->getId(),
                '_query' => [SelectTheme::LEGACY_PARAM => '1', self::TAB_PARAM => $id, 'active_tab' => $id],
            ]),
            'hiddenTab' => (bool) $tabs->getTabIsHidden($tab),
            'handles' => [],
        ];
    }

    private function isTabFrame(RequestInterface $request): bool
    {
        $tab = $request->getParam(self::TAB_PARAM);

        return is_string($tab) && preg_match('/\A[\w-]+\z/', $tab)
            && in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true);
    }

    /**
     * @return array<string, Item>
     * @throws LegacyFormRejected
     */
    private function readButtons(LayoutInterface $layout, Edit $editor): array
    {
        $buttons = [];
        foreach ($layout->getAllBlocks() as $block) {
            if (!$block instanceof ToolbarButton || $block->getContext() !== $editor) {
                continue;
            }
            $button = $block->getButtonItem();
            if ($button instanceof Item && $button->isDeleted()) {
                continue;
            }
            $key = (string) $button?->getButtonKey();
            if ($key === '' || isset($buttons[$key])) {
                throw new LegacyFormRejected('theme.editor.button', ['button' => $key]);
            }
            if (!in_array($key, self::STOCK_BUTTONS, true) && $this->extensions->button($key) === null) {
                throw new LegacyFormRejected('theme.editor.button', ['button' => $key]);
            }
            if (!in_array($key, ['back', 'back_button'], true)) {
                $buttons[$key] = $button;
            }
        }

        return $buttons;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function readOnly(Tab\General $general, Theme $theme, array $header): array
    {
        $general->setTemplate('')->toHtml();
        $form = $general->getForm();
        if (!$form instanceof Form) {
            throw new LegacyFormRejected('theme.editor.field', ['tab' => 'general_section']);
        }

        $preview = $theme->hasPreviewImage() ? $theme->getThemeImage()->getPreviewImageUrl() : '';
        $groups = $this->readGroups($form, (string) $preview);
        if (!$groups) {
            throw new LegacyFormRejected('theme.editor.field', ['tab' => 'general_section']);
        }

        return $header + ['groups' => $groups];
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
