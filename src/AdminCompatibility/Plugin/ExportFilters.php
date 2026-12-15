<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\ExportFields;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Template;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\Layout;
use Magento\ImportExport\Block\Adminhtml\Export\Filter;
use Psr\Log\LoggerInterface;

class ExportFilters
{
    public function __construct(
        private readonly RawFactory $result,
        private readonly ExportFields $fields,
        private readonly LoggerInterface $logger
    ) {
    }

    public function render(Layout $result, mixed $entity): ResultInterface
    {
        $response = $this->result->create()->setHeader('Cache-Control', 'private, no-store', true);
        try {
            $layout = $result->getLayout();
            $filter = $layout->getBlock('export.filter');
            if (is_string($entity) && $filter instanceof Filter
                && StockClass::is($filter, Filter::class)
                && ($attributes = $this->fields->attributes($filter, $entity)) !== null
            ) {
                $html = $layout->createBlock(Template::class)->setTemplate('Hyva_AdminCompatibility::transfer/export-attributes.phtml')
                    ->setData('attributes', $attributes)->toHtml();
                return $response->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
                    ->setHeader('X-Hyva-Admin-Export', 'attributes', true)->setContents($html);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the export attribute filters.', ['exception' => $error]);
        }

        return $response->setHttpResponseCode(422);
    }
}
