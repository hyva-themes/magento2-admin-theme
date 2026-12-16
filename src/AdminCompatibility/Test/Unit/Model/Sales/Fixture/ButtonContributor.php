<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales\Fixture;

use Magento\Backend\Block\Widget\Container;

/**
 * Another module's toolbar block that only adds a button, as an extension adds one to the page toolbar.
 */
class ButtonContributor extends Container
{
    /**
     * @return void
     */
    protected function _construct()
    {
        $this->addButton('vendor_print', ['label' => __('Print'), 'onclick' => "setLocation('#')"]);
        parent::_construct();
    }
}
