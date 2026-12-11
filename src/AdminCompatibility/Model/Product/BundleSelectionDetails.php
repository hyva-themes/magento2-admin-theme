<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\Store;

/**
 * What a bundle item's row shows besides Magento's own selection data: a link to the product, whether it is enabled
 * and in stock, its price (formatted as the product listing shows it, and as a number) and whether a special price may
 * apply to it, which keeps the section from showing a price range it cannot work out. Only read, never posted: the
 * selections post their own keys (`postFields`).
 */
class BundleSelectionDetails
{
    public function __construct(
        private readonly LinkedProductDetails $linkedProducts,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * Adds `url`, `enabled`, `inStock`, `priceValue`, `price` and `specialPrice` to every selection of every option.
     *
     * @param array<int, array<string, mixed>> $options bundle options, each with its `bundle_selections`
     * @param array<int, bool> $specials product id => whether a special price may apply
     * @return array<int, array<string, mixed>>
     */
    public function apply(array $options, array $specials): array
    {
        $selections = [];
        foreach ($options as $option => $row) {
            foreach ((array) ($row['bundle_selections'] ?? []) as $index => $selection) {
                $selections[$option . '/' . $index] = $selection;
            }
        }
        if (!$selections) {
            return $options;
        }
        $detailed = array_combine(
            array_keys($selections),
            $this->linkedProducts->apply(array_values($selections), 'product_id')
        );
        foreach ($detailed as $key => $selection) {
            [$option, $index] = explode('/', (string) $key);
            if (is_array($selection)) {
                $value = $selection['priceValue'] ?? null;
                if (is_float($value) && !array_key_exists('price', $selection)) {
                    $selection['price'] = $this->priceCurrency->format(
                        sprintf('%F', $value),
                        false,
                        PriceCurrencyInterface::DEFAULT_PRECISION,
                        Store::DEFAULT_STORE_ID
                    );
                }
                $id = (int) ($selection['product_id'] ?? 0);
                $selection['specialPrice'] = $specials[$id] ?? null;
            }
            $options[(int) $option]['bundle_selections'][(int) $index] = $selection;
        }

        return $options;
    }

    /**
     * Whether a special price may apply today: it is set and today is not outside its dates (when they can be read).
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Pure helper, shared by BundleItems and its unit test.
    public static function specialPriceApplies(mixed $price, mixed $from, mixed $to, string $today): bool
    {
        if ($price === null || $price === '' || !is_numeric($price)) {
            return false;
        }
        $day = static fn (mixed $date): ?string => is_string($date) && preg_match('/\A\d{4}-\d{2}-\d{2}/', $date)
            ? substr($date, 0, 10) : null;
        $start = $day($from);
        $end = $day($to);

        return ($start === null || $start <= $today) && ($end === null || $end >= $today);
    }
}
