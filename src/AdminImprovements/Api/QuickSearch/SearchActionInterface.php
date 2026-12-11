<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

/**
 * An operation Quick Search can run after the admin reviews it. Register it in the `actions` argument of
 * Hyva\AdminImprovements\Model\QuickSearch\Actions.
 *
 * @api
 */
interface SearchActionInterface
{
    public function isAllowed(): bool;

    public function getConfirmation(): string;

    public function execute(SearchContext $context): string;
}
