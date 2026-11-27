<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Widget;

use Hyva\AdminCompatibility\Model\Widget\InlineWidgetValues;
use Hyva\AdminCompatibility\Model\Widget\WidgetFields;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\View\Result\LayoutFactory;
use Magento\Newsletter\Controller\Adminhtml\Template;
use Magento\Widget\Block\Adminhtml\Widget\Options as WidgetOptions;
use Magento\Widget\Controller\Adminhtml\Widget\LoadOptions;
use Magento\Widget\Model\Widget;
use Psr\Log\LoggerInterface;

class Options extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = LoadOptions::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly LayoutFactory $layouts,
        private readonly Widget $widget,
        private readonly WidgetFields $fields,
        private readonly InlineWidgetValues $values,
        private readonly JsonFactory $json,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $email = $request->getParam('email_compatible');
        if ($email !== null && ($email !== '1' || !$this->_authorization->isAllowed(Template::ADMIN_RESOURCE))) {
            return $result->setHttpResponseCode(403)->setData([]);
        }
        try {
            if ($request->isPost()) {
                $saved = $this->values->read($request->getPostValue('directive'));
                if ($saved === null) {
                    return $result->setHttpResponseCode(422)->setData([]);
                }
            } else {
                $saved = ['type' => $request->getParam('type'), 'values' => []];
            }
            $type = $saved['type'];
            $config = is_string($type) && $type !== '' ? $this->widget->getWidgetByClassType($type) : null;
            if (!$config || ($email !== null && ($config['is_email_compatible'] ?? '') !== '1')) {
                return $result->setHttpResponseCode($request->isPost() ? 422 : 400)->setData([]);
            }

            $page = $this->layouts->create(['isIsolated' => true]);
            $page->addHandle('hyva_admin_inline_widget_fields');
            $layout = $page->getLayout();
            $block = $layout->getBlock('hyva.admin.inline.widget.fields');
            $fields = $this->fields->insertion(
                $layout->createBlock(WidgetOptions::class),
                $type,
                $config['parameters'] ?? [],
                $saved['values']
            );
            if ($block && $fields !== null) {
                return $result->setData(['html' => $block->setData('fields', $fields)->toHtml(), 'type' => $type]);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento widget insertion options.', ['exception' => $error]);
        }

        return $result->setHttpResponseCode(422)->setData([]);
    }
}
