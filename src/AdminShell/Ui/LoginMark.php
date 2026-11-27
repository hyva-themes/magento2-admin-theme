<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Ui;

use Magento\Framework\Escaper;

/**
 * The Hyvä mark at the top of each sign-in screen. Each card is masked by the other, so the cut-out moves as
 * the cards part and come together (animated in login.css).
 */
class LoginMark
{
    private const OUTLINE = 'M22 6L17.9189 18H2L6.05957 6H22ZM4.78809 16H16.4863L19.207 8H7.49414L4.78809 16Z';
    private const SOLID = 'M26 10L10.0597 10L6 22H21.9189L26 10Z';

    public function __construct(private readonly Escaper $escaper)
    {
    }

    public function svg(string $label, string $class = 'ha-login-mark'): string
    {
        $mask = 'ha-login-mark-' . bin2hex(random_bytes(3));
        $area = 'maskUnits="userSpaceOnUse" x="-4" y="-4" width="36" height="36"';
        $ground = '<rect x="-4" y="-4" width="36" height="36" fill="#fff"/>';

        return '<svg class="' . $this->escaper->escapeHtmlAttr($class) . '" viewBox="0 0 28 28" fill="none" role="img" aria-label="'
            . $this->escaper->escapeHtmlAttr($label) . '"><defs>'
            . '<mask id="' . $mask . '-a" ' . $area . '>' . $ground . '<path class="hb-s" d="' . self::SOLID . '" fill="#000"/></mask>'
            . '<mask id="' . $mask . '-b" ' . $area . '>' . $ground
            . '<path class="hb-o" d="' . self::OUTLINE . '" fill="#000" fill-rule="evenodd"/></mask></defs>'
            . '<g mask="url(#' . $mask . '-a)"><path class="hb-o" d="' . self::OUTLINE . '" fill="currentColor" fill-rule="evenodd"/></g>'
            . '<g mask="url(#' . $mask . '-b)"><path class="hb-s" d="' . self::SOLID . '" fill="currentColor"/></g></svg>';
    }
}
