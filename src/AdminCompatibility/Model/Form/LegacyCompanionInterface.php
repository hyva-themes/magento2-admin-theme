<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * Carries the behaviour of a block the page layout adds beside a PHP form (a store switcher, a script block) into the
 * native form, declared in LegacyFormExtensions `companions` or `pageCompanions`.
 */
interface LegacyCompanionInterface
{
    /**
     * Inline script attributes of form elements that only call this block's script, which the native form replaces:
     * [element ID => [attribute => exact script]]. Any other script still rejects the form.
     *
     * @return array<string, array<string, string>>
     */
    public function scripts(AbstractBlock $block): array;

    /**
     * The prepared form with this block's behaviour added: switchers, field dependencies, values the block's script
     * sets. The form is Magento's form the fields were read from. Throw LegacyFormRejected when the block is not in
     * the shape the adapter knows.
     *
     * @throws LegacyFormRejected
     */
    public function apply(AbstractBlock $block, array $prepared, Form $form): array;
}
