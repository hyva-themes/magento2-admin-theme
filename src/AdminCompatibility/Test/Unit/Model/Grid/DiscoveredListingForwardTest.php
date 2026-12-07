<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use PHPUnit\Framework\TestCase;

class DiscoveredListingForwardTest extends TestCase
{
    public function testAForwardRemembersTheResourceOfTheForwardingController(): void
    {
        $listing = new DiscoveredListing();
        $listing->recordController('vendor_report_index', 'Vendor_Module::report');
        $listing->recordController('vendor_report_view', 'Vendor_Module::report');

        self::assertSame('Vendor_Module::report', $listing->getForwardingResource('vendor_report_index'));
        self::assertNull($listing->getForwardingResource('vendor_report_other'));
        self::assertSame('Vendor_Module::report', $listing->getResource('vendor_report_view'));
    }

    public function testASingleDispatchHasNoForwardingController(): void
    {
        $listing = new DiscoveredListing();
        $listing->recordController('vendor_report_view', 'Vendor_Module::report');

        self::assertNull($listing->getForwardingResource('vendor_report_view'));
        self::assertNull($listing->getForwardingResource(''));
    }
}
