<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\ProviderRemainder;
use PHPUnit\Framework\TestCase;
use stdClass;

class ProviderRemainderTest extends TestCase
{
    public function testPostsValuesWithoutAFieldAsMagentosFormClientSerializesThem(): void
    {
        $inputs = (new ProviderRemainder())->inputs([
            'product' => [
                'name' => 'Chair',
                'vendor_hidden' => 'kept',
                'vendor_nested' => ['a' => '1', 'b' => ['c' => '2']],
                'vendor_list' => ['first', 'second'],
                'vendor_flag' => true,
                'vendor_off' => false,
                'vendor_number' => 7,
                'vendor_decimal' => 1.5,
                'vendor_empty' => '',
                'vendor_null' => null,
                'vendor_none' => [],
            ],
            'vendor_top' => 'top',
        ], ['product[name]' => true], ['product']);

        self::assertSame([
            'product[vendor_hidden]' => 'kept',
            'product[vendor_nested][a]' => '1',
            'product[vendor_nested][b][c]' => '2',
            'product[vendor_list][0]' => 'first',
            'product[vendor_list][1]' => 'second',
            'product[vendor_flag]' => 'true',
            'product[vendor_off]' => 'false',
            'product[vendor_number]' => '7',
            'product[vendor_decimal]' => '1.5',
            'product[vendor_empty]' => '',
            'vendor_top' => 'top',
        ], $inputs);
    }

    public function testAUnitThePagePostsInAnyFormIsLeftToThePage(): void
    {
        $remainder = new ProviderRemainder();
        $data = [
            'product' => [
                'name' => 'From the provider',
                'stock_data' => ['qty' => '5', 'manage_stock' => '1'],
                'links_title' => 'Links',
                'vendor' => 'kept',
            ],
            'links' => ['related' => [['id' => '3']]],
            'bundle_options' => ['bundle_options' => [['option_id' => '1']]],
            'title' => 'Page',
            'vendor_top' => 'kept',
        ];

        $inputs = $remainder->inputs(
            $data,
            // A rendered field wins; a structure the page posts below a unit also owns the unit.
            [
                'product[name]' => true,
                'product[stock_data][qty]' => true,
                'title' => true,
                'bundle_options[bundle_options][0][option_id]' => true,
            ],
            ['product'],
            ['links', 'product[links_title]']
        );

        self::assertSame(['product[vendor]' => 'kept', 'vendor_top' => 'kept'], $inputs);
    }

    public function testAValueWithoutAFormRepresentationIsRefused(): void
    {
        $remainder = new ProviderRemainder();

        self::assertNull($remainder->inputs(['vendor' => new stdClass()], []));
        self::assertNull($remainder->inputs(['vendor' => ['bad]key' => '1']], []));
        $deep = 'leaf';
        for ($level = 0; $level <= ProviderRemainder::MAX_DEPTH; $level++) {
            $deep = ['level' => $deep];
        }
        self::assertNull($remainder->inputs(['vendor' => $deep], []));
        self::assertSame([], $remainder->inputs(['vendor' => new stdClass()], ['vendor' => true]));
    }
}
