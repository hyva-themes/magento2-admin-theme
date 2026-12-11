<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api\QuickSearch;

/**
 * An action that lists itself in Quick Search: register it in the `actions` argument of
 * Hyva\AdminImprovements\Model\QuickSearch\Actions and the built-in Registered Actions provider finds it by its title
 * and keywords. No provider of its own is needed.
 *
 * @api
 */
interface DescribedSearchActionInterface extends SearchActionInterface
{
    /** Translated title shown as the result. */
    public function getTitle(): string;

    /** Translated one-line description shown under the title; may be ''. */
    public function getDescription(): string;

    /** @return string[] Translated aliases matched in addition to the title. */
    public function getKeywords(): array;

    /** Whether the action affects every store view; the review then shows All store views as its scope. */
    public function isGlobal(): bool;
}
