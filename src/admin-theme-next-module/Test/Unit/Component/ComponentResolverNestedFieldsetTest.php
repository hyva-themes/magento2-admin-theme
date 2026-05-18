<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\Component;

use Hyva\AdminThemeNext\Component\ComponentResolver;
use Magento\Ui\Component\Container as UiContainer;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for nested Fieldset handling in {@see ComponentResolver::collectFieldsets()}.
 *
 * Vendor's `Catalog\…\Modifier\Related` modifier wraps three sibling
 * fieldsets (`related`, `upsell`, `crosssell`) inside a parent `related`
 * fieldset group on `product_form`. Each inner fieldset carries the
 * button_set / modal / dynamicRows primitives that drive its product
 * picker. Without nested-fieldset support, the inner three never surface
 * as renderable sections and the entire group disappears from the form.
 *
 * The same pattern appears wherever a vendor groups several sibling
 * fieldsets under a parent: any future EAV / extension modifier that
 * collects related sub-fieldsets benefits.
 */
class ComponentResolverNestedFieldsetTest extends TestCase
{
    public function testNestedFieldsetsSurfaceAsSiblings(): void
    {
        $resolver = $this->makeResolver();

        // Inner fieldsets — each with a single primitive child so they
        // qualify as renderable (has_primitives=true).
        $upsell = $this->makeFieldset('upsell', 'Up-Sell Products', [
            $this->makePrimitiveContainer('upsell_dynamic_rows'),
        ], sortOrder: 20);
        $related = $this->makeFieldset('related', 'Related Products', [
            $this->makePrimitiveContainer('related_dynamic_rows'),
        ], sortOrder: 10);
        $crosssell = $this->makeFieldset('crosssell', 'Cross-Sell Products', [
            $this->makePrimitiveContainer('crosssell_dynamic_rows'),
        ], sortOrder: 30);

        // Parent group fieldset wrapping the three siblings.
        $relatedGroup = $this->makeFieldset(
            'related',
            'Related Products, Up-Sells, and Cross-Sells',
            [$related, $upsell, $crosssell],
            sortOrder: 90
        );

        $root = $this->makeFieldset('product_form', 'Product Form', [$relatedGroup]);

        $result = $this->callCollectFieldsets($resolver, $root);

        $names = array_column($result, 'name');
        // The three nested fieldsets surface as independent sections.
        // (The parent `related` group is filtered as a pure wrapper —
        // it has no own fields / primitives, and keeping it would
        // collide on name with its same-named `related` child.)
        $this->assertContains('related', $names, 'Inner `related` fieldset must surface as a sibling');
        $this->assertContains('upsell', $names, 'Nested `upsell` fieldset must surface as a sibling');
        $this->assertContains('crosssell', $names, 'Nested `crosssell` fieldset must surface as a sibling');

        // Find the upsell entry and assert it has the dynamicRows primitive.
        $upsellEntry = $this->findByName($result, 'upsell');
        $this->assertNotNull($upsellEntry, 'Up-Sell fieldset must be in result');
        $this->assertTrue($upsellEntry['has_primitives'], 'Up-Sell fieldset must report has_primitives=true');
        $this->assertSame('Up-Sell Products', $upsellEntry['label']);

        // Sort-order is preserved: related(10), upsell(20), crosssell(30).
        $nestedOrder = array_values(array_filter(
            $names,
            static fn (string $n) => in_array($n, ['related', 'upsell', 'crosssell'], true)
        ));
        $relatedIdx = array_search('related', $nestedOrder, true);
        $upsellIdx = array_search('upsell', $nestedOrder, true);
        $crosssellIdx = array_search('crosssell', $nestedOrder, true);
        $this->assertNotFalse($relatedIdx);
        $this->assertNotFalse($upsellIdx);
        $this->assertNotFalse($crosssellIdx);
        $this->assertLessThan($upsellIdx, $relatedIdx, 'Related (sortOrder=10) must precede Up-Sell (sortOrder=20)');
        $this->assertLessThan($crosssellIdx, $upsellIdx, 'Up-Sell (sortOrder=20) must precede Cross-Sell (sortOrder=30)');
    }

    public function testDeeplyNestedFieldsetsAlsoSurface(): void
    {
        $resolver = $this->makeResolver();

        // Two levels of wrapper-only fieldsets above a leaf that carries a
        // primitive. The wrappers are filtered out (they have no own
        // fields / primitives — same rule that strips the `related` parent
        // group on the product form). The leaf surfaces.
        $leaf = $this->makeFieldset('leaf', 'Leaf', [
            $this->makePrimitiveContainer('leaf_primitive'),
        ], sortOrder: 1);
        $mid = $this->makeFieldset('mid', 'Mid', [$leaf], sortOrder: 1);
        $outer = $this->makeFieldset('outer', 'Outer', [$mid], sortOrder: 1);
        $root = $this->makeFieldset('product_form', 'Product Form', [$outer]);

        $result = $this->callCollectFieldsets($resolver, $root);
        $names = array_column($result, 'name');

        $this->assertContains('leaf', $names, 'Got names: ' . implode(',', $names));
        $this->assertContains('mid', $names, 'Got names: ' . implode(',', $names));
        // The top-level `outer` is a pure wrapper (no fields / primitives of
        // its own, only nested fieldsets) — collectFieldsets() drops it so
        // the renderer doesn't emit an empty card AND so the parent doesn't
        // collide on name with a same-named child (the vendor `related`
        // parent group does this). The deeper `mid` wrapper is preserved
        // because the filter only applies at the top level today.
        $this->assertNotContains('outer', $names, 'Top-level pure-wrapper fieldset is filtered');
    }

    public function testNestedFieldsetWithNoChildrenStillSurfaces(): void
    {
        $resolver = $this->makeResolver();

        $emptyInner = $this->makeFieldset('empty_inner', 'Empty Inner', [], sortOrder: 10);
        $relatedGroup = $this->makeFieldset(
            'related',
            'Related',
            [$emptyInner],
            sortOrder: 90
        );
        $root = $this->makeFieldset('product_form', 'Product Form', [$relatedGroup]);

        $result = $this->callCollectFieldsets($resolver, $root);
        $names = array_column($result, 'name');
        $this->assertContains('empty_inner', $names, 'Empty nested fieldset still surfaces (as a listing_stub downstream)');
    }

    private function findByName(array $entries, string $name): ?array
    {
        // Find the entry that has primitives — to disambiguate from the
        // parent group (also named `related`) which has no primitives.
        foreach ($entries as $entry) {
            if (($entry['name'] ?? '') === $name && ($entry['has_primitives'] ?? false)) {
                return $entry;
            }
        }
        foreach ($entries as $entry) {
            if (($entry['name'] ?? '') === $name) {
                return $entry;
            }
        }
        return null;
    }

    private function makeResolver(): ComponentResolver
    {
        $reflection = new ReflectionClass(ComponentResolver::class);
        return $reflection->newInstanceWithoutConstructor();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function callCollectFieldsets(ComponentResolver $resolver, Fieldset $parent): array
    {
        $method = new ReflectionMethod(ComponentResolver::class, 'collectFieldsets');
        $method->setAccessible(true);
        $result = $method->invoke($resolver, $parent, []);
        return is_array($result) ? $result : [];
    }

    /**
     * @param list<object> $children
     */
    private function makeFieldset(string $name, string $label, array $children, int $sortOrder = 0): Fieldset
    {
        $mock = $this->createMock(Fieldset::class);
        $mock->method('getName')->willReturn($name);
        $mock->method('getData')->willReturnCallback(static function ($key) use ($label, $sortOrder) {
            return $key === 'config'
                ? ['label' => $label, 'visible' => true, 'collapsible' => false, 'sortOrder' => $sortOrder]
                : null;
        });
        $mock->method('getChildComponents')->willReturn($children);
        return $mock;
    }

    /**
     * Build a Container child that resolves to a primitive (any non-field
     * container with no field grandchildren — the resolver's
     * `extractPrimitiveEntry()` path returns a 'container' entry for it).
     */
    private function makePrimitiveContainer(string $name): UiContainer
    {
        $mock = $this->createMock(UiContainer::class);
        $mock->method('getName')->willReturn($name);
        $mock->method('getData')->willReturnCallback(static function ($key) {
            return $key === 'config' ? ['template' => 'some/template'] : null;
        });
        // Empty children — that's enough to fall into the "container with no
        // children" branch which still returns a valid primitive entry.
        $mock->method('getChildComponents')->willReturn([]);
        return $mock;
    }
}
