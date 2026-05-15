<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\Form;

use Hyva\AdminThemeNext\Form\FormSerialiser;
use PHPUnit\Framework\TestCase;

/**
 * Fixture-driven tests for {@see FormSerialiser}. Each test feeds a paired
 * `*.config.json` (resolved fieldset config) + `*.state.json` (Alpine form
 * state snapshot) into the serialiser and asserts the produced entry list
 * matches the corresponding `*.expected.json` shape — the canonical legacy
 * POST body the save controller expects.
 *
 * The fixtures live next to this test directory at
 * `src/admin-theme-next-module/Test/Fixtures/`. See the README there for
 * provenance of each fixture's expected entries (which legacy controller
 * informed them, and how the shape was captured).
 *
 * Comparison strategy: order-tolerant. Vendor's save controllers iterate
 * `$_POST['<scope>']` and apply each key independently — order doesn't
 * matter as long as the same `{name => value}` pairs are present. The
 * multi-valued `<scope>[<x>][]` shape (multiselect) preserves order of
 * insertion (vendor reads it as a numeric-indexed array), so we
 * specifically assert that the multi-occurrence entries appear in the same
 * order.
 */
class FormSerialiserTest extends TestCase
{
    public function testProductFormSerialisesScalarsTierPriceAndFileFields(): void
    {
        $this->assertFixtureRoundTrip('product_save_tier_price_and_file');
    }

    public function testCustomerFormPreservesScopeAndMultiselectShape(): void
    {
        $this->assertFixtureRoundTrip('customer_save');
    }

    public function testCatalogRuleFormUnscopedShapeMatchesLegacy(): void
    {
        $this->assertFixtureRoundTrip('catalog_rule_save');
    }

    public function testEmptyDynamicRowsCollectionEmitsClearMarker(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'advanced-pricing',
            'children' => [[
                'type' => 'dynamic_rows',
                'config' => [
                    'code' => 'tier_price',
                    'columns' => [
                        ['code' => 'website_id', 'formElement' => 'select'],
                        ['code' => 'value', 'formElement' => 'input'],
                    ],
                ],
            ]],
        ]];

        $state = ['tier_price' => []];

        $entries = $serialiser->serialise($fieldsets, $state, ['scope' => 'product']);

        $this->assertContains(
            ['type' => 'value', 'name' => 'product[tier_price]', 'value' => ''],
            $entries,
            'Empty dynamicRows collections must emit a clear-marker so the controller knows to wipe prior rows.'
        );
    }

    public function testFilePrimitiveEmitsFileMarkerNotValueEntry(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'media',
            'children' => [[
                'type' => 'file_uploader',
                'config' => ['code' => 'upload', 'formElement' => 'fileUploader'],
            ]],
        ]];

        $entries = $serialiser->serialise($fieldsets, [], ['scope' => 'import']);

        $markerCount = 0;
        foreach ($entries as $entry) {
            if (($entry['type'] ?? '') === 'file_marker' && ($entry['name'] ?? '') === 'import[upload]') {
                $markerCount++;
                $this->assertSame('upload', $entry['code'] ?? '');
            }
        }
        $this->assertSame(1, $markerCount, 'Exactly one file_marker entry per file primitive.');
    }

    public function testFieldElementFileEmitsFileMarkerForFlatScope(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'import',
            'fields' => [
                ['code' => 'import_file', 'formElement' => 'file'],
            ],
        ]];

        $entries = $serialiser->serialise($fieldsets, [], ['scope' => '']);

        $markers = array_filter($entries, static fn (array $e) => ($e['type'] ?? '') === 'file_marker');
        $this->assertCount(1, $markers);
        $marker = array_values($markers)[0];
        $this->assertSame('import_file', $marker['name']);
    }

    public function testNestedDataScopeWithDotsExpandsToBracketArray(): void
    {
        $serialiser = new FormSerialiser();

        $name = $serialiser->getFieldInputName('product', [
            'code' => 'qty',
            'dataScope' => 'quantity_and_stock_status.qty',
        ]);

        $this->assertSame('product[quantity_and_stock_status][qty]', $name);
    }

    public function testNestedRowInputNameComposesCollectionIndexColumn(): void
    {
        $serialiser = new FormSerialiser();

        $this->assertSame(
            'product[tier_price][3][value]',
            $serialiser->getNestedRowInputName('product', 'tier_price', 3, 'value')
        );
        $this->assertSame(
            'tier_price[0][value]',
            $serialiser->getNestedRowInputName('', 'tier_price', 0, 'value')
        );
    }

    public function testNullStateValuesEmitEmptyStringsNotMissingEntries(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'general',
            'fields' => [
                ['code' => 'name', 'formElement' => 'input'],
                ['code' => 'description', 'formElement' => 'textarea'],
            ],
        ]];

        $entries = $serialiser->serialise($fieldsets, ['name' => 'Foo'], ['scope' => 'product']);

        $byName = $this->indexByName($entries);
        $this->assertSame('Foo', $byName['product[name]'][0]['value']);
        $this->assertArrayHasKey('product[description]', $byName, 'Missing state values must still emit an entry so the controller sees the cleared field.');
        $this->assertSame('', $byName['product[description]'][0]['value']);
    }

    public function testBooleanStateValuesNormaliseToOneOrEmptyString(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'general',
            'fields' => [
                ['code' => 'flag_on',  'formElement' => 'checkbox'],
                ['code' => 'flag_off', 'formElement' => 'checkbox'],
            ],
        ]];

        $entries = $serialiser->serialise(
            $fieldsets,
            ['flag_on' => true, 'flag_off' => false],
            ['scope' => 'product']
        );

        $byName = $this->indexByName($entries);
        $this->assertSame('1', $byName['product[flag_on]'][0]['value']);
        $this->assertSame('', $byName['product[flag_off]'][0]['value']);
    }

    public function testButtonAndInsertListingPrimitivesAreSkipped(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'general',
            'children' => [
                ['type' => 'button',         'name' => 'btn'],
                ['type' => 'insert_listing', 'name' => 'lst'],
                ['type' => 'modal',          'name' => 'mdl'],
                ['type' => 'insert_form',    'name' => 'frm'],
                ['type' => 'component',      'name' => 'cmp'],
                ['type' => 'field',          'config' => ['code' => 'name', 'formElement' => 'input']],
            ],
        ]];

        $entries = $serialiser->serialise($fieldsets, ['name' => 'Joust'], ['scope' => 'product']);

        $valueEntries = array_filter($entries, static fn (array $e) => ($e['type'] ?? '') === 'value');
        // Only the field entry should contribute.
        $this->assertCount(1, $valueEntries);
        $this->assertSame('product[name]', array_values($valueEntries)[0]['name']);
    }

    public function testContainerChildrenAreRecursedAndContribute(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'general',
            'children' => [[
                'type' => 'container',
                'children' => [
                    ['type' => 'field', 'config' => ['code' => 'name', 'formElement' => 'input']],
                    ['type' => 'container', 'children' => [
                        ['type' => 'field', 'config' => ['code' => 'sku', 'formElement' => 'input']],
                    ]],
                ],
            ]],
        ]];

        $entries = $serialiser->serialise(
            $fieldsets,
            ['name' => 'Joust', 'sku' => '24-MB01'],
            ['scope' => 'product']
        );

        $names = array_map(static fn (array $e) => $e['name'] ?? '', $entries);
        $this->assertContains('product[name]', $names);
        $this->assertContains('product[sku]', $names);
    }

    public function testEmptyMultiselectEmitsSingleEmptyEntry(): void
    {
        $serialiser = new FormSerialiser();

        $fieldsets = [[
            'name' => 'general',
            'fields' => [
                ['code' => 'website_ids', 'formElement' => 'multiselect'],
            ],
        ]];

        $entries = $serialiser->serialise($fieldsets, ['website_ids' => []], ['scope' => 'customer']);

        $matching = array_filter($entries, static fn (array $e) => ($e['name'] ?? '') === 'customer[website_ids][]');
        $this->assertCount(1, $matching, 'Empty multiselects must post a single empty value so legacy persistence clears the column.');
        $this->assertSame('', array_values($matching)[0]['value']);
    }

    /**
     * Drive a `<fixture>.config.json` + `<fixture>.state.json` pair through
     * the serialiser and assert the emitted entries match
     * `<fixture>.expected.json`. Comparison is set-equality for `value`
     * entries (vendor save controllers don't care about ordering except
     * within a single multi-valued `[]` key) and ordered for `[]`-suffixed
     * names.
     */
    private function assertFixtureRoundTrip(string $fixtureName): void
    {
        $fixturesDir = __DIR__ . '/../../Fixtures';
        $config = $this->loadJson($fixturesDir . '/' . $fixtureName . '.config.json');
        $state = $this->loadJson($fixturesDir . '/' . $fixtureName . '.state.json');
        $expected = $this->loadJson($fixturesDir . '/' . $fixtureName . '.expected.json');

        $serialiser = new FormSerialiser();
        $meta = (array) ($expected['meta'] ?? []);
        if (!isset($meta['scope']) && isset($config['scope'])) {
            $meta['scope'] = $config['scope'];
        }
        $actual = $serialiser->serialise(
            (array) ($config['fieldsets'] ?? []),
            (array) $state,
            $meta
        );

        $expectedEntries = (array) ($expected['entries'] ?? []);

        $this->assertSerialisedShapeMatches($expectedEntries, $actual, $fixtureName);
    }

    /**
     * Assert order-tolerant equality for single-occurrence names and
     * ordered equality for `[]`-suffixed multi-occurrence names. Surfaces a
     * readable diff on failure (fixture name + expected/actual entry list).
     *
     * @param list<array<string, mixed>> $expected
     * @param list<array<string, mixed>> $actual
     */
    private function assertSerialisedShapeMatches(array $expected, array $actual, string $fixtureName): void
    {
        $expectedByName = $this->indexByName($expected);
        $actualByName = $this->indexByName($actual);

        foreach ($expectedByName as $name => $expectedList) {
            $this->assertArrayHasKey(
                $name,
                $actualByName,
                "[{$fixtureName}] expected entry name not present: {$name}\nActual entries:\n" . $this->dumpEntries($actual)
            );
            $actualList = $actualByName[$name];
            $this->assertCount(
                count($expectedList),
                $actualList,
                "[{$fixtureName}] expected " . count($expectedList) . " occurrences of {$name}, got " . count($actualList)
            );
            if (str_ends_with($name, '[]')) {
                // Multi-value: order-sensitive (vendor reads as indexed array).
                foreach ($expectedList as $i => $exp) {
                    $this->assertSame(
                        $exp['type'] ?? '',
                        $actualList[$i]['type'] ?? '',
                        "[{$fixtureName}] type mismatch for {$name}[{$i}]"
                    );
                    $this->assertSame(
                        $exp['value'] ?? '',
                        $actualList[$i]['value'] ?? '',
                        "[{$fixtureName}] value mismatch for {$name}[{$i}]"
                    );
                }
            } else {
                $expEntry = $expectedList[0];
                $actEntry = $actualList[0];
                $this->assertSame(
                    $expEntry['type'] ?? '',
                    $actEntry['type'] ?? '',
                    "[{$fixtureName}] type mismatch for {$name}"
                );
                if (($expEntry['type'] ?? '') === 'file_marker') {
                    $this->assertSame($expEntry['code'] ?? '', $actEntry['code'] ?? '');
                } else {
                    $this->assertSame(
                        $expEntry['value'] ?? '',
                        $actEntry['value'] ?? '',
                        "[{$fixtureName}] value mismatch for {$name}"
                    );
                }
            }
        }

        // Reverse check: nothing extra in actual.
        foreach ($actualByName as $name => $actualList) {
            $this->assertArrayHasKey(
                $name,
                $expectedByName,
                "[{$fixtureName}] unexpected entry name in actual output: {$name}\nActual entries:\n" . $this->dumpEntries($actual)
            );
        }
    }

    /**
     * @param  list<array<string, mixed>> $entries
     * @return array<string, list<array<string, mixed>>>
     */
    private function indexByName(array $entries): array
    {
        $by = [];
        foreach ($entries as $entry) {
            $name = (string) ($entry['name'] ?? '');
            $by[$name] = $by[$name] ?? [];
            $by[$name][] = $entry;
        }
        return $by;
    }

    /**
     * @param  list<array<string, mixed>> $entries
     */
    private function dumpEntries(array $entries): string
    {
        $lines = [];
        foreach ($entries as $entry) {
            $line = ($entry['type'] ?? '?') . '  ' . ($entry['name'] ?? '?');
            if (isset($entry['value'])) {
                $line .= ' = ' . var_export($entry['value'], true);
            }
            if (isset($entry['code'])) {
                $line .= ' (code=' . $entry['code'] . ')';
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadJson(string $path): array
    {
        $this->assertFileExists($path, 'Missing fixture: ' . $path);
        $raw = file_get_contents($path);
        $this->assertIsString($raw);
        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded, 'Fixture not valid JSON: ' . $path);
        return $decoded;
    }
}
