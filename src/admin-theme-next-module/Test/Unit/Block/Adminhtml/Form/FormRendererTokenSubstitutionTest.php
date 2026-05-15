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
 * Pure-transform tests for {@see FormRenderer}'s token-substitution pass.
 *
 * Validates the second pass of the request-agnostic resolver / request-aware
 * block split established in Slice A: `ComponentResolver` returns a
 * `ResolvedForm` whose primitives carry raw provider tokens; the block
 * walks that structure, resolves tokens against `getFormData()`, and
 * mutates the structure into the shape the templates consume:
 *   - `component.data` and `button.imports` and `insert_form.imports`:
 *     resolved values where the token resolves; the raw token stays
 *     verbatim where it doesn't (sibling-component bindings).
 *   - `insert_listing.request_params`: only entries that resolve to a
 *     scalar form-data value survive — sibling tokens (`onAction` /
 *     `onMassAction` shapes) and unresolved paths are dropped.
 *
 * Tests use reflection to instantiate `FormRenderer` without booting the
 * Magento DI container and to invoke private methods directly. The
 * `getFormData()` contract is satisfied by an anonymous subclass that
 * stores the fixture payload.
 */
class FormRendererTokenSubstitutionTest extends TestCase
{
    public function testProviderTokensInComponentDataResolveAgainstFormData(): void
    {
        $renderer = $this->makeRendererWithFormData([
            'customer' => ['entity_id' => '42', 'firstname' => 'Veronica'],
        ]);

        $fieldsets = [[
            'name' => 'general',
            'children' => [[
                'type' => 'component',
                'data' => [
                    'entity_id' => '${ $.provider }:data.customer.entity_id',
                    'firstname' => '${ $.provider }:data.customer.firstname',
                ],
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);
        $resolvedData = $result[0]['children'][0]['data'];

        $this->assertSame('42', $resolvedData['entity_id']);
        $this->assertSame('Veronica', $resolvedData['firstname']);
    }

    public function testUnresolvedSiblingTokensRemainVerbatimInImports(): void
    {
        $renderer = $this->makeRendererWithFormData(['customer' => ['entity_id' => '42']]);

        $fieldsets = [[
            'name' => 'general',
            'children' => [[
                'type' => 'button',
                'imports' => [
                    'entityId' => '${ $.provider }:data.customer.entity_id',
                    'parentId' => '${ $.parentName }:entity_id',
                ],
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);
        $imports = $result[0]['children'][0]['imports'];

        $this->assertSame('42', $imports['entityId']);
        $this->assertSame('${ $.parentName }:entity_id', $imports['parentId']);
    }

    public function testInsertListingRequestParamsDropEntriesThatDoNotResolveToScalar(): void
    {
        $renderer = $this->makeRendererWithFormData([
            'customer' => ['entity_id' => '42', 'addresses' => [['city' => 'Calder']]],
        ]);

        $fieldsets = [[
            'name' => 'orders',
            'children' => [[
                'type' => 'insert_listing',
                'request_params' => [
                    'customer_id' => '${ $.provider }:data.customer.entity_id',
                    'sibling'     => '${ $.parentName }:foo',
                    'missing'     => '${ $.provider }:data.customer.does_not_exist',
                    'array_value' => '${ $.provider }:data.customer.addresses',
                ],
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);
        $params = $result[0]['children'][0]['request_params'];

        $this->assertSame(['customer_id' => '42'], $params);
    }

    public function testInsertListingExportsTranslateImportLinkNameIntoRequestParamKey(): void
    {
        // Real-world shape: a product form embeds the `review_listing`
        // `<insertListing>`. The import is bound to `productId` for KO's
        // sibling-component linking, but the listing's data provider reads
        // `current_product_id` from the HTTP request — the bridge is the
        // `<exports>` block (`${ $.externalProvider }:params.current_product_id`).
        // Without exports-driven translation the outbound XHR carries the
        // wrong key and every `insertListing` falls back to the unscoped
        // collection (3 reviews of any product, or every customer's orders).
        $renderer = $this->makeRendererWithFormData([
            'product' => ['current_product_id' => '1'],
        ]);

        $fieldsets = [[
            'name' => 'review',
            'children' => [[
                'type' => 'insert_listing',
                'request_params' => [
                    'productId' => '${ $.provider }:data.product.current_product_id',
                ],
                'exports' => [
                    'productId' => '${ $.externalProvider }:params.current_product_id',
                ],
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);
        $params = $result[0]['children'][0]['request_params'];

        $this->assertSame(['current_product_id' => '1'], $params);
    }

    public function testInsertListingFallsBackToImportLinkNameWhenExportIsMissing(): void
    {
        // Listings whose data provider happens to read from the same key the
        // import already uses — e.g. a listing that reads `customer_id` — work
        // without an explicit exports entry. The substitution must not silently
        // drop the param in that case.
        $renderer = $this->makeRendererWithFormData([
            'customer' => ['entity_id' => '42'],
        ]);

        $fieldsets = [[
            'name' => 'orders',
            'children' => [[
                'type' => 'insert_listing',
                'request_params' => [
                    'customer_id' => '${ $.provider }:data.customer.entity_id',
                ],
                // No exports => caller falls back to import name.
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);
        $params = $result[0]['children'][0]['request_params'];

        $this->assertSame(['customer_id' => '42'], $params);
    }

    public function testInsertListingExportsWithoutParamsTailLeaveImportNameUnchanged(): void
    {
        // Exports that don't follow the `${...}:params.<NAME>` shape — e.g.
        // `${ $.externalProvider }:onAction` sibling bindings — must not
        // hijack the param name. Such exports exist on the same primitive as
        // a legitimate `params.*` export; the resolver only translates when
        // the matched export entry has a `params.` tail.
        $renderer = $this->makeRendererWithFormData([
            'product' => ['current_product_id' => '1'],
        ]);

        $fieldsets = [[
            'name' => 'review',
            'children' => [[
                'type' => 'insert_listing',
                'request_params' => [
                    'productId' => '${ $.provider }:data.product.current_product_id',
                ],
                'exports' => [
                    'productId' => '${ $.externalProvider }:onAction',
                ],
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);
        $params = $result[0]['children'][0]['request_params'];

        $this->assertSame(['productId' => '1'], $params);
    }

    public function testSubstitutionRecursesIntoContainersAndModals(): void
    {
        $renderer = $this->makeRendererWithFormData(['customer' => ['entity_id' => '7']]);

        $fieldsets = [[
            'name' => 'composite',
            'children' => [[
                'type' => 'container',
                'children' => [[
                    'type' => 'modal',
                    'children' => [[
                        'type' => 'insert_form',
                        'imports' => [
                            'entityId' => '${ $.provider }:data.customer.entity_id',
                        ],
                    ]],
                ]],
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);
        $imports = $result[0]['children'][0]['children'][0]['children'][0]['imports'];

        $this->assertSame('7', $imports['entityId']);
    }

    public function testFieldsAreUntouchedByTheSubstitutionPass(): void
    {
        $renderer = $this->makeRendererWithFormData(['customer' => ['entity_id' => '1']]);

        $fieldsets = [[
            'name' => 'general',
            'children' => [[
                'type' => 'field',
                'config' => ['code' => 'firstname', 'label' => 'First Name'],
            ]],
        ]];

        $result = $this->invokeApplySubstitution($renderer, $fieldsets);

        $this->assertSame($fieldsets, $result);
    }

    /**
     * @param array<string, mixed> $formData
     */
    private function makeRendererWithFormData(array $formData): FormRenderer
    {
        $renderer = (new ReflectionClass(FormRenderer::class))->newInstanceWithoutConstructor();
        // FormRenderer extends Magento\Backend\Block\Template which inherits
        // a `_data` array via Magento\Framework\DataObject. Seeding the
        // payload through reflection avoids booting the parent's DI graph.
        $dataProperty = (new ReflectionClass($renderer))->getProperty('_data');
        $dataProperty->setAccessible(true);
        $dataProperty->setValue($renderer, []);

        return new class ($formData) extends FormRenderer {
            public function __construct(private readonly array $stubFormData)
            {
            }

            public function getFormData(): array
            {
                return $this->stubFormData;
            }
        };
    }

    /**
     * @param  list<array<string, mixed>> $fieldsets
     * @return list<array<string, mixed>>
     */
    private function invokeApplySubstitution(FormRenderer $renderer, array $fieldsets): array
    {
        $method = new ReflectionMethod(FormRenderer::class, 'applyTokenSubstitution');
        $method->setAccessible(true);
        /** @var list<array<string, mixed>> $result */
        $result = $method->invoke($renderer, $fieldsets);
        return $result;
    }
}
