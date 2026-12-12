<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * The validation classes of Magento's legacy form elements (mage/validation.js rule names) that a native field
 * checks itself, shared by every translator of those elements.
 */
class LegacyValidation
{
    /**
     * Magento rule class => the native field's validation rule.
     */
    public const RULES = [
        'validate-number' => 'validate-number',
        'validate-digits' => 'validate-digits',
        'integer' => 'validate-integer',
        'validate-zero-or-greater' => 'validate-zero-or-greater',
        'validate-not-negative-number' => 'validate-zero-or-greater',
        'validate-url' => 'validate-url',
        'validate-code' => 'validate-code',
        'no-marginal-whitespace' => 'no-marginal-whitespace',
    ];

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Pure lookup shared by the translators.
    public static function rule(string $class): ?string
    {
        return self::RULES[$class] ?? null;
    }

    /**
     * Whether the class makes the field required: required-entry, or validate-select on a choice.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Pure lookup shared by the translators.
    public static function requires(string $class, string $type): bool
    {
        return $class === 'required-entry'
            || ($class === 'validate-select' && in_array($type, ['select', 'multiselect', 'radios'], true));
    }
}
