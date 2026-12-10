<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Framework\View\LayoutInterface;

/**
 * Blocks other modules add to the `login.content` container of the sign-in, password and two-step verification
 * pages, such as a notice beside the sign-in form.
 *
 * Magento renders them as siblings of the form, outside it, so the Hyvä Admin page renders their HTML before or after
 * its card, in the same order. The page loads no RequireJS: a block whose markup needs it keeps the original page.
 */
class LoginAdditions
{
    private const CONTAINER = 'login.content';
    /** Markup that only works with Magento's RequireJS loader. */
    private const REQUIREJS_MARKUP =
        '~text/x-magento-init|data-mage-init|\brequire\.config\b|\b(?:require|define)\s*\(\s*[\[\'"]~i';

    /**
     * @param string $form the form block the page renders itself
     * @param string[] $known other children of the container the page renders itself
     * @return array{before: string[], after: string[]}|null null when a block cannot work on the page
     */
    public function render(LayoutInterface $layout, string $form, array $known): ?array
    {
        $additions = ['before' => [], 'after' => []];
        $position = 'before';
        foreach ($layout->getChildNames(self::CONTAINER) as $child) {
            if ($child === $form) {
                $position = 'after';
                continue;
            }
            if (in_array($child, $known, true)) {
                continue;
            }
            $html = trim((string) $layout->renderElement($child, false));
            if (preg_match(self::REQUIREJS_MARKUP, $html)) {
                return null;
            }
            if ($html !== '') {
                $additions[$position][] = $html;
            }
        }

        return $additions;
    }
}
