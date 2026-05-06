<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Test\Unit\Block\Adminhtml\Form;

use Hyva\AdminThemeNext\Block\Adminhtml\Form\TabOverrideRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Pure-transform tests for {@see TabOverrideRenderer::applyOverridesToSections()}
 * focusing on the auto-derivation behaviour added for ADR-0002 Phase 1.
 *
 * Tests use an anonymous subclass that overrides `renderOverride()` to
 * capture the override configs the method receives without booting the
 * Magento layout/DI graph.
 */
final class TabOverrideRendererAutoDerivationTest extends TestCase
{
    public function testStubWithBlockClassAndNoExplicitOverrideIsAutoDerived(): void
    {
        $renderer = $this->makeRenderer();

        $sections = [
            $this->stubSection('catalog_rule_promo_catalog_edit', 'Acme\\Block\\Conditions'),
        ];

        $result = $renderer->applyOverridesToSections($sections, [], []);

        $this->assertCount(1, $result);
        $this->assertSame('tab_override', $result[0]['type']);
        $this->assertSame('rendered:Acme\\Block\\Conditions', $result[0]['html']);
        $this->assertCount(1, $renderer->capturedConfigs);
        $this->assertSame(
            ['type' => 'block', 'block_class' => 'Acme\\Block\\Conditions'],
            $renderer->capturedConfigs[0]
        );
    }

    public function testExplicitOverrideWinsOverAutoDerivation(): void
    {
        $renderer = $this->makeRenderer();

        $sections = [
            $this->stubSection('customer_edit_tab_view_content', 'Acme\\AutoDerived'),
        ];
        $explicit = [
            'customer_edit_tab_view_content' => [
                'type'        => 'block',
                'block_class' => 'Acme\\Explicit\\View',
                'template'    => 'Hyva_Custom::tab/view.phtml',
            ],
        ];

        $result = $renderer->applyOverridesToSections($sections, $explicit, []);

        $this->assertSame('tab_override', $result[0]['type']);
        $this->assertSame('rendered:Acme\\Explicit\\View', $result[0]['html']);
        $this->assertSame('Acme\\Explicit\\View', $renderer->capturedConfigs[0]['block_class']);
        $this->assertSame('Hyva_Custom::tab/view.phtml', $renderer->capturedConfigs[0]['template']);
    }

    public function testStubWithEmptyBlockClassPassesThroughUntouched(): void
    {
        $renderer = $this->makeRenderer();

        $sections = [
            $this->stubSection('orphan_stub', ''),
        ];

        $result = $renderer->applyOverridesToSections($sections, [], []);

        $this->assertSame($sections, $result);
        $this->assertSame([], $renderer->capturedConfigs);
    }

    public function testExcludedStubNamePassesThroughUntouched(): void
    {
        $renderer = $this->makeRenderer();

        $sections = [
            $this->stubSection('catalog_rule_promo_catalog_edit', 'Acme\\Block\\Conditions'),
        ];

        $result = $renderer->applyOverridesToSections(
            $sections,
            [],
            ['catalog_rule_promo_catalog_edit']
        );

        $this->assertSame($sections, $result);
        $this->assertSame([], $renderer->capturedConfigs);
    }

    /**
     * @return array{type: string, name: string, label: string, sortOrder: int, visible: bool, has_fields: bool, listings: list<array{namespace: string, url: string}>, block_class: string}
     */
    private function stubSection(string $name, string $blockClass): array
    {
        return [
            'type'        => 'listing_stub',
            'name'        => $name,
            'label'       => ucwords(str_replace('_', ' ', $name)),
            'sortOrder'   => 0,
            'visible'     => true,
            'has_fields'  => false,
            'listings'    => [],
            'block_class' => $blockClass,
        ];
    }

    private function makeRenderer(): TabOverrideRenderer
    {
        return new class extends TabOverrideRenderer {
            /** @var list<array<string, mixed>> */
            public array $capturedConfigs = [];

            public function __construct()
            {
                // Skip parent constructor: tests don't need the Magento DI graph.
            }

            protected function renderOverride(string $tabName, array $config): array
            {
                $this->capturedConfigs[] = $config;
                $blockClass = (string) ($config['block_class'] ?? '');
                if ($blockClass === '') {
                    return ['visible' => false, 'html' => ''];
                }
                return ['visible' => true, 'html' => 'rendered:' . $blockClass];
            }
        };
    }
}
