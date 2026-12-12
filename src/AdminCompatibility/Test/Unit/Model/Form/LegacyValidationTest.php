<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\LegacyValidation;
use PHPUnit\Framework\TestCase;

class LegacyValidationTest extends TestCase
{
    public function testPinsTheMagentoRuleClassesANativeFieldChecks(): void
    {
        self::assertSame([
            'validate-number' => 'validate-number',
            'validate-digits' => 'validate-digits',
            'integer' => 'validate-integer',
            'validate-zero-or-greater' => 'validate-zero-or-greater',
            'validate-not-negative-number' => 'validate-zero-or-greater',
            'validate-url' => 'validate-url',
            'validate-code' => 'validate-code',
            'no-marginal-whitespace' => 'no-marginal-whitespace',
        ], LegacyValidation::RULES);
        self::assertSame('validate-integer', LegacyValidation::rule('integer'));
        self::assertNull(LegacyValidation::rule('validate-integer'), 'not a Magento class name');
        self::assertNull(LegacyValidation::rule('validate-email'), 'changes the field type instead');
    }

    public function testRequiredEntryAndAChoiceSelectMakeTheFieldRequired(): void
    {
        self::assertTrue(LegacyValidation::requires('required-entry', 'text'));
        foreach (['select', 'multiselect', 'radios'] as $type) {
            self::assertTrue(LegacyValidation::requires('validate-select', $type), $type);
        }
        self::assertFalse(LegacyValidation::requires('validate-select', 'text'));
        self::assertFalse(LegacyValidation::requires('required', 'text'), 'a style class');
    }
}
