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
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\OfflineShipping\Block\Adminhtml\Form\Field\Export;
use Magento\OfflineShipping\Block\Adminhtml\Form\Field\Import;

class TableRates implements FieldRendererInterface
{
    public function __construct(private readonly UrlInterface $url)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $conditionId = 'carriers_tablerate_condition_name';
        $condition = $form->getForm()->getElement($conditionId);
        if (!$condition || $form->getScope() !== PreparedForm::SCOPE_WEBSITES) {
            return null;
        }
        $field['widget'] = ['kind' => 'tableRates', 'conditionId' => $conditionId];
        if ($element instanceof Import) {
            return array_replace($field, [
                'type' => 'file',
                'controlBlock' => 'tableRatesImport',
                'importVersion' => (string) time(),
            ]);
        }
        if (!$element instanceof Export) {
            return null;
        }

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'tableRatesExport',
            'url' => $this->url->getUrl('adminhtml/system_config/exportTablerates', [
                'section' => 'carriers',
                'website' => $form->getScopeId(),
                '_query' => ['conditionName' => (string) $condition->getValue()],
            ]),
        ]);
    }
}
