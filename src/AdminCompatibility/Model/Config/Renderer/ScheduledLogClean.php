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
use Magento\ScheduledImportExport\Block\Adminhtml\System\Config\Clean;

/**
 * Scheduled Import/Export **Clean Now**: Magento's button opens the original log cleaning action.
 */
class ScheduledLogClean implements FieldRendererInterface
{
    private const RESOURCE = 'Magento_ScheduledImportExport::magento_scheduled_operation';

    public function __construct(
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (!$element->getRenderer() instanceof Clean) {
            return null;
        }
        if (!$this->authorization->isAllowed(self::RESOURCE)) {
            return $field + ['visible' => false];
        }

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'actionLink',
            'label' => __('Clean Now'),
            'scopeLabel' => '',
            'canInherit' => false,
            'url' => $this->url->getUrl('adminhtml/scheduled_operation/logClean', [
                'section' => $form->getRequest()->getParam('section'),
            ]),
        ]);
    }
}
