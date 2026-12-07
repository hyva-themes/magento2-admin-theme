<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\BlockInterface;

/**
 * Translates a PHP block that a UI form shows through `htmlContent`, such as Adobe Commerce's CMS page hierarchy.
 *
 * Register an implementation by the block's class on the editor's `blockFields` argument. The block is the instance
 * Magento created for the form, or one created from the form's declaration when the form is built outside the page
 * layout; `$record` is the saved record the form edits, for blocks that read it from elsewhere (such as the registry).
 */
interface BlockFieldInterface
{
    /**
     * Returns null to keep the complete form on Magento, or the native control:
     * `template` (PHTML rendered as the field's control), `label`, `inputs` (every name its template posts, as Magento's
     * block posts them) and `data` for the template, read there from `$block->getData('field')['block']`.
     *
     * @return array{template: string, label: string, inputs: list<string>, data: array}|null
     */
    public function prepare(BlockInterface $block, array $configuration, array $record): ?array;
}
