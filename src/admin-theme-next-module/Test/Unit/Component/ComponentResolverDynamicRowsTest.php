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
 * Resolver-side tests for issue #04 of the product-form-parity initiative —
 * the `dynamicRows` UI-component primitive.
 *
 * Tests cover the request-agnostic extraction surface that
 * `ComponentResolver::extractDynamicRowsEntry()` exposes:
 *
 *   - the entry's `type` is `dynamic_rows`;
 *   - inner field columns are extracted from the conventional `record`
 *     template container child, in sortOrder;
 *   - `dataScope`, `addButtonLabel`, `deleteButtonLabel`, `allowReorder`,
 *     and `recordTemplate` flow through from the parent config;
 *   - `dndConfig.enabled = false` flips `allowReorder` off (tier prices);
 *   - the primitive-type discriminator routes
 *     `componentType=dynamicRows` AND `component=*dynamic-rows*` paths
 *     into the `dynamic_rows` extractor.
 */
class ComponentResolverDynamicRowsTest extends TestCase
{
    public function testDynamicRowsEntryCarriesColumnsAndCollectionMetadata(): void
    {
        $resolver = $this->makeResolver();

        $record = $this->makeContainer('record', [
            'config' => ['componentType' => 'container'],
            'fields' => [
                ['name' => 'website_id', 'config' => [
                    'formElement' => 'select',
                    'dataType'    => 'text',
                    'label'       => 'Website',
                    'sortOrder'   => 10,
                    'dataScope'   => 'website_id',
                ]],
                ['name' => 'cust_group', 'config' => [
                    'formElement' => 'select',
                    'dataType'    => 'text',
                    'label'       => 'Customer Group',
                    'sortOrder'   => 20,
                    'dataScope'   => 'cust_group',
                ]],
                ['name' => 'price_qty', 'config' => [
                    'formElement' => 'input',
                    'dataType'    => 'number',
                    'label'       => 'Quantity',
                    'sortOrder'   => 30,
                    'dataScope'   => 'price_qty',
                ]],
            ],
        ]);

        $dynamicRows = $this->makeContainer('tier_price', [
            'config' => [
                'componentType'    => 'dynamicRows',
                'label'            => 'Customer Group Price',
                'dataScope'        => 'tier_price',
                'addButtonLabel'   => 'Add Tier Price',
                'recordTemplate'   => 'record',
                'dndConfig'        => ['enabled' => false],
                'renderDefaultRecord' => false,
            ],
        ], [$record]);

        $entry = $this->invokeExtract($resolver, $dynamicRows, [
            'arguments' => ['data' => ['config' => ['componentType' => 'dynamicRows']]],
        ]);

        $this->assertSame('dynamic_rows', $entry['type']);
        $this->assertSame('tier_price', $entry['name']);
        $this->assertSame('tier_price', $entry['dataScope']);
        $this->assertSame('Customer Group Price', $entry['label']);
        $this->assertSame('Add Tier Price', $entry['addButtonLabel']);
        $this->assertSame('record', $entry['recordTemplate']);
        $this->assertFalse($entry['allowReorder']);
        $this->assertCount(3, $entry['columns']);
        $this->assertSame(['website_id', 'cust_group', 'price_qty'], array_map(
            static fn (array $col): string => $col['code'],
            $entry['columns']
        ));
        $this->assertSame('select', $entry['columns'][0]['formElement']);
        $this->assertSame('Website', $entry['columns'][0]['label']);
    }

    public function testReorderDefaultsToTrueWhenDndConfigUnset(): void
    {
        $resolver = $this->makeResolver();

        $record = $this->makeContainer('record', [
            'config' => ['componentType' => 'container'],
            'fields' => [
                ['name' => 'title', 'config' => [
                    'formElement' => 'input',
                    'dataType'    => 'text',
                    'label'       => 'Title',
                    'sortOrder'   => 10,
                    'dataScope'   => 'title',
                ]],
            ],
        ]);

        $dynamicRows = $this->makeContainer('downloadable_links', [
            'config' => [
                'componentType' => 'dynamicRows',
                'dataScope'     => 'downloadable.link',
            ],
        ], [$record]);

        $entry = $this->invokeExtract($resolver, $dynamicRows, [
            'arguments' => ['data' => ['config' => ['componentType' => 'dynamicRows']]],
        ]);

        $this->assertTrue($entry['allowReorder']);
        $this->assertSame('downloadable.link', $entry['dataScope']);
    }

    public function testColumnsAreSortedBySortOrder(): void
    {
        $resolver = $this->makeResolver();

        $record = $this->makeContainer('record', [
            'config' => ['componentType' => 'container'],
            'fields' => [
                ['name' => 'price', 'config' => [
                    'formElement' => 'input',
                    'dataType'    => 'number',
                    'label'       => 'Price',
                    'sortOrder'   => 99,
                    'dataScope'   => 'price',
                ]],
                ['name' => 'qty', 'config' => [
                    'formElement' => 'input',
                    'dataType'    => 'number',
                    'label'       => 'Qty',
                    'sortOrder'   => 1,
                    'dataScope'   => 'qty',
                ]],
            ],
        ]);

        $dynamicRows = $this->makeContainer('tiers', [
            'config' => ['componentType' => 'dynamicRows', 'dataScope' => 'tiers'],
        ], [$record]);

        $entry = $this->invokeExtract($resolver, $dynamicRows, [
            'arguments' => ['data' => ['config' => ['componentType' => 'dynamicRows']]],
        ]);

        $this->assertSame(['qty', 'price'], array_column($entry['columns'], 'code'));
    }

    public function testJsComponentPathRoutesIntoDynamicRowsExtractor(): void
    {
        $resolver = $this->makeResolver();

        $record = $this->makeContainer('record', [
            'config' => ['componentType' => 'container'],
            'fields' => [
                ['name' => 'value', 'config' => [
                    'formElement' => 'input',
                    'dataType'    => 'text',
                    'label'       => 'Value',
                    'sortOrder'   => 10,
                    'dataScope'   => 'value',
                ]],
            ],
        ]);

        // No explicit `<componentType>dynamicRows</componentType>` — but the
        // JS module path is `Magento_Catalog/js/components/dynamic-rows-tier-price`.
        $dynamicRows = $this->makeContainer('tier_price', [
            'config' => ['dataScope' => 'tier_price'],
        ], [$record]);

        $rawChildData = [
            'attributes' => [
                'component' => 'Magento_Catalog/js/components/dynamic-rows-tier-price',
            ],
            'children' => [
                'record' => ['attributes' => ['component' => 'Magento_Ui/js/dynamic-rows/record']],
            ],
        ];

        $entry = $this->invokeExtract($resolver, $dynamicRows, $rawChildData);

        $this->assertSame('dynamic_rows', $entry['type']);
        $this->assertSame('tier_price', $entry['dataScope']);
        $this->assertCount(1, $entry['columns']);
    }

    public function testDataScopeFallsBackToComponentName(): void
    {
        $resolver = $this->makeResolver();

        $record = $this->makeContainer('record', [
            'config' => ['componentType' => 'container'],
            'fields' => [
                ['name' => 'value', 'config' => [
                    'formElement' => 'input',
                    'dataType'    => 'text',
                    'label'       => 'Value',
                    'sortOrder'   => 10,
                ]],
            ],
        ]);

        $dynamicRows = $this->makeContainer('attribute_options_select', [
            'config' => ['componentType' => 'dynamicRows'],
        ], [$record]);

        $entry = $this->invokeExtract($resolver, $dynamicRows, [
            'arguments' => ['data' => ['config' => ['componentType' => 'dynamicRows']]],
        ]);

        $this->assertSame('attribute_options_select', $entry['dataScope']);
    }

    private function makeResolver(): ComponentResolver
    {
        // Bypass the DI graph — the dynamic_rows extractor uses only
        // `extractFieldConfig` (no logger / option-source / button factory
        // dependencies), so a bare instance is enough.
        return (new ReflectionClass(ComponentResolver::class))->newInstanceWithoutConstructor();
    }

    /**
     * @param  array<string, mixed> $rawChildData
     * @return array<string, mixed>
     */
    private function invokeExtract(ComponentResolver $resolver, object $child, array $rawChildData): array
    {
        $method = new ReflectionMethod(ComponentResolver::class, 'extractPrimitiveEntry');
        $method->setAccessible(true);
        /** @var array<string, mixed> $entry */
        $entry = $method->invoke($resolver, $child, $rawChildData);
        $this->assertIsArray($entry, 'extractPrimitiveEntry should resolve dynamicRows to an entry');
        return $entry;
    }

    /**
     * Build a minimal UiComponentInterface-shaped double that the resolver
     * methods can walk via `getName()`, `getData()`, `getChildComponents()`.
     *
     * @param array{config?: array<string, mixed>, fields?: list<array<string, mixed>>} $spec
     * @param list<object>                                                              $extraChildren
     */
    private function makeContainer(string $name, array $spec, array $extraChildren = []): object
    {
        $config = (array) ($spec['config'] ?? []);
        $fields = (array) ($spec['fields'] ?? []);
        $children = $extraChildren;

        foreach ($fields as $fieldSpec) {
            $children[] = $this->makeField(
                (string) $fieldSpec['name'],
                (array) ($fieldSpec['config'] ?? [])
            );
        }

        return new class ($name, $config, $children) extends Field {
            public function __construct(
                private readonly string $stubName,
                private readonly array $stubConfig,
                private readonly array $stubChildren
            ) {
                // Intentionally skip parent::__construct — the test does not
                // need the framework-instantiated UI context plumbing.
            }
            public function getName()
            {
                return $this->stubName;
            }
            public function getComponentName()
            {
                return 'container';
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
                $out = [];
                foreach ($this->stubChildren as $child) {
                    /** @var \Magento\Framework\View\Element\UiComponentInterface $child */
                    $out[$child->getName()] = $child;
                }
                return $out;
            }
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function makeField(string $name, array $config): Field
    {
        return new class ($name, $config) extends Field {
            public function __construct(
                private readonly string $stubName,
                private readonly array $stubConfig
            ) {
            }
            public function getName()
            {
                return $this->stubName;
            }
            public function getComponentName()
            {
                return 'field';
            }
            public function getData($key = '', $index = null)
            {
                if ($key === 'config') {
                    return $this->stubConfig;
                }
                if ($key === 'dataScope') {
                    return $this->stubConfig['dataScope'] ?? null;
                }
                if ($key === '' || $key === null) {
                    return ['config' => $this->stubConfig];
                }
                return null;
            }
            public function getContext()
            {
                return null;
            }
            public function getChildComponents()
            {
                return [];
            }
        };
    }
}
