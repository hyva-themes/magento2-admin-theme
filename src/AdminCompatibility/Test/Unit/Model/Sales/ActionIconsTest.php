<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\ActionIcons;
use PHPUnit\Framework\TestCase;

class ActionIconsTest extends TestCase
{
    public function testStockButtonsHaveIconsAndModulesNameTheirOwn(): void
    {
        $icons = new ActionIcons([
            'vendor_fraud_review' => 'menu/eye',
            'order_reorder' => '',
            'vendor_bad' => '../secret',
        ]);

        self::assertSame(
            [
                ['key' => 'order-view-hold-button', 'icon' => 'compatibility/pause'],
                ['key' => 'send_notification', 'icon' => 'menu/mail'],
                ['key' => 'vendor_fraud_review', 'icon' => 'menu/eye'],
                ['key' => 'order_reorder', 'icon' => null],
                ['key' => 'vendor_bad', 'icon' => null],
                ['key' => 'unknown', 'icon' => null],
                ['label' => 'No key', 'icon' => null],
            ],
            $icons->apply([
                ['key' => 'order-view-hold-button'],
                ['key' => 'send_notification'],
                ['key' => 'vendor_fraud_review'],
                ['key' => 'order_reorder'],
                ['key' => 'vendor_bad'],
                ['key' => 'unknown'],
                ['label' => 'No key'],
            ])
        );
    }
}
