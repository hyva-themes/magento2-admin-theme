<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\UiComponentInterface;

interface FormSectionInterface
{
    /**
     * Translate one fieldset of a discovered form. Magento's merged configuration renders the other fieldsets.
     * The record is null while the form's structure is checked. Return null to keep the complete form on Magento.
     */
    public function translate(UiComponentInterface $section, ?array $record, string $namespace): ?NativeSection;
}
