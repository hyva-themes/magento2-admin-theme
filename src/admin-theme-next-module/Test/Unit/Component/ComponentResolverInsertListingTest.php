<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\Component;

use Hyva\AdminThemeNext\Component\ComponentResolver;
use Magento\Ui\Component\Form\Field;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Resolver-side tests for issue #07b — the `insertListing` primitive must
 * carry BOTH `imports` (as `request_params`) AND `exports` so the
 * `FormRenderer` can translate import link names into the HTTP request
 * parameter keys the embedded listing's data provider actually reads.
 *
 * Real-world shape (product form embeds the `review_listing`):
 *
 *     <insertListing name="review_listing">
 *       <argument name="data" xsi:type="array">
 *         <item name="config" xsi:type="array">
 *           <item name="imports" xsi:type="array">
 *             <item name="productId" xsi:type="string">
 *               ${ $.provider }:data.product.current_product_id
 *             </item>
 *           </item>
 *           <item name="exports" xsi:type="array">
 *             <item name="productId" xsi:type="string">
 *               ${ $.externalProvider }:params.current_product_id
 *             </item>
 *           </item>
 *         </item>
 *       </argument>
 *     </insertListing>
 *
 * Without `exports`, the resolver would key `request_params` by the import
 * name (`productId`) and the data provider's
 * `$request->getParam('current_product_id')` would always miss — every
 * `insertListing` would fall back to the unscoped collection (every review
 * of every product, every customer's orders, etc.).
 */
class ComponentResolverInsertListingTest extends TestCase
{
    public function testInsertListingEntryCarriesBothImportsAsRequestParamsAndExports(): void
    {
        $resolver = $this->makeResolver();
        $insertListing = $this->makeContainer('review_listing', [
            'ns'        => 'review_listing',
            'imports'   => [
                'productId' => '${ $.provider }:data.product.current_product_id',
            ],
            'exports'   => [
                'productId' => '${ $.externalProvider }:params.current_product_id',
            ],
        ]);

        $entry = $this->invokeExtract($resolver, $insertListing);

        $this->assertSame('insert_listing', $entry['type']);
        $this->assertSame('review_listing', $entry['ns']);
        $this->assertSame(
            ['productId' => '${ $.provider }:data.product.current_product_id'],
            $entry['request_params']
        );
        $this->assertSame(
            ['productId' => '${ $.externalProvider }:params.current_product_id'],
            $entry['exports']
        );
    }

    public function testInsertListingEntryExportsDefaultsToEmptyArrayWhenAbsent(): void
    {
        $resolver = $this->makeResolver();
        $insertListing = $this->makeContainer('coupon_listing', [
            'ns'      => 'coupon_listing',
            'imports' => [
                'rule_id' => '${ $.provider }:data.rule_id',
            ],
        ]);

        $entry = $this->invokeExtract($resolver, $insertListing);

        $this->assertSame([], $entry['exports']);
    }

    public function testInsertListingEntryNsFallsBackToDataScopeThenName(): void
    {
        $resolver = $this->makeResolver();

        $insertListing = $this->makeContainer('rendered_name', [
            'dataScope' => 'customer_orders_scope',
        ]);

        $entry = $this->invokeExtract($resolver, $insertListing);

        $this->assertSame('customer_orders_scope', $entry['ns']);
    }

    private function makeResolver(): ComponentResolver
    {
        return (new ReflectionClass(ComponentResolver::class))->newInstanceWithoutConstructor();
    }

    /**
     * Invoke the private `extractInsertListingEntry()` directly so the test
     * exercises the contract without booting the resolver's DI graph.
     *
     * @return array<string, mixed>
     */
    private function invokeExtract(ComponentResolver $resolver, object $child): array
    {
        $method = new ReflectionMethod(ComponentResolver::class, 'extractInsertListingEntry');
        $method->setAccessible(true);
        /** @var array<string, mixed> $entry */
        $entry = $method->invoke($resolver, $child);
        return $entry;
    }

    /**
     * Build a minimal UiComponentInterface-shaped double whose `getData('config')`
     * returns the supplied `insertListing` config.
     *
     * @param array<string, mixed> $config
     */
    private function makeContainer(string $name, array $config): object
    {
        return new class ($name, $config) extends Field {
            public function __construct(
                private readonly string $stubName,
                private readonly array $stubConfig
            ) {
                // Skip parent::__construct — the resolver only touches
                // getName() and getData('config') on this double.
            }
            public function getName()
            {
                return $this->stubName;
            }
            public function getComponentName()
            {
                return 'insertListing';
            }
            public function getData($key = '', $index = null)
            {
                if ($key === 'config') {
                    return $this->stubConfig;
                }
                if ($key === '' || $key === null) {
                    return ['config' => $this->stubConfig];
                }
                return null;
            }
            public function getChildComponents()
            {
                return [];
            }
        };
    }
}
