<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Makes generated CSS safe to embed in HTML (`<style>…</style>`, inline `<link>` fallbacks, templates).
 *
 * Class names and arbitrary values come from content files, which are untrusted: `content-['</style><script>…']` would
 * otherwise print `</style>` into the stylesheet and let the rest of the value break out of the element. Every `<` that
 * is not a comparison operator (`<` followed by whitespace or `=`, as in `@media (width < 48rem)`) is written as the CSS
 * escape `\3c `, which means the same character inside strings, identifiers, selectors and values.
 */
final class HtmlSafe
{
    public static function css(string $css): string
    {
        if (strpos($css, '<') === false) {
            return $css;
        }
        return (string) preg_replace('/<(?![\s=])/', '\\\\3c ', $css);
    }
}
