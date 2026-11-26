<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

interface FieldValidatorInterface
{
    public function constraint(mixed $setting): ?PatternValidation;
}
