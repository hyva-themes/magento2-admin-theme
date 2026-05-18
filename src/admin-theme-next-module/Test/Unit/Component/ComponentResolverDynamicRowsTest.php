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

    public function testDataDotLinksScopeSurfacesTopLevelScopeAndCollectionKey(): void
    {
        // Issue #16: vendor's grouped / related / upsell / crosssell dynamicRows
        // declare `dataScope='data.links'`. The resolver must translate that
        // into `topLevelScope='links'` + `collectionKey=<componentName>` so
        // the template can hydrate from `formData[links][<componentName>]`
        // and emit POST input names matching the legacy controller shape
        // (`links[associated][N][col]`, NOT `product[data][links][N][col]`).
        $resolver = $this->makeResolver();

        $record = $this->makeContainer('record', [
            'config' => ['componentType' => 'container'],
            'fields' => [
                ['name' => 'id', 'config' => [
                    'formElement' => 'input', 'dataType' => 'text',
                    'label' => 'ID', 'sortOrder' => 10, 'dataScope' => 'id',
                    'elementTmpl' => 'ui/dynamic-rows/cells/text',
                ]],
                ['name' => 'qty', 'config' => [
                    'formElement' => 'input', 'dataType' => 'number',
                    'label' => 'Default Quantity', 'sortOrder' => 80, 'dataScope' => 'qty',
                ]],
                ['name' => 'position', 'config' => [
                    'formElement' => 'input', 'dataType' => 'number',
                    'label' => 'Position', 'sortOrder' => 110, 'dataScope' => 'position',
                    'visible' => false,
                ]],
            ],
        ]);

        $dynamicRows = $this->makeContainer('associated', [
            'config' => [
                'componentType' => 'dynamicRows',
                'dataScope'     => 'data.links',
                'addButton'     => false,
                'deleteButtonLabel' => 'Remove',
            ],
        ], [$record]);

        $entry = $this->invokeExtract($resolver, $dynamicRows, [
            'arguments' => ['data' => ['config' => ['componentType' => 'dynamicRows']]],
        ]);

        $this->assertSame('dynamic_rows', $entry['type']);
        $this->assertSame('associated', $entry['name']);
        $this->assertSame('data.links', $entry['dataScope']);
        $this->assertSame('links', $entry['topLevelScope']);
        $this->assertSame('associated', $entry['collectionKey']);
        $codes = array_column($entry['columns'], 'code');
        $this->assertContains('id', $codes);
        $this->assertContains('qty', $codes);
        $this->assertContains('position', $codes);
        // elementTmpl flows through so the template can render the read-only
        // text cell variant for display columns (id, name, sku, …) while
        // qty / positionCalculated stay editable.
        $idColumn = $entry['columns'][array_search('id', $codes, true)];
        $this->assertSame('ui/dynamic-rows/cells/text', $idColumn['elementTmpl']);
    }

    public function testActionDeleteColumnIsSkipped(): void
    {
        // Issue #16: vendor's grouped (and related/upsell/crosssell) dynamicRows
        // declare an `actionDelete` column alongside the data columns to render
        // a per-row remove icon. Our template emits a delete button in the last
        // cell unconditionally, so an explicit actionDelete column would
        // duplicate it. The resolver should drop it.
        $resolver = $this->makeResolver();

        $record = new class ('record', ['componentType' => 'container']) extends Field {
            public function __construct(
                private readonly string $stubName,
                private readonly array $stubConfig
            ) {
            }
            public function getName()
            {
                return $this->stubName;
            }
            public function getData($key = '', $index = null)
            {
                if ($key === 'config') {
                    return $this->stubConfig;
                }
                return null;
            }
            public function getChildComponents()
            {
                $real = new class ('qty', [
                    'formElement' => 'input', 'dataType' => 'number',
                    'label' => 'Qty', 'sortOrder' => 10, 'dataScope' => 'qty',
                ]) extends Field {
                    public function __construct(
                        private readonly string $stubName,
                        private readonly array $stubConfig
                    ) {
                    }
                    public function getName()
                    {
                        return $this->stubName;
                    }
                    public function getData($key = '', $index = null)
                    {
                        if ($key === 'config') {
                            return $this->stubConfig;
                        }
                        if ($key === 'dataScope') {
                            return $this->stubConfig['dataScope'] ?? null;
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
                // actionDelete is a plain Container, not a Field — and is
                // additionally identified by `componentType=actionDelete`.
                $actionDelete = new class ('actionDelete', [
                    'componentType' => 'actionDelete',
                    'label' => 'Actions',
                    'sortOrder' => 100,
                ]) {
                    public function __construct(
                        private readonly string $stubName,
                        private readonly array $stubConfig
                    ) {
                    }
                    public function getName()
                    {
                        return $this->stubName;
                    }
                    public function getData($key = '', $index = null)
                    {
                        if ($key === 'config') {
                            return $this->stubConfig;
                        }
                        return null;
                    }
                    public function getChildComponents()
                    {
                        return [];
                    }
                };
                return ['qty' => $real, 'actionDelete' => $actionDelete];
            }
        };

        $dynamicRows = $this->makeContainer('associated', [
            'config' => ['componentType' => 'dynamicRows', 'dataScope' => 'data.links'],
        ], [$record]);

        $entry = $this->invokeExtract($resolver, $dynamicRows, [
            'arguments' => ['data' => ['config' => ['componentType' => 'dynamicRows']]],
        ]);

        $codes = array_column($entry['columns'], 'code');
        $this->assertSame(['qty'], $codes, 'actionDelete column must be skipped');
    }

    public function testFlatDataScopeDoesNotSetTopLevelScope(): void
    {
        // Back-compat: tier prices declare `dataScope='tier_price'` (no
        // `data.` prefix). The top-level-scope shortcut must NOT fire for
        // these; they continue to POST as `<form_scope>[tier_price][N][col]`.
        $resolver = $this->makeResolver();

        $record = $this->makeContainer('record', [
            'config' => ['componentType' => 'container'],
            'fields' => [
                ['name' => 'value', 'config' => [
                    'formElement' => 'input', 'dataType' => 'text',
                    'label' => 'Value', 'sortOrder' => 10, 'dataScope' => 'value',
                ]],
            ],
        ]);

        $dynamicRows = $this->makeContainer('tier_price', [
            'config' => ['componentType' => 'dynamicRows', 'dataScope' => 'tier_price'],
        ], [$record]);

        $entry = $this->invokeExtract($resolver, $dynamicRows, [
            'arguments' => ['data' => ['config' => ['componentType' => 'dynamicRows']]],
        ]);

        $this->assertSame('', $entry['topLevelScope']);
        $this->assertSame('', $entry['collectionKey']);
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
