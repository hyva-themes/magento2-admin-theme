<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Magento\Framework\ObjectManager;

// Magento 2.4.7 added this interface; theme classes implement it so the application server resets their state.
// Magento 2.4.6 has neither the interface nor anything that calls _resetState(), so declare it only when missing.
// This file is loaded by registration.php and is not autoloaded or listed in the Composer class map.
if (!interface_exists('Magento\Framework\ObjectManager\ResetAfterRequestInterface')) {
    interface ResetAfterRequestInterface
    {
        /**
         * Resets mutable state and/or resources in objects that need to be cleaned after a response has been sent.
         *
         * @return void
         */
        public function _resetState(): void;
    }
}
