<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model;

use Hyva\AdminFoundation\Model\StockClass;
use Hyva\AdminFoundation\Test\Unit\Model\Fixture\StockBlock;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class StockClassTest extends TestCase
{
    public function testMatchesTheClassAndItsInterceptorOnly(): void
    {
        self::assertTrue(StockClass::is(new DataObject(), DataObject::class));
        self::assertTrue(StockClass::is(new StockBlock\Interceptor(), StockBlock::class));
        self::assertFalse(StockClass::is(new StockBlock(), DataObject::class), 'a subclass is not stock');
        self::assertFalse(StockClass::is(null, DataObject::class));
        self::assertFalse(StockClass::is(DataObject::class, DataObject::class));
    }

    public function testOfNamesTheInterceptedClass(): void
    {
        self::assertSame(StockBlock::class, StockClass::of(new StockBlock\Interceptor()));
        self::assertSame(StockBlock::class, StockClass::of(new StockBlock()));
    }
}
