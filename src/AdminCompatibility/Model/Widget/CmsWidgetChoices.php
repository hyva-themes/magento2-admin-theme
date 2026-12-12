<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Cms\Block\Adminhtml\Block\Widget\Chooser as BlockChooser;
use Magento\Cms\Block\Adminhtml\Page\Widget\Chooser as PageChooser;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Widget\Controller\Adminhtml\Widget\Instance;

class CmsWidgetChoices
{
    private const CHOOSERS = ['block' => BlockChooser::class, 'page' => PageChooser::class];
    private const PAGE_SIZE = 20;

    public function __construct(
        private readonly Http $request,
        private readonly LayoutFactory $layouts,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function read(string $kind): ?array
    {
        $title = $this->request->getParam('title', '');
        $identifier = $this->request->getParam('identifier', '');
        $status = $this->request->getParam('status', '1');
        $page = $this->request->getParam('choice_page', '1');
        if (!is_string($title) || strlen($title) > 255 || !is_string($identifier) || strlen($identifier) > 255
            || !in_array($status, ['1', '0', ''], true) || !is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page)
        ) {
            return null;
        }

        return $this->find($kind, [
            'chooser_title' => trim($title), 'chooser_identifier' => trim($identifier), 'chooser_is_active' => $status,
        ], (int) $page);
    }

    public function selected(string $kind, string $id): ?array
    {
        if ($id === '') {
            return [];
        }
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/', $id)) {
            return null;
        }
        $result = $this->find($kind, ['chooser_id' => $id, 'chooser_is_active' => ''], 1);
        if ($result === null) {
            return null;
        }
        foreach ($result['items'] as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }

        return ['id' => $id, 'title' => (string) __('Unavailable'), 'identifier' => '', 'enabled' => false];
    }

    private function find(string $kind, array $filter, int $page): ?array
    {
        $class = self::CHOOSERS[$kind] ?? null;
        if (!$class || !$this->authorization->isAllowed(Instance::ADMIN_RESOURCE)) {
            return null;
        }

        $grid = $this->layouts->create()->createBlock($class, 'hyva.admin.widget.cms.chooser', ['data' => ['id' => 'hyva-widget-cms']]);
        if (!StockClass::is($grid, $class)
            || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml'
        ) {
            return null;
        }
        $params = [
            $grid->getVarNameFilter() => $filter,
            $grid->getVarNameLimit() => self::PAGE_SIZE,
            $grid->getVarNamePage() => $page,
            $grid->getVarNameSort() => 'chooser_id',
            $grid->getVarNameDir() => 'asc',
        ];
        $original = array_intersect_key($this->request->getUserParams(), $params) + array_fill_keys(array_keys($params), null);
        try {
            $this->request->setParams($params);
            $grid->setTemplate('')->toHtml();
            $collection = $grid->getCollection();
            $items = [];
            foreach ($collection->getItems() as $item) {
                $items[] = [
                    'id' => (string) $item->getId(), 'title' => (string) $item->getTitle(),
                    'identifier' => (string) $item->getIdentifier(), 'enabled' => (bool) $item->isActive(),
                ];
            }
            $total = (int) $collection->getSize();

            return ['items' => $items, 'pages' => max(1, (int) ceil($total / self::PAGE_SIZE))];
        } finally {
            $this->request->setParams($original);
        }
    }
}
