<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

final class PatternValidation implements FieldValidatorInterface
{
    public function __construct(public readonly string $pattern, public readonly string $message)
    {
    }

    public function constraint(mixed $setting): ?self
    {
        return in_array($setting, [true, 1, '1'], true) ? $this : null;
    }
}
