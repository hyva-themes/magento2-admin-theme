<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\AbstractBlock;

/**
 * Reads a tab of a PHP form that is not a form block (an option table, a label list), declared in
 * LegacyFormExtensions `tabs`.
 */
interface LegacyTabAdapterInterface
{
    /**
     * Sections for the tab: ['groups' => [...], 'hidden' => [...]] like LegacyFormElements::translate(), plus any
     * prepared keys the tab needs (merged into the prepared form; `handles` are added to the page's handles).
     *
     * @throws LegacyFormRejected
     */
    public function translate(AbstractBlock $tab, string $label, LegacyFormElements $elements): array;
}
