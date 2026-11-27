<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\BulkInventory\GridSelection;
use Hyva\AdminCompatibility\Model\BulkInventory\Selection;
use Hyva\AdminCompatibility\Model\BulkInventory\Sources;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\PostPageCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Template as BackendTemplate;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\InventoryCatalogAdminUi\Controller\Adminhtml\Source\BulkAssign;
use Magento\InventoryCatalogAdminUi\ViewModel\SourcesSelection;
use Psr\Log\LoggerInterface;

class BulkInventoryPage implements PostPageCapabilityInterface, ArgumentInterface
{
    private const ASSIGN = 'inventorycatalog_source_bulkassign';
    private const UNASSIGN = 'inventorycatalog_source_bulkunassign';
    private const TRANSFER = 'inventorycatalog_inventory_bulktransfer';
    public const ACTIONS = [self::ASSIGN, self::UNASSIGN, self::TRANSFER];
    private const ROUTES = [
        self::ASSIGN => ['assign', 'inventorycatalog/source/bulkAssign', 'inventory-bulk-source-assignment-selection'],
        self::UNASSIGN => ['unassign', 'inventorycatalog/source/bulkUnassign', 'inventory-bulk-source-unassignment-selection'],
        self::TRANSFER => ['transfer', 'inventorycatalog/inventory/bulkTransfer', 'inventory-bulk-inventory-transfer'],
    ];
    private const INVENTORY = 'Magento_InventoryCatalogAdminUi::';

    private bool $controllerReady = false;
    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly GridSelection $gridSelection,
        private readonly Selection $selection,
        private readonly Sources $sources,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(ResultFactory $factory, $type, array $arguments = []): ?array
    {
        if ($type !== ResultFactory::TYPE_PAGE || !in_array(strtolower($this->request->getFullActionName()), self::ACTIONS, true)) {
            return null;
        }
        $this->controllerReady = true;
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$type, ['isIsolated' => true] + $arguments] : null;
    }

    public function acceptsPostPage(Http $request): bool
    {
        return $request->getParam('namespace') === 'product_listing' && !$request->isAjax();
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->controllerReady || !$request instanceof Http || !$request->isPost() || !$this->acceptsPostPage($request)
            || !$this->authorization->isAllowed(BulkAssign::ADMIN_RESOURCE)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        $action = strtolower($request->getFullActionName());
        $grid = $this->gridSelection->prepare($request);
        $skus = $this->selection->getSkus();
        if (!isset(self::ROUTES[$action]) || $grid === null || !$skus) {
            return false;
        }
        try {
            $this->prepared = $this->prepareEditor($theme, $action, $grid, $skus);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento bulk inventory operation.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareEditor(ThemeInterface $theme, string $action, array $grid, array $skus): ?array
    {
        [$mode, $route, $name] = self::ROUTES[$action];
        $args = ['theme' => $theme, 'cacheSuffix' => 'hyva_admin_bulk_inventory'];
        $declaration = $this->updates->create($args);
        $declaration->load([$action]);
        if ($declaration->asSimplexml()->xpath('//head|//uiComponent|//move')) {
            return null;
        }
        $update = $this->updates->create($args);
        $update->load(['admin-1column', 'default', $action]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $transfer = $mode === 'transfer';
        $notice = $layout->getBlock($mode === 'unassign' ?
            'inventory-bulk-source-unassignment-notice' : 'inventory-bulk-source-assignment-notice');
        $field = $layout->getBlock($name);
        $viewModel = $field?->getData('view_model');
        $submit = $route . 'Post';
        $label = $field?->getData('button_title');
        if (!$field instanceof Template || !in_array($field::class, [Template::class, BackendTemplate::class,
                Template::class . '\\Interceptor', BackendTemplate::class . '\\Interceptor'], true)
            || $layout->getChildNames('content') !== [$name] || $layout->getChildNames('left')
            || array_diff($layout->getChildNames('page.main.actions'), ['page.actions.toolbar'])
            || $layout->getChildNames('page.actions.toolbar')
            || $field->getTemplate() !== self::INVENTORY . ($transfer ? 'inventory_transfer.phtml' : 'source_selection.phtml')
            || !$viewModel instanceof SourcesSelection
            || !in_array($viewModel::class, [SourcesSelection::class, SourcesSelection::class . '\\Interceptor'], true)
            || $field->getData('submit_url') !== $submit || !is_string($label) || $label === ''
            || (!$transfer && ($field->getData('show_only_assigned_sources') !== ($mode === 'unassign')
                || !$notice instanceof Template || $notice->getTemplate() !== self::INVENTORY . $mode . '_notice.phtml'
                || $layout->getChildNames($name) !== [$notice->getNameInLayout()]))
            || ($transfer && $layout->getChildNames($name))
            || $viewModel->getProductsCount() !== count($skus)
        ) {
            return null;
        }
        $choices = $this->sources->getChoices($viewModel, $mode);
        $canTransfer = $transfer && count(array_unique(array_merge(
            array_column($choices['origin'], 'value'),
            array_column($choices['destination'], 'value')
        ))) > 1 && $choices['origin'] && $choices['destination'];

        return [
            'mode' => $mode,
            'label' => __($label),
            'choices' => $choices,
            'canProceed' => $transfer ? $canTransfer : (bool) $choices['sources'],
            'productCount' => count($skus),
            'intent' => $this->selection->create($mode, $skus),
            'action' => $field->getUrl($submit),
            'back' => $this->urls->getUrl('catalog/product/index', ['_query' => $grid['query']]),
            'original' => $field->getUrl($route, ['_query' => [SelectTheme::LEGACY_PARAM => 1]]),
            'originalFields' => $grid['fields'],
        ];
    }
}
