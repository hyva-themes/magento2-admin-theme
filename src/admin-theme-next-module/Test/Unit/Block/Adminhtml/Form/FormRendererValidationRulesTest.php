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
 * PHP-side coverage for the `validation` config emission that powers the
 * Hyvä admin client-side validator. The JS rule set lives in
 * `src/theme-admin-next/web/js/hyva-validation.js`; this test fixes the
 * PHP-side surface that hands rules to it.
 *
 * Why these tests are PHP-only:
 *
 *  - `FormRenderer::getFormValidationRules()` walks a resolved form's fields
 *    and returns a `code => rules` map keyed by Alpine state code; that's
 *    the contract templates rely on.
 *  - `normaliseValidationRules()` drops boolean-false rule entries (the
 *    legacy "disable this inherited rule" shape from
 *    `<rule name="X" xsi:type="boolean">false</rule>`).
 *
 * The JS handlers are exercised end-to-end through Playwright tests against
 * the customer_form demo form; per-rule unit tests for handlers belong in a
 * JS test runner once one is added to the project. Each supported rule and
 * its expected pass/fail inputs are documented in `docs/forms.md`.
 */
class FormRendererValidationRulesTest extends TestCase
{
    public function testNormaliseValidationRulesDropsBooleanFalseEntries(): void
    {
        $renderer = $this->makeRenderer();
        $method = new ReflectionMethod(FormRenderer::class, 'normaliseValidationRules');
        $method->setAccessible(true);

        $raw = [
            'required-entry'      => true,
            'validate-email'      => true,
            'validate-no-html-tags' => false,
            'min_text_length'     => 3,
            'max_text_length'     => 'false',
        ];

        /** @var array<string, mixed> $result */
        $result = $method->invoke($renderer, $raw);

        $this->assertArrayHasKey('required-entry', $result);
        $this->assertArrayHasKey('validate-email', $result);
        $this->assertArrayHasKey('min_text_length', $result);
        $this->assertArrayNotHasKey('validate-no-html-tags', $result);
        $this->assertArrayNotHasKey('max_text_length', $result);
        $this->assertSame(3, $result['min_text_length']);
    }

    public function testNormaliseValidationRulesIgnoresNonStringKeys(): void
    {
        $renderer = $this->makeRenderer();
        $method = new ReflectionMethod(FormRenderer::class, 'normaliseValidationRules');
        $method->setAccessible(true);

        // Magento config loaders sometimes hand us numeric keys when a rule
        // has been wrapped in a list — those have no rule name and must be
        // dropped silently.
        $raw = [
            0                  => 'something',
            ''                 => true,
            'required-entry'   => true,
        ];

        /** @var array<string, mixed> $result */
        $result = $method->invoke($renderer, $raw);

        $this->assertCount(1, $result);
        $this->assertArrayHasKey('required-entry', $result);
    }

    /**
     * @dataProvider provideRuleSurface
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $expected
     */
    public function testNormaliseValidationRulesPreservesEnabledEntries(array $input, array $expected): void
    {
        $renderer = $this->makeRenderer();
        $method = new ReflectionMethod(FormRenderer::class, 'normaliseValidationRules');
        $method->setAccessible(true);

        /** @var array<string, mixed> $result */
        $result = $method->invoke($renderer, $input);
        $this->assertSame($expected, $result);
    }

    /**
     * Cover the canonical rule shapes that Magento UI components emit. The
     * surface contract is: pass-through for everything that isn't disabled.
     *
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    public static function provideRuleSurface(): array
    {
        return [
            'required-entry true'       => [['required-entry' => true], ['required-entry' => true]],
            'validate-email true'       => [['validate-email' => true], ['validate-email' => true]],
            'validate-url true'         => [['validate-url' => true], ['validate-url' => true]],
            'validate-number true'      => [['validate-number' => true], ['validate-number' => true]],
            'validate-digits true'      => [['validate-digits' => true], ['validate-digits' => true]],
            'validate-zero-or-greater'  => [['validate-zero-or-greater' => true], ['validate-zero-or-greater' => true]],
            'validate-greater-than-zero' => [['validate-greater-than-zero' => true], ['validate-greater-than-zero' => true]],
            'validate-alphanum'         => [['validate-alphanum' => true], ['validate-alphanum' => true]],
            'validate-no-html-tags'     => [['validate-no-html-tags' => true], ['validate-no-html-tags' => true]],
            'validate-date'             => [['validate-date' => true], ['validate-date' => true]],
            'validate-date-range'       => [['validate-date-range' => 'from_date'], ['validate-date-range' => 'from_date']],
            'equal-to with selector'    => [['equal-to' => '#password'], ['equal-to' => '#password']],
            'min_text_length=3'         => [['min_text_length' => 3], ['min_text_length' => 3]],
            'max_text_length=255'       => [['max_text_length' => 255], ['max_text_length' => 255]],
            'pattern regex'             => [['pattern' => '^[a-z]+$'], ['pattern' => '^[a-z]+$']],
            'mixed with disabled'       => [
                ['required-entry' => true, 'validate-email' => true, 'validate-no-html-tags' => false],
                ['required-entry' => true, 'validate-email' => true],
            ],
        ];
    }

    public function testGetFormValidationRulesIsPublic(): void
    {
        // Smoke test — the templates call this method, so the symbol must
        // exist and be public. Cheap protection against accidental renames.
        $reflection = new ReflectionClass(FormRenderer::class);
        $this->assertTrue($reflection->hasMethod('getFormValidationRules'));
        $method = $reflection->getMethod('getFormValidationRules');
        $this->assertTrue($method->isPublic());
        $this->assertSame('array', (string) $method->getReturnType());
    }

    public function testExtraValidationRulesMergeIntoNamespaceMatch(): void
    {
        // product_form's `custom_design_to` carries no `<validation>` block
        // in vendor XML — vendor wires the date-range check via the
        // `Magento_Ui/js/form/components/group` KO component. The
        // `extraValidationRules` DI argument patches the rule back in so
        // the Hyvä client validator fires on blur/submit.
        $renderer = $this->makeRendererWithExtras(
            'product_form',
            [
                'product_form' => [
                    'custom_design_to' => [
                        'validate-date-range' => 'custom_design_from',
                    ],
                ],
            ]
        );

        $rules = $renderer->getFormValidationRules();

        $this->assertArrayHasKey('custom_design_to', $rules);
        $this->assertSame('custom_design_from', $rules['custom_design_to']['validate-date-range']);
    }

    public function testExtraValidationRulesNoOpForOtherNamespace(): void
    {
        // The extras map is keyed by namespace — a customer_form render must
        // not inherit product_form's rule additions.
        $renderer = $this->makeRendererWithExtras(
            'customer_form',
            [
                'product_form' => [
                    'custom_design_to' => [
                        'validate-date-range' => 'custom_design_from',
                    ],
                ],
            ]
        );

        $this->assertSame([], $renderer->getFormValidationRules());
    }

    public function testExtraValidationRulesIgnoresBooleanFalseExtras(): void
    {
        // Same `<rule … xsi:type="boolean">false</rule>` semantics apply to
        // the DI-injected extras layer — a `false` entry means "disable this
        // rule" and must not surface.
        $renderer = $this->makeRendererWithExtras(
            'product_form',
            [
                'product_form' => [
                    'custom_design_to' => [
                        'validate-date-range' => false,
                    ],
                ],
            ]
        );

        $rules = $renderer->getFormValidationRules();
        $this->assertArrayNotHasKey('custom_design_to', $rules);
    }

    private function makeRenderer(): FormRenderer
    {
        $reflection = new ReflectionClass(FormRenderer::class);
        /** @var FormRenderer $renderer */
        $renderer = $reflection->newInstanceWithoutConstructor();
        $dataProperty = $reflection->getProperty('_data');
        $dataProperty->setAccessible(true);
        $dataProperty->setValue($renderer, []);
        return $renderer;
    }

    /**
     * @param array<string, mixed> $extras
     */
    private function makeRendererWithExtras(string $namespace, array $extras): FormRenderer
    {
        $reflection = new ReflectionClass(FormRenderer::class);
        /** @var FormRenderer $renderer */
        $renderer = $reflection->newInstanceWithoutConstructor();
        $dataProperty = $reflection->getProperty('_data');
        $dataProperty->setAccessible(true);
        $dataProperty->setValue($renderer, ['namespace' => $namespace]);

        $extrasProperty = $reflection->getProperty('extraValidationRules');
        $extrasProperty->setAccessible(true);
        $extrasProperty->setValue($renderer, $extras);

        // Stub componentResolver so getFieldsets() → resolveForm() returns
        // null and collectFieldsForState() sees an empty resolver pass.
        $resolverStub = $this->createMock(\Hyva\AdminThemeNext\Component\ComponentResolver::class);
        $resolverStub->method('resolveForm')->willReturn(null);
        $resolverProperty = $reflection->getProperty('componentResolver');
        $resolverProperty->setAccessible(true);
        $resolverProperty->setValue($renderer, $resolverStub);

        return $renderer;
    }

}
