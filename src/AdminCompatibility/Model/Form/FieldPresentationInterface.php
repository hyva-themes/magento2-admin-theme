<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * Chooses how a stock field is shown without changing what it posts: the hints it returns are added to the field
 * array the shared field template reads (for example `toggles` for the Default choice control). Register one in the
 * `presentations` argument of FieldExtensions; return null for every field it does not recognise.
 */
interface FieldPresentationInterface
{
    /**
     * Presentation hints for one field.
     *
     * @param array $configuration the field's UI component configuration
     * @return array<string, mixed>|null presentation hints, or null to leave the field as it is
     */
    public function present(array $configuration): ?array;
}
