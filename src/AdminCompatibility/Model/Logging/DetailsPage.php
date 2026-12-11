<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Logging;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Psr\Log\LoggerInterface;

/**
 * The Adobe Commerce action log entry: the read-only details block and its related changes grid.
 *
 * The original blocks are rendered in a separate layout from the action's own layout handle and read through
 * their public getters; a changed block class, template or layout keeps the original page. The optional
 * Magento_Logging classes are resolved only when the logging route is used.
 */
class DetailsPage implements ThemeRouteCapabilityInterface, SourceInterface
{
    private const ACTION = 'adminhtml_logging_details';
    private const RESOURCE = 'Magento_Logging::magento_logging_events';
    private const EVENT = \Magento\Logging\Model\Event::class;
    private const DETAILS = \Magento\Logging\Block\Adminhtml\Details::class;
    private const GRID = \Magento\Logging\Block\Adminhtml\Details\Grid::class;
    private const DETAILS_BLOCK = 'magento.logging.details';
    private const GRID_BLOCK = 'magento.logging.details.grid';
    private const REGISTRY_KEY = 'current_event';

    private ?array $prepared = null;
    private array $grid = [];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ObjectManagerInterface $objects,
        private readonly Registry $registry,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $grids,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if ($this->prepared !== null) {
            return true;
        }
        $id = $request->getParam('event_id');
        if (!$request instanceof Http || !$request->isGet() || $request->getFullActionName() !== self::ACTION
            || !is_string($id) || !preg_match('/\A[1-9]\d{0,9}\z/', $id) || !class_exists(self::EVENT)
            || !$this->authorization->isAllowed(self::RESOURCE)
        ) {
            return false;
        }

        // The original blocks read the entry from the registry; when the theme is chosen before the controller fills
        // it, the entry is registered for the translation only.
        $current = $this->registry->registry(self::REGISTRY_KEY);
        $event = $current ?? $this->objects->create(self::EVENT)->load($id);
        if (!is_a($event, self::EVENT) || (int) $event->getId() !== (int) $id) {
            return false;
        }
        if ($current === null) {
            $this->registry->register(self::REGISTRY_KEY, $event);
        }
        try {
            $this->prepared = $this->translate($theme, $event, $request);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento action log entry.', ['exception' => $error]);
            $this->prepared = null;
        } finally {
            if ($current === null) {
                $this->registry->unregister(self::REGISTRY_KEY);
            }
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    private function translate(ThemeInterface $theme, object $event, Http $request): ?array
    {
        $layout = $this->layout($theme);
        $details = $layout?->getBlock(self::DETAILS_BLOCK);
        if (!$details || $this->baseClass($details) !== self::DETAILS
            || $details->getTemplate() !== 'Magento_Logging::details.phtml'
            || $layout->getChildNames('content') !== [self::DETAILS_BLOCK]
            || $layout->getChildNames(self::DETAILS_BLOCK) !== [self::GRID_BLOCK]
            || $details->getChildBlock('details_grid')?->getNameInLayout() !== self::GRID_BLOCK
        ) {
            return null;
        }
        $back = $this->urls->getUrl('adminhtml/logging/');
        if (!$this->onlyBackButton($layout, $details, $back)) {
            return null;
        }

        if ($event->hasChanges()) {
            $grid = $layout->getBlock(self::GRID_BLOCK);
            if (!$grid || $this->baseClass($grid) !== self::GRID) {
                return null;
            }
            if ($grid->getRowClickCallback() === null && $grid->getRowUrl(new DataObject()) === '#') {
                // The grid skips the parent constructor that sets the default callback; its rows link nowhere either way.
                $grid->setRowClickCallback('openGridRow');
            }
            $prepared = $this->grids->prepare($grid, $request);
            if ($prepared === null || $prepared['total'] !== count($prepared['items'])) {
                return null;
            }
            $this->grid = ['routeParams' => ['event_id' => $event->getId()]] + $prepared;
        }

        $fields = [['label' => __('Aggregated Information'), 'value' => $this->information($details->getEventInfo())]];
        $userId = $event->getUserId();
        $fields[] = ['label' => __('Admin User ID'), 'value' => $userId ? '#' . $userId : 'N/A'];
        $fields[] = [
            'label' => __('Admin User Name'),
            'value' => (string) $event->getUser(),
            'url' => $userId && $this->authorization->isAllowed('Magento_User::acl_users')
                ? $this->urls->getUrl('adminhtml/user/edit', ['user_id' => $userId]) : '',
        ];
        $fields[] = ['label' => __('IP-Address'), 'value' => (string) $details->getEventIp()];
        if ($forwarded = $details->getEventXForwardedIp()) {
            $fields[] = ['label' => __('X-Forwarded For'), 'value' => (string) $forwarded];
        }
        $error = (string) $event->getErrorMessage();
        if ($error !== '') {
            $fields[] = ['label' => __('Error Message'), 'value' => $error];
        }

        return [
            'title' => $details->getHeaderText(),
            'back' => $back,
            'sections' => [['label' => __('Admin User Data'), 'fields' => $fields]],
            'changes' => $this->grid !== [],
        ];
    }

    private function layout(ThemeInterface $theme): ?LegacyLayout
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_logging_details']);
        $update->load(['admin-1column', 'default', self::ACTION]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        return $layout;
    }

    private function onlyBackButton(LegacyLayout $layout, object $details, string $back): bool
    {
        $buttons = array_filter($layout->getAllBlocks(), static fn ($block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $details);
        if (count($buttons) !== 1) {
            return false;
        }
        $item = reset($buttons)->getButtonItem();

        return $item?->getButtonKey() === 'back_button' && rtrim((string) $item->getOnclick(), ';') === "setLocation('{$back}')";
    }

    /**
     * The original template's "Aggregated Information": the general ids, then one line per changed model.
     */
    private function information(mixed $info): string
    {
        if (is_bool($info)) {
            return $info ? 'true' : 'false';
        }
        if (!is_array($info)) {
            return (string) $info;
        }
        $lines = [];
        if (isset($info['general'])) {
            $lines[] = implode(', ', array_map('strval', (array) $info['general']));
        }
        foreach ((array) ($info['additional'] ?? []) as $models) {
            if (!is_array($models)) {
                continue;
            }
            $previous = null;
            foreach ($models as $modelId => $data) {
                $data = array_map(
                    static fn ($value): string => is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES) : (string) $value,
                    (array) $data
                );
                $lines[] = ($previous === $modelId ? '' : $modelId . ' : ') . implode(', ', $data);
                $previous = $modelId;
            }
        }

        return implode("\n", $lines);
    }

    private function baseClass(object $block): string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
    }
}
