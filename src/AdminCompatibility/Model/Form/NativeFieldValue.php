<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

final class NativeFieldValue
{
    public function __construct(
        public readonly string $template,
        public readonly string $value,
        public readonly array $parameters = []
    ) {
    }
}
