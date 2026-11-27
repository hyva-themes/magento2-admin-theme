<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\PageCache\Block\System\Config\Form\Field\Export;
use Magento\PageCache\Controller\Adminhtml\PageCache\ExportVarnishConfig;

class VarnishExport implements FieldRendererInterface
{
    public function __construct(
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof Export || !in_array($renderer->getVarnishVersion(), [6, 7], true)) {
            return null;
        }
        $version = $renderer->getVarnishVersion();
        if (!$this->authorization->isAllowed(ExportVarnishConfig::ADMIN_RESOURCE)) {
            return $field + ['visible' => false];
        }

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'actionLink',
            'label' => __('Export VCL for Varnish %1', $version),
            'url' => $this->url->getUrl('adminhtml/pagecache/exportVarnishConfig', [
                'website' => $form->getRequest()->getParam('website'),
                'varnish' => $version,
            ]),
        ]);
    }
}
