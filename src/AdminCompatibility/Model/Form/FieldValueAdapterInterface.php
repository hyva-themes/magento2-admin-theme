<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

interface FieldValueAdapterInterface
{
    /** Return null when the prepared control or record cannot be represented. */
    public function prepare(array $configuration, mixed $value, bool $hasRecord): ?NativeFieldValue;
}
