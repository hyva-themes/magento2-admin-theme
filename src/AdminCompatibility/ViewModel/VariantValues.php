<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Product\ConfigurableSwatches;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Values in a variants table as people write them in the admin's language: "2,5 kg" rather than Magento's
 * "2.500000". The script formats rows it adds the same way from getNumberFormat().
 */
class VariantValues implements ArgumentInterface
{
    private const WEIGHT_UNIT = 'general/locale/weight_unit';

    public function __construct(
        private readonly ResolverInterface $locale,
        private readonly ScopeConfigInterface $config,
        private readonly ConfigurableSwatches $swatches
    ) {
    }

    /**
     * The visual swatches of option values, by option ID.
     *
     * @param list<int|string> $optionIds
     * @return array<string, array{color: string}|array{image: string}>
     */
    public function getSwatches(array $optionIds): array
    {
        return $this->swatches->forOptions(array_map('intval', array_slice($optionIds, 0, 2000)));
    }

    public function formatWeight(mixed $weight): string
    {
        if (!is_numeric($weight)) {
            return '';
        }
        $unit = $this->getWeightUnit();
        $number = $this->formatNumber((float) $weight);
        return $unit === '' ? $number : $number . ' ' . $unit;
    }

    public function formatNumber(float $number): string
    {
        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($this->locale->getLocale(), \NumberFormatter::DECIMAL);
            $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 4);
            $formatted = $formatter->format($number);
            if (is_string($formatted)) {
                return $formatted;
            }
        }
        return rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.');
    }

    /** The short unit people read after a weight: kg or lb. */
    public function getWeightUnit(): string
    {
        return match ((string) $this->config->getValue(self::WEIGHT_UNIT, ScopeInterface::SCOPE_STORE)) {
            'kgs' => (string) __('kg'),
            'lbs' => (string) __('lb'),
            default => '',
        };
    }

    /**
     * @return array{locale: string, weightUnit: string}
     */
    public function getNumberFormat(): array
    {
        return ['locale' => str_replace('_', '-', $this->locale->getLocale()), 'weightUnit' => $this->getWeightUnit()];
    }
}
