<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\Model\Product\ConfigurableSwatches;
use Hyva\AdminCompatibility\ViewModel\VariantValues;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class VariantValuesTest extends TestCase
{
    /**
     * @dataProvider weights
     */
    #[DataProvider('weights')]
    public function testFormatsWeightsAsPeopleWriteThem(string $locale, string $unit, mixed $weight, string $expected): void
    {
        self::assertSame($expected, $this->values($locale, $unit)->formatWeight($weight));
    }

    public static function weights(): array
    {
        return [
            'German kilograms' => ['de_DE', 'kgs', '2.500000', '2,5 kg'],
            'US pounds' => ['en_US', 'lbs', '18.500000', '18.5 lb'],
            'Whole number' => ['en_US', 'lbs', '3.000000', '3 lb'],
            'Thousands' => ['en_US', 'kgs', 1250.75, '1,250.75 kg'],
            'No weight' => ['en_US', 'kgs', null, ''],
            'Not a number' => ['en_US', 'kgs', 'heavy', ''],
            'Unknown unit' => ['en_US', '', '2', '2'],
        ];
    }

    public function testGivesTheScriptTheSameLocaleAndUnit(): void
    {
        self::assertSame(['locale' => 'de-DE', 'weightUnit' => 'kg'], $this->values('de_DE', 'kgs')->getNumberFormat());
    }

    private function values(string $locale, string $unit): VariantValues
    {
        $resolver = $this->createMock(ResolverInterface::class);
        $resolver->method('getLocale')->willReturn($locale);
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($unit);
        return new VariantValues($resolver, $config, $this->createMock(ConfigurableSwatches::class));
    }
}
