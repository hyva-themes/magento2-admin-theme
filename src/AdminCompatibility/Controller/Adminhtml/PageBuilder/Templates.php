<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\PageBuilder;

use Magento\Backend\App\Action;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\PageBuilder\Ui\Component\Listing\Columns\PreviewImage;
use Magento\PageBuilder\Ui\Component\Template\DataProvider;
use Magento\Ui\Component\Listing\Columns;
use Psr\Log\LoggerInterface;

class Templates extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_PageBuilder::template_apply';
    public const LISTING_RESOURCE = 'Magento_Backend::content';
    private const PAGE_SIZE = 16;

    public function __construct(
        Action\Context $context,
        private readonly UiComponentFactory $components,
        private readonly FilterBuilder $filters,
        private readonly ScopeConfigInterface $config,
        private readonly JsonFactory $json,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed(self::LISTING_RESOURCE);
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        if (!$this->config->isSetFlag('cms/pagebuilder/enabled')) {
            return $result->setHttpResponseCode(404)->setData([]);
        }

        $request = $this->getRequest();
        $id = filter_var($request->getParam('id', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $page = filter_var($request->getParam('page', 1), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        $search = $request->getParam('search', '');
        $type = $request->getParam('created_for', '');
        if ($id === false || $page === false || !is_string($search) || strlen($search) > 200 || !is_string($type)) {
            return $result->setHttpResponseCode(400)->setData([]);
        }

        try {
            $listing = $this->components->create('pagebuilder_stage_template_grid');
            $provider = $listing->getContext()->getDataProvider();
            $resource = $provider->getConfigData()['aclResource'] ?? null;
            if (!is_string($resource) || !$this->_authorization->isAllowed($resource)) {
                return $result->setHttpResponseCode(403)->setData([]);
            }
            $columns = $listing->getComponent('columns');
            $preview = $columns instanceof Columns ? $columns->getComponent('preview_image') : null;
            $createdFor = $columns instanceof Columns ? $columns->getComponent('created_for') : null;
            if (!$provider instanceof DataProvider || !$preview instanceof PreviewImage || !$createdFor
                || $columns->getComponent('ids')?->getData('config/indexField') !== 'template'
            ) {
                return $result->setHttpResponseCode(422)->setData([]);
            }

            if ($id > 0) {
                $provider->setLimit(1, 1);
                $provider->addFilter($this->filters->setField('template_id')->setConditionType('eq')->setValue($id)->create());
                $row = $provider->getData()['items'][0] ?? [];
                return (int) ($row['template_id'] ?? 0) === $id && is_string($row['template'] ?? null) && $row['template'] !== ''
                    ? $result->setData(['id' => $id, 'template' => $row['template']])
                    : $result->setHttpResponseCode(404)->setData([]);
            }

            $createdFor->prepare();
            $types = $createdFor->getData('config/options');
            if (!is_array($types) || ($type !== '' && !in_array($type, array_column($types, 'value'), true))) {
                return $result->setHttpResponseCode(400)->setData([]);
            }
            if (trim($search) !== '') {
                $provider->addFilter($this->filters->setField('fulltext')->setConditionType('fulltext')->setValue(trim($search))->create());
            }
            if ($type !== '') {
                $provider->addFilter($this->filters->setField('created_for')->setConditionType('eq')->setValue($type)->create());
            }

            $provider->addOrder('template_id', 'ASC');
            $provider->setLimit($page, self::PAGE_SIZE);
            $preview->prepare();
            $data = $preview->prepareDataSource(['data' => $provider->getData()])['data'];
            $items = [];
            foreach ($data['items'] as $row) {
                $items[] = [
                    'id' => (int) $row['template_id'],
                    'name' => (string) $row['name'],
                    'type' => (string) $row['created_for'],
                    'thumbnail' => $row['preview_image'] ? (string) $row['preview_image_src'] : '',
                ];
            }
            return $result->setData(['items' => $items, 'types' => $types, 'more' => $data['totalRecords'] > $page * self::PAGE_SIZE]);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento Page Builder template chooser.', ['exception' => $error]);
            return $result->setHttpResponseCode(422)->setData([]);
        }
    }
}
