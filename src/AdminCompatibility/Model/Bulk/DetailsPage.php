<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Bulk;

use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminCompatibility\Model\Grid\UiExports;
use Hyva\AdminCompatibility\Model\Grid\UiListing;
use Hyva\AdminCompatibility\Plugin\BulkOperationAccess;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\AsynchronousOperations\Block\Adminhtml\Bulk\Details\BackButton;
use Magento\AsynchronousOperations\Block\Adminhtml\Bulk\Details\RetryButton;
use Magento\AsynchronousOperations\Ui\Component\Operation\DataProvider;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\ExportButton;
use Magento\Ui\Component\Form;
use Psr\Log\LoggerInterface;

class DetailsPage implements ArgumentInterface, RouteCapabilityInterface, SourceInterface
{
    private array $prepared = [];
    private array $grid = [];

    public function __construct(
        private readonly OperationAccess $access,
        private readonly UiComponentFactory $components,
        private readonly FilterBuilder $filters,
        private readonly RetryButton $retryButton,
        private readonly UrlInterface $urls,
        private readonly TimezoneInterface $timezone,
        private readonly UiListing $retriable,
        private readonly UiListing $failed,
        private readonly UiExports $exports,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        $uuid = $request->getParam('uuid');
        if (!$request instanceof Http || !$request->isGet() || !$this->access->allows($uuid)) {
            return false;
        }
        if ($this->prepared) {
            return true;
        }

        try {
            $summary = $this->summary($uuid);
            if ($summary === null) {
                return false;
            }
            $sections = [];
            if ($summary['failed_retriable']) {
                $sections['retry'] = __('Items to Retry');
            }
            if ($summary['failed_not_retriable']) {
                $sections['failed'] = __('Items That Can’t Be Updated');
            }
            $section = $request->getParam('section') ?? array_key_first($sections);
            if ($section !== null && (!is_string($section) || !in_array($section, ['retry', 'failed'], true))) {
                return false;
            }
            if ($section !== null && !isset($sections[$section])) {
                $section = array_key_first($sections);
            }
            $retry = $section === 'retry' ? $this->retry($request, $uuid) : [];
            if ($retry === null || ($section === 'failed' && !$this->prepareFailed($request, $uuid))) {
                return false;
            }
            $tabs = [];
            foreach ($sections as $id => $label) {
                $tabs[$id] = ['label' => $label, 'url' => $this->urls->getUrl('bulk/bulk/details', ['uuid' => $uuid, 'section' => $id])];
            }
            $this->prepared = ['summary' => $summary['fields'], 'tabs' => $tabs, 'section' => $section, 'retry' => $retry,
                'back' => $this->urls->getUrl('bulk/index/index')];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento bulk operation details.', ['exception' => $error]);
        }

        return $this->prepared !== [];
    }

    public function getPrepared(): array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return $this->grid;
    }

    private function summary(string $uuid): ?array
    {
        $form = $this->components->create('bulk_details_form');
        $general = $form->getComponent('general');
        $provider = $form->getContext()->getDataProvider();
        if (!$form instanceof Form || !$general || !$provider instanceof DataProvider
            || !StockClass::is($provider, DataProvider::class)
            || $provider->getPrimaryFieldName() !== 'uuid' || $provider->getRequestFieldName() !== 'uuid'
            || ($provider->getConfigData()['submit_url'] ?? null) !== $this->urls->getUrl('bulk/bulk/retry')
            || $form->getData('buttons') !== ['save' => RetryButton::class, 'back' => BackButton::class]
            || array_diff(array_keys($form->getChildComponents()), [
                'bulk_details_form_data_source', 'general', 'retriable_operations', 'failed_operations',
            ]) || array_keys($general->getChildComponents()) !== ['description', 'summary', 'start_time']
        ) {
            return null;
        }
        $provider->addFilter($this->filters->setField('uuid')->setValue($uuid)->create());
        $summary = $provider->getData()[$uuid] ?? [];
        if (($summary['uuid'] ?? null) !== $uuid) {
            return null;
        }
        $fields = [];
        foreach ($general->getChildComponents() as $name => $field) {
            $template = $name === 'start_time' ? 'ui/form/element/textDate' : 'ui/form/element/text';
            if ($field->getData('config/elementTmpl') !== $template || !$field->getData('config/label')) {
                return null;
            }
            $fields[$name] = ['label' => $field->getData('config/label'), 'value' => (string) ($summary[$name] ?? '')];
        }
        $fields['start_time']['value'] = $this->timezone->formatDateTime(
            new \DateTimeImmutable($fields['start_time']['value'], new \DateTimeZone('UTC')),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::MEDIUM
        );

        return ['fields' => $fields, 'failed_retriable' => $summary['failed_retriable'],
            'failed_not_retriable' => $summary['failed_not_retriable']];
    }

    private function retry(Http $request, string $uuid): ?array
    {
        $paging = $request->getParam('paging');
        try {
            $request->setParam('paging', ['current' => 1, 'pageSize' => 999]);
            if (!$this->retriable->prepare($request)) {
                return null;
            }
        } finally {
            $request->setParam('paging', $paging);
        }

        $grid = $this->retriable->getGrid();
        $button = $this->retryButton->getButtonData();
        if ($grid['total'] !== count($grid['items']) || array_keys($grid['columns']) !== ['result_message', 'records_qty']
            || !$button || ($button['data_attribute']['mage-init']['button']['event'] ?? null) !== 'save'
        ) {
            return null;
        }
        $codes = array_filter(array_column($grid['items'], 'error_code'), static fn ($code): bool =>
            is_int($code) || (is_string($code) && preg_match('/\A-?\d{1,5}\z/', $code)));
        return [
            'uuid' => $uuid,
            'rows' => $grid['items'],
            'columns' => $grid['columns'],
            'codes' => $this->access->retryableCodes($uuid, $codes),
            'label' => $button['label'],
            'url' => $this->urls->getUrl('bulk/bulk/retry', ['_query' => [BulkOperationAccess::NATIVE_RETRY => '1']]),
        ];
    }

    private function prepareFailed(RequestInterface $request, string $uuid): bool
    {
        if (!$this->failed->prepare($request)) {
            return false;
        }
        $component = $this->components->create('failed_operation_listing');
        $export = $component->getComponent('listing_top')?->getComponent('export_button');
        if (!$export instanceof ExportButton || $export->getData('config/additionalParams') !== ['uuid' => '${ $.provider}:params.uuid']) {
            return false;
        }
        $export->setData('config', array_replace($export->getData('config'), ['additionalParams' => ['uuid' => '*']]));
        $export->prepare();
        $links = $this->exports->translate($export, 'failed_operation_listing', ['uuid' => $uuid]);
        if (!$links) {
            return false;
        }
        $grid = $this->failed->getGrid();
        $adminBase = rtrim($this->urls->getBaseUrl(), '/') . '/' . $this->urls->getAreaFrontName() . '/';
        foreach ($grid['items'] as &$row) {
            $link = is_string($row['link'] ?? null) ? $row['link'] : '';
            if (!str_starts_with($link, $adminBase) || preg_match('~[\x00-\x20\x7f\\\\]~', $link)) {
                $link = '';
            }
            $row['id'] = ['url' => $link, 'label' => (string) $row['id'], 'code' => ''];
        }
        unset($row);
        $this->grid = array_replace($grid, [
            'routeParams' => ['uuid' => $uuid, 'section' => 'failed'],
            'exports' => $links,
        ]);

        return true;
    }
}
