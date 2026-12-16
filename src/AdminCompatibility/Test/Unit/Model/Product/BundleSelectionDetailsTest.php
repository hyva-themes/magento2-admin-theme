<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\BundleSelectionDetails;
use Hyva\AdminCompatibility\Model\Product\LinkedProductDetails;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class BundleSelectionDetailsTest extends TestCase
{
    public function testOptionsWithoutSelectionsAreReturnedUnchanged(): void
    {
        $linked = $this->createMock(LinkedProductDetails::class);
        $linked->expects($this->never())->method('apply');
        $details = new BundleSelectionDetails($linked, $this->createMock(PriceCurrencyInterface::class));

        $options = [['option_id' => '1', 'bundle_selections' => []], ['option_id' => '2']];

        $this->assertSame($options, $details->apply($options, []));
    }

    public function testAddsDetailsPriceAndSpecialPriceToEverySelectionKeepingItsKeys(): void
    {
        $linked = $this->createMock(LinkedProductDetails::class);
        $linked->expects($this->once())->method('apply')
            ->with(
                $this->callback(static fn (array $rows): bool => array_column($rows, 'product_id') === ['5', '7', '9']),
                'product_id'
            )
            ->willReturnCallback(static fn (array $rows): array => [
                $rows[0] + ['url' => 'u5', 'enabled' => true, 'inStock' => false, 'priceValue' => 30.0],
                $rows[1] + ['url' => 'u7', 'enabled' => false, 'inStock' => null, 'priceValue' => null],
                $rows[2],
            ]);
        $currency = $this->createMock(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(
            static fn ($amount, $container, $precision, $scope): string => '$' . number_format((float) $amount, $precision)
                . '@' . $scope
        );
        $details = new BundleSelectionDetails($linked, $currency);

        $options = $details->apply([
            ['option_id' => '1', 'bundle_selections' => [
                ['selection_id' => '1', 'product_id' => '5', 'selection_qty' => 1],
                ['selection_id' => '2', 'product_id' => '7', 'price' => 'kept'],
            ]],
            ['option_id' => '2', 'bundle_selections' => [['selection_id' => '3', 'product_id' => '9']]],
        ], [5 => true, 7 => false]);

        $this->assertSame(['selection_id' => '1', 'product_id' => '5', 'selection_qty' => 1, 'url' => 'u5',
            'enabled' => true, 'inStock' => false, 'priceValue' => 30.0, 'price' => '$30.00@0',
            'specialPrice' => true], $options[0]['bundle_selections'][0]);
        $this->assertSame('kept', $options[0]['bundle_selections'][1]['price']);
        $this->assertFalse($options[0]['bundle_selections'][1]['specialPrice']);
        $this->assertSame(
            ['selection_id' => '3', 'product_id' => '9', 'specialPrice' => null],
            $options[1]['bundle_selections'][0]
        );
        $this->assertSame('1', $options[0]['option_id']);
    }

    /**
     * @dataProvider specialPrices
     */
    #[DataProvider('specialPrices')]
    public function testSpecialPriceAppliesOnlyWhenSetAndWithinItsDates(
        mixed $price,
        mixed $from,
        mixed $to,
        bool $expected
    ): void {
        $this->assertSame($expected, BundleSelectionDetails::specialPriceApplies($price, $from, $to, '2026-06-15'));
    }

    public static function specialPrices(): array
    {
        return [
            'none' => [null, null, null, false],
            'empty' => ['', '2026-01-01 00:00:00', null, false],
            'open-ended' => ['10.0000', null, null, true],
            'started' => ['10.0000', '2026-06-15 00:00:00', null, true],
            'not yet' => ['10.0000', '2026-06-16 00:00:00', null, false],
            'ended' => ['10.0000', null, '2026-06-14 00:00:00', false],
            'last day' => ['10.0000', '2026-06-01', '2026-06-15 00:00:00', true],
            'unreadable dates' => ['10.0000', 'soon', 7, true],
        ];
    }
}
