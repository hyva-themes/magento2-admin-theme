<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Widget\FormDraft;
use Hyva\AdminCompatibility\Model\Widget\WidgetFields;
use Hyva\AdminCompatibility\Model\Widget\WidgetPlacements;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Form;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Main;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Properties;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Settings;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tabs;
use Magento\Widget\Controller\Adminhtml\Widget\Instance as WidgetController;
use Magento\Widget\Model\Widget\Instance;
use Psr\Log\LoggerInterface;

class WidgetPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'adminhtml_widget_instance_edit';
    private const ROUTE = 'adminhtml/widget_instance/';
    private const MODEL = 'current_widget_instance';
    private const EDITOR = 'widget_instance_edit';
    private const TABS = 'widget_instance_edit_tabs';

    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly ThemeProviderInterface $themes,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly WidgetFields $fields,
        private readonly WidgetPlacements $placements,
        private readonly LoggerInterface $logger,
        private readonly FormDraft $drafts
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::ACTION && $this->registry->registry(self::MODEL) instanceof Instance) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $widget = $this->registry->registry(self::MODEL);
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax() || $request->getParam('ajax')
            || $request->getFullActionName() !== self::ACTION || !$widget instanceof Instance
            || !$this->authorization->isAllowed(WidgetController::ADMIN_RESOURCE)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $original = null;
        $changed = $widget->hasDataChanges();
        try {
            if (!$this->supportsWidget($request, $widget)) {
                return false;
            }
            $entry = $this->drafts->entry($request);
            if ($entry && $request->getParam(FormDraft::DISCARD) === '1') {
                $this->drafts->clear($entry);
            }
            $draft = $entry && $request->getParam(FormDraft::RETRY) === '1' ? $this->drafts->get($entry) : null;
            if ($draft !== null) {
                $original = $widget->getData();
                $widget->addData(array_diff_key($draft, ['placements' => true]));
            }
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_widget_form']);
            $update->load(['admin-2columns-left', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $proof = $entry ? $this->drafts->proof($entry) : null;
            $this->prepared = $this->prepare($layout, $widget, $proof, $draft['placements'] ?? null);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento widget editor.', ['exception' => $error]);
        } finally {
            if ($original !== null) {
                $widget->setData($original);
                $widget->setHasDataChanges($changed);
            }
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function supportsWidget(Http $request, Instance $widget): bool
    {
        $id = $request->getParam('instance_id');
        $code = $request->getParam('code');
        $theme = $request->getParam('theme_id');
        if (!$widget->isCompleteToCreate()) {
            return $id === null && $code === null && $theme === null;
        }
        if (($id !== null && (!$this->isId($id) || (int) $id !== (int) $widget->getId()))
            || ($theme !== null && (!$this->isId($theme) || (int) $theme !== (int) $widget->getThemeId()))
            || ($code !== null && (!is_string($code) || $widget->getWidgetReference('code', $code, 'type') !== $widget->getType()))
        ) {
            return false;
        }

        return $widget->getArea() === Area::AREA_FRONTEND
            && $this->themes->getThemeById((int) $widget->getThemeId())?->getArea() === Area::AREA_FRONTEND
            && (bool) $widget->getWidgetConfigAsArray();
    }

    private function isId(mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value);
    }

    private function prepare(
        LayoutInterface $layout,
        Instance $widget,
        ?string $proof,
        ?array $draftPlacements
    ): ?array {
        $edit = $layout->getBlock(self::EDITOR);
        $tabs = $layout->getBlock(self::TABS);
        $settings = $layout->getBlock(self::EDITOR . '_tab_settings');
        $main = $layout->getBlock(self::EDITOR . '_tab_main');
        $options = $layout->getBlock(self::EDITOR . '_tab_properties');
        $script = $layout->getBlock('widget_instance_js');
        if ($this->blockClass($edit) !== Edit::class || $edit->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            || $this->blockClass($edit->getChildBlock('form')) !== Form::class
            || $this->blockClass($tabs) !== Tabs::class || $tabs->getTemplate() !== 'Magento_Backend::widget/tabs.phtml'
            || $tabs->getTabsIds() !== ['settings_section', 'main_section', 'properties_section']
            || $this->blockClass($settings) !== Settings::class || $this->blockClass($main) !== Main::class
            || $this->blockClass($options) !== Properties::class
            || !$script || $script->getTemplate() !== 'Magento_Widget::instance/js.phtml'
            || $layout->getChildNames('content') !== [self::EDITOR] || $layout->getChildNames('left') !== [self::TABS]
        ) {
            return null;
        }
        if (!$widget->isCompleteToCreate()) {
            $fields = $this->fields->setup($settings);
            return $fields === null ? null : [
                'setup' => $fields,
                'setupUrl' => $edit->getUrl(self::ROUTE . 'edit'),
                'backUrl' => $edit->getUrl(self::ROUTE . 'index'),
            ];
        }

        $data = $this->fields->editor($main, $options, $widget, $proof);
        if ($data === null || ($placement = $this->placements->prepare($data['placementBlock'], $widget, $draftPlacements)) === null) {
            return null;
        }
        unset($data['placementBlock']);
        $params = $widget->getId() ? ['instance_id' => (int) $widget->getId()]
            : ['code' => $widget->getCode(), 'theme_id' => (int) $widget->getThemeId()];

        return $data + [
            'action' => $edit->getSaveUrl(),
            'validationUrl' => $edit->getValidationUrl(),
            'continueUrl' => $edit->getUrl(self::ROUTE . 'save', $params + ['back' => 1]),
            'backUrl' => $edit->getUrl(self::ROUTE . 'index'),
            'reset' => $draftPlacements !== null ? $edit->getUrl(self::ROUTE . 'edit', $params + [
                '_query' => [FormDraft::DISCARD => '1'],
            ]) : null,
            'placements' => $placement,
            'deletePost' => $widget->getId() ? [
                'url' => $edit->getDeleteUrl(), 'label' => __('Delete Widget'), 'prompt' => __('Delete this widget?'),
            ] : null,
        ];
    }

    private function blockClass(mixed $block): ?string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : (is_object($block) ? $block::class : null);
    }
}
