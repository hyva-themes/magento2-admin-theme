<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * A section that can show the values of a rejected save again.
 *
 * Editors that keep a draft after Magento rejects a save (the Category editor) pass the submitted values of the
 * section's record keys, including none when the section posted nothing. A section without this interface keeps a
 * draft that contains its keys on the original Magento page.
 */
interface FormSectionDraftInterface
{
    /**
     * @param array<string, mixed> $values submitted values of the section's record keys
     * @return NativeSection|null the section showing these values, or null to keep the draft on Magento
     */
    public function restore(NativeSection $section, array $values): ?NativeSection;
}
