<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

final class UseOriginalForm implements FieldValueAdapterInterface
{
    public function prepare(array $configuration, mixed $value, bool $hasRecord): ?NativeFieldValue
    {
        return null;
    }
}
