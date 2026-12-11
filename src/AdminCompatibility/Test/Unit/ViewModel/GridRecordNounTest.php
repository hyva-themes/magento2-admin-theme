<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\ViewModel\GridRecordNoun;
use PHPUnit\Framework\TestCase;

class GridRecordNounTest extends TestCase
{
    public function testAPluralTitleNamesTheRecords(): void
    {
        $noun = new GridRecordNoun();

        self::assertSame('products', $noun->noun('Products'));
        self::assertSame('cart price rules', $noun->noun('Cart Price Rules'));
        self::assertSame('URL rewrites', $noun->noun('URL Rewrites'));
        self::assertSame('tax zones and rates', $noun->noun('Tax Zones and Rates'));
    }

    public function testOtherTitlesFallBackAndADeclaredNounWins(): void
    {
        $noun = new GridRecordNoun();

        self::assertNull($noun->noun('Feeds Management'));
        self::assertNull($noun->noun('Import History'));
        self::assertNull($noun->noun('Hyvä POS'));
        self::assertNull($noun->noun('Address'));
        self::assertNull($noun->noun('Role Assignment Audit Log'));
        self::assertNull($noun->noun('Products (2)'));
        self::assertSame('feeds', $noun->noun('Feeds Management', 'feeds'));
    }
}
