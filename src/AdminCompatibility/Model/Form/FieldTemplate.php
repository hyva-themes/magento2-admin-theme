<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

final class FieldTemplate implements FieldRendererInterface
{
    public function __construct(
        private readonly string $template,
        private readonly string $formElement
    ) {
    }

    public function templateFor(array $configuration): ?string
    {
        return ($configuration['formElement'] ?? null) === $this->formElement ? $this->template : null;
    }
}
