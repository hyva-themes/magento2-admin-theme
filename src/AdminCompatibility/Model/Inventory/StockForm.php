<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Inventory;

use Hyva\AdminCompatibility\Model\Form\InsertListing;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Model\Value;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\InventoryAdminUi\Controller\Adminhtml\Stock\Delete;
use Magento\InventoryAdminUi\Controller\Adminhtml\Stock\Edit;
use Magento\InventoryAdminUi\Ui\Component\Control\Stock\DeleteButton;
use Magento\InventoryAdminUi\Ui\Component\Control\Stock\SaveSplitButton;
use Magento\InventoryAdminUi\Ui\DataProvider\StockDataProvider;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryCatalogAdminUi\Ui\Component\AssignSources\Button;
use Magento\InventoryCatalogAdminUi\Ui\Component\AssignSources\Record;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventorySalesAdminUi\Ui\Component\Control\Stock\DeleteButton as SalesDeleteButton;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Psr\Log\LoggerInterface;

class StockForm implements RouteCapabilityInterface, ArgumentInterface
{
    private const FORM_NAMESPACE = 'inventory_stock_form';
    private const DATA_SOURCE = 'inventory_stock_form_data_source';
    private const SOURCE_LISTING = 'inventory_source_listing';
    private const DELETE_BUTTONS = [
        DeleteButton::class,
        SalesDeleteButton::class,
    ];

    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly InventorySources $inventory,
        private readonly SearchCriteriaBuilder $criteria,
        private readonly ButtonProviderFactory $buttons,
        private readonly UiFormFields $fields,
        private readonly InsertListing $insertListing,
        private readonly LoggerInterface $logger,
        private readonly StockDraft $draft
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        $action = $request->getFullActionName();
        $id = $request->getParam('stock_id');
        if (!$request instanceof Http || !$request->isGet() || $request->getParam('isAjax')
            || !$this->inventory->has(Edit::class) || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)
            || !in_array($action, ['inventory_stock_new', 'inventory_stock_edit'], true)
            || ($action === 'inventory_stock_new' ? $id !== null
                : (Value::id($id) === null))
        ) {
            return false;
        }
        if ($this->prepared === null) {
            try {
                $editor = $this->translate((int) $id);
                $this->prepared = $editor === null ? null : $this->draft->apply($request, (int) $id, $editor);
            } catch (\Throwable $error) {
                $this->logger->warning('Hyvä Admin could not prepare the inventory stock form.', ['exception' => $error]);
            }
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function translate(int $id): ?array
    {
        $form = $this->fields->create(self::FORM_NAMESPACE);
        if (!$form || $form->getData('config/dataScope') !== 'data') {
            return null;
        }
        $provider = $form->getContext()->getDataProvider();
        $save = $this->urls->getUrl('inventory/stock/save');
        if (!$provider instanceof StockDataProvider || $provider->getName() !== self::DATA_SOURCE
            || $provider->getRequestFieldName() !== 'stock_id' || $provider->getPrimaryFieldName() !== 'stock_id'
            || ($provider->getConfigData()['submit_url'] ?? null) !== $save
        ) {
            return null;
        }

        $buttons = $this->fields->config(self::FORM_NAMESPACE)['arguments']['data']['buttons'] ?? [];
        $deleteButton = $buttons['delete'] ?? '';
        if (array_diff(array_keys($buttons), ['back', 'reset', 'save', 'delete'])
            || ($buttons['back']['url'] ?? null) !== $this->urls->getUrl('inventory/stock/index')
            || ($buttons['save'] ?? null) !== SaveSplitButton::class
            || !in_array($deleteButton, self::DELETE_BUTTONS, true)
        ) {
            return null;
        }
        $record = $form->getDataSourceData()['data'] ?? [];
        if (($id && (int) ($record['general']['stock_id'] ?? 0) !== $id)
            || (!$id && $record) || array_diff(array_keys($record), ['general', 'sources', 'sales_channels'])
            || array_diff(array_keys($record['general']['extension_attributes'] ?? []), ['sales_channels'])
        ) {
            return null;
        }

        $groups = [];
        $sources = null;
        foreach ($form->getChildComponents() as $key => $component) {
            if ($key === self::DATA_SOURCE) {
                continue;
            }
            if (!$component instanceof Fieldset || $component->getData('config/dataScope') !== $key) {
                return null;
            }
            if ($key === 'sources') {
                $sources = $this->sourceAssignments($component, $record['sources'] ?? [], $id);
                continue;
            }
            if (!in_array($key, ['general', 'sales_channels'], true)) {
                return null;
            }
            $fields = $this->translateGroup($component, $record[$key] ?? [], $key);
            if ($fields === null) {
                return null;
            }
            $groups[(int) $component->getData('config/sortOrder')] = [
                'label' => (string) $component->getData('config/label'),
                'fields' => $fields,
            ];
        }
        if (!$groups || $sources === null) {
            return null;
        }
        ksort($groups);
        $delete = $id && $id !== $this->inventory->get(DefaultStockProviderInterface::class)->getId()
            && $this->authorization->isAllowed(Delete::ADMIN_RESOURCE)
            && $this->buttons->create($deleteButton)->getButtonData();

        return [
            'groups' => $groups,
            'sources' => $sources,
            'hidden' => $id ? [[
                'id' => 'inventory-stock-id', 'type' => 'hidden', 'name' => 'general[stock_id]', 'value' => $id,
                'disabled' => false, 'required' => false, 'notice' => '', 'validation' => [], 'omitUntouched' => false,
            ]] : [],
            'deletePost' => $delete ? [
                'url' => $this->urls->getUrl('inventory/stock/delete'),
                'label' => __('Delete Stock'),
                'prompt' => __('Are you sure you want to delete this stock?'),
                'fields' => ['stock_id' => $id],
            ] : null,
        ];
    }

    private function translateGroup(Fieldset $group, array $record, string $key): ?array
    {
        $fields = [];
        foreach ($group->getChildComponents() as $name => $field) {
            if (!$field instanceof Field || ($key === 'sales_channels' && $name !== 'website')) {
                return null;
            }
            $field->prepare();
            $config = $field->getData('config');
            $value = $this->fields->translate($config, $record, $key);
            if ($value === null || !($config['visible'] ?? true) || !empty($config['componentDisabled'])) {
                return null;
            }
            if ($key === 'sales_channels') {
                $allowed = array_column($value['options'], 'value');
                if ($value['type'] !== 'multiselect' || $value['disabled']
                    || array_diff($record['website'] ?? [], $allowed) || array_diff_key($record, ['website' => true])
                ) {
                    return null;
                }
                $value['notice'] = (string) __('Each website belongs to one stock. Selecting a website replaces its previous assignment. Unassigned websites use Default Stock.');
                $value['omitEmptySentinel'] = true;
            }
            $fields[$name] = $value;
        }

        return isset($fields[$key === 'general' ? 'name' : 'website']) ? $fields : null;
    }

    private function sourceAssignments(Fieldset $group, array $data, int $id): ?array
    {
        $children = $group->getChildComponents();
        $button = ($children['assign_sources_container'] ?? null)?->getChildComponents()['assign_sources_button'] ?? null;
        $rows = $children['assigned_sources'] ?? null;
        $record = $rows?->getChildComponents()['record'] ?? null;
        $modal = $children['assign_sources_modal'] ?? null;
        $map = $rows?->getData('js_config/map');
        if (count($children) !== 3 || !$button instanceof Button || !$record instanceof Record || !$modal instanceof Container
            || count($children['assign_sources_container']->getChildComponents()) !== 1
            || count($rows->getChildComponents()) !== 1
            || $rows->getData('config/component') !== 'Magento_InventoryAdminUi/js/stock/grid/dynamic-rows/assigned-sources'
            || $rows->getData('config/identificationProperty') !== 'source_code'
            || $rows->getData('js_config/identificationDRProperty') !== 'source_code'
            || !is_array($map) || count($map) !== 2
            || ($map['source_code'] ?? null) !== 'source_code' || ($map['name'] ?? null) !== 'name'
            || $record->getData('config/positionProvider') !== 'priority'
            || !$this->sourceRecordSupported($record)
            || array_diff_key($data, ['assigned_sources' => true])
        ) {
            return null;
        }
        $picker = $this->insertListing->translate(
            $button,
            $modal,
            self::FORM_NAMESPACE . '.' . self::FORM_NAMESPACE . '.' . $group->getName(),
            ['Magento_InventoryCatalogAdminUi/stock/assign-sources/button.html']
        );
        if ($picker === null || $picker['namespace'] !== self::SOURCE_LISTING || $picker['identity'] !== 'source_code'
            || $rows->getData('js_config/dataProvider') !== 'data.sources.' . $picker['scope']
        ) {
            return null;
        }
        $record->prepare();
        $remove = $record->getChildComponents()['actionDelete']->getData('config');
        $editable = $id !== $this->inventory->get(DefaultStockProviderInterface::class)->getId()
            && $this->authorization->isAllowed('Magento_InventoryApi::stock_source_link')
            && ($remove['visible'] ?? true) && empty($remove['disabled']);
        $canAssign = $editable && $picker['enabled'] && $this->authorization->isAllowed('Magento_InventoryApi::source');

        $assigned = [];
        foreach ($data['assigned_sources'] ?? [] as $source) {
            $code = $source['source_code'] ?? '';
            $priority = $source['priority'] ?? null;
            if (!is_string($code) || $code === '' || isset($assigned[$code])
                || !is_string($source['name'] ?? null) || !is_numeric($priority)
                || array_diff_key($source, array_flip(['source_code', 'name', 'stock_id', 'priority']))
            ) {
                return null;
            }
            $assigned[$code] = ['code' => $code, 'name' => $source['name'], 'priority' => (int) $priority];
        }
        $defaultSource = $this->inventory->get(DefaultSourceProviderInterface::class)->getCode();
        $available = $canAssign && $this->inventory->get(SourceRepositoryInterface::class)->getList(
            $this->criteria->addFilter('source_code', $defaultSource, 'neq')->setPageSize(1)->create()
        )->getTotalCount() > 0;

        return [
            'label' => (string) $group->getData('config/label'),
            'addLabel' => $picker['label'],
            'notice' => $picker['notice'],
            'editable' => $editable,
            'assignments' => array_values($assigned),
            'picker' => $available ? $picker + ['defaultSource' => $defaultSource] : null,
        ];
    }

    private function sourceRecordSupported(UiComponentInterface $record): bool
    {
        $fields = $record->getChildComponents();
        if (count($fields) !== 4
            || ($fields['actionDelete'] ?? null)?->getData('config/elementTmpl') !== 'Magento_InventoryCatalogAdminUi/stock/assign-sources/action-delete'
        ) {
            return false;
        }
        foreach (['source_code', 'name', 'priority'] as $key) {
            if (!($fields[$key] ?? null) instanceof Field || $fields[$key]->getData('config/dataScope') !== $key) {
                return false;
            }
        }

        return true;
    }
}
