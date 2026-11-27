<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Grid;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Paypal\Block\Adminhtml\Billing\Agreement;
use Magento\Paypal\Block\Adminhtml\Billing\Agreement\Grid as AgreementGrid;
use Magento\Paypal\Block\Adminhtml\Settlement\Report;

class PaypalListing extends LegacyListing
{
    protected function supportsLayout(LegacyLayout $layout, Grid $grid): bool
    {
        $parent = $layout->getParentName($grid->getNameInLayout());
        $container = $parent ? $layout->getBlock($parent) : false;
        $agreement = $grid instanceof AgreementGrid;
        $expected = $agreement ? Agreement::class : Report::class;
        if (!$container || ($container instanceof InterceptorInterface ? get_parent_class($container) : $container::class) !== $expected
            || $container->getTemplate() !== 'Magento_Backend::widget/grid/container.phtml'
            || $layout->getChildNames('content') !== [$parent] || !parent::supportsLayout($layout, $grid)
        ) {
            return false;
        }

        foreach ($layout->getAllBlocks() as $block) {
            if (!$block instanceof ToolbarButton || $block->getContext() !== $container) {
                continue;
            }
            $item = $block->getButtonItem();
            $message = $container->escapeJs($container->escapeHtml(__(
                'We are connecting to the PayPal SFTP server to retrieve new reports. Are you sure you want to continue?'
            )));
            $fetch = $container->getUrl('paypal/paypal_reports/fetch');
            if ($agreement || $item?->getButtonKey() !== 'fetch_button'
                || $item->getOnclick() !== "confirmSetLocation('{$message}', '{$fetch}')"
            ) {
                return false;
            }
        }

        $grid->setData('row_link_label', __('View'));
        if ($agreement) {
            $grid->setUseAjax(false);
        }

        return true;
    }
}
