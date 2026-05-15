<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\Block\Adminhtml\Form;

use Hyva\AdminThemeNext\Block\Adminhtml\Form\FormRenderer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Pins the lookup-layering contract on `FormRenderer::resolveInitialFieldValue`
 * for the product-form-style data shape — confirms scalars under the `product`
 * wrapper hydrate, container-nested values resolve via the sub-array probe,
 * and customer-form's flat data shape continues to work unchanged.
 *
 * These tests use reflection to instantiate the renderer without booting
 * the parent DI graph (mirrors the pattern in
 * `FormRendererTokenSubstitutionTest` / `FormRendererValidationRulesTest`).
 */
class FormRendererProductHydrationTest extends TestCase
{
    public function testHydrationFindsValueUnderNamespaceWrapper(): void
    {
        $renderer = $this->makeRenderer('product_form');
        $data = [
            'product' => [
                'name' => 'Joust Duffle Bag',
                'sku'  => '24-MB01',
                'price' => '34.00',
            ],
            'is_downloadable' => '0',
        ];
        $field = ['code' => 'name', 'dataScope' => 'name', 'source' => 'product-details'];

        $value = $this->invokeResolveInitialFieldValue($renderer, $data, $field);

        $this->assertSame('Joust Duffle Bag', $value);
    }

    public function testHydrationProbesOneLevelDeeperForCompoundScopes(): void
    {
        $renderer = $this->makeRenderer('product_form');
        $data = [
            'product' => [
                'quantity_and_stock_status' => [
                    'is_in_stock' => 1,
                    'qty' => 100.0,
                ],
            ],
        ];
        $field = ['code' => 'qty', 'dataScope' => 'qty', 'source' => 'qty'];

        $value = $this->invokeResolveInitialFieldValue($renderer, $data, $field);

        $this->assertSame(100.0, $value);
    }

    public function testHydrationWalksDottedDataScopePath(): void
    {
        $renderer = $this->makeRenderer('product_form');
        $data = [
            'product' => [
                'quantity_and_stock_status' => [
                    'is_in_stock' => 1,
                ],
            ],
        ];
        $field = [
            'code' => 'quantity_and_stock_status',
            'dataScope' => 'quantity_and_stock_status.is_in_stock',
            'source' => 'product-details',
        ];

        $value = $this->invokeResolveInitialFieldValue($renderer, $data, $field);

        $this->assertSame(1, $value);
    }

    public function testHydrationFallsBackToDefaultWhenNoValueFound(): void
    {
        $renderer = $this->makeRenderer('product_form');
        $data = ['product' => ['name' => 'X']];
        $field = ['code' => 'never_set', 'dataScope' => 'never_set', 'default' => 'fallback'];

        $value = $this->invokeResolveInitialFieldValue($renderer, $data, $field);

        $this->assertSame('fallback', $value);
    }

    public function testHydrationOnFlatCustomerFormShapeStillWorks(): void
    {
        $renderer = $this->makeRenderer('customer_form');
        $data = [
            'firstname' => 'Veronica',
            'lastname'  => 'Costello',
            'email'     => 'roni_cost@example.com',
        ];
        $field = ['code' => 'firstname', 'dataScope' => 'firstname'];

        $value = $this->invokeResolveInitialFieldValue($renderer, $data, $field);

        $this->assertSame('Veronica', $value);
    }

    public function testWrapperKeyDerivationStripsFormSuffix(): void
    {
        $renderer = $this->makeRenderer('product_form');
        $key = $this->invokeWrapperKey($renderer, ['product' => ['x' => 1]]);

        $this->assertSame('product', $key);
    }

    public function testWrapperKeyReturnsEmptyWhenNamespaceCandidateMissing(): void
    {
        $renderer = $this->makeRenderer('customer_form');
        $key = $this->invokeWrapperKey($renderer, ['firstname' => 'X']);

        $this->assertSame('', $key);
    }

    private function makeRenderer(string $namespace): FormRenderer
    {
        $renderer = (new ReflectionClass(FormRenderer::class))->newInstanceWithoutConstructor();
        $reflection = new ReflectionClass($renderer);
        $dataProperty = $reflection->getProperty('_data');
        $dataProperty->setAccessible(true);
        $dataProperty->setValue($renderer, ['namespace' => $namespace]);

        // The registry-fallback path reads `coreRegistry` when the layered
        // lookup misses; seed an empty Registry so the test exercises the
        // pure-transform layers without booting the DI graph.
        $coreRegistry = $reflection->getProperty('coreRegistry');
        $coreRegistry->setAccessible(true);
        $coreRegistry->setValue($renderer, new \Magento\Framework\Registry());
        return $renderer;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $field
     */
    private function invokeResolveInitialFieldValue(FormRenderer $renderer, array $data, array $field): mixed
    {
        $method = new ReflectionMethod(FormRenderer::class, 'resolveInitialFieldValue');
        $method->setAccessible(true);
        return $method->invoke($renderer, $data, $field);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function invokeWrapperKey(FormRenderer $renderer, array $data): string
    {
        $method = new ReflectionMethod(FormRenderer::class, 'getDataScopeWrapperKey');
        $method->setAccessible(true);
        return (string) $method->invoke($renderer, $data);
    }
}
