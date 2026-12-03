<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/**
 * The value deny-list both engines apply to CSS that is generated from untrusted class names (security audit F-04,
 * CWE-79/CWE-116): HTML breakers, legacy script hooks, remote imports, dangerous `url()` schemes and control characters.
 *
 * `data:` URLs: `data:text/html` and every `data:application/...` type are refused except the font types (`application/font-*`,
 * `application/x-font-*`, `application/vnd.ms-fontobject`), which browsers cannot run, so `url(data:application/font-woff2;base64,...)`
 * works. Images (`data:image/*`, svg included) were never refused; an svg that contains a literal `<script`, `</style` or `<!--`
 * is, in Tailwind 4 (HTML breakers); write such markup percent-encoded (`%3Cstyle%3E`) or base64 to keep it.
 *
 * Remote `url()` (`https://host/a.png`, `//host/a.png`) is a decision, not an oversight: themes load fonts and images from
 * CDNs, so it is allowed by default (Tailwind itself allows it). {@see hasRemoteUrl()} is the check behind the optional
 * `allowRemoteUrls => false` mode of the Tailwind 4 compiler for content that must not make browsers fetch anything.
 */
final class CssSafety
{
    private const DANGEROUS = '/expression\(|-moz-binding|behavior:|@import|javascript:|vbscript:|data:text\/html|data:application(?!\/(?:x-)?font[-.]|\/vnd\.ms-fontobject)|livescript:|<\/?script/';
    /** the same without `behavior:`: a class name such as `[scroll-behavior:smooth]` is legitimate text of a selector */
    private const DANGEROUS_IN_NAMES = '/expression\(|-moz-binding|@import|javascript:|vbscript:|data:text\/html|data:application(?!\/(?:x-)?font[-.]|\/vnd\.ms-fontobject)|livescript:|<\/?script/';
    private const CONTROL = '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f<]/';
    /** Tailwind 4 prints `<` escaped (`HtmlSafe`) and has legitimate `<` (`@property` syntax `"<color>"`): only HTML breakers are refused there */
    private const CONTROL_LENIENT = '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/';
    private const HTML_BREAKERS = '/<\/?(?:script|style)|<!--/';

    /** The text could run script or load active content (selectors, properties, values, at-rule parameters). */
    public static function isUnsafe(string $v, bool $anyAngleBracket = true): bool
    {
        if (preg_match($anyAngleBracket ? self::CONTROL : self::CONTROL_LENIENT, $v)) {
            return true;
        }
        $n = self::normalize($v);
        return (bool) preg_match(self::DANGEROUS, $n) || (!$anyAngleBracket && preg_match(self::HTML_BREAKERS, $n));
    }

    /** A selector or at-rule name/parameter text: like {@see isUnsafe()} but `behavior:` inside a class name is fine (the property is checked on its own). */
    public static function isUnsafeName(string $v, bool $anyAngleBracket = true): bool
    {
        if (preg_match($anyAngleBracket ? self::CONTROL : self::CONTROL_LENIENT, $v)) {
            return true;
        }
        $n = self::normalize($v);
        return (bool) preg_match(self::DANGEROUS_IN_NAMES, $n) || (!$anyAngleBracket && preg_match(self::HTML_BREAKERS, $n));
    }

    /** A property name that can run script or bind behaviour: `-moz-binding`, `behavior`, `-ms-behavior` (and the generic checks). */
    public static function isUnsafeProperty(string $p, bool $anyAngleBracket = true): bool
    {
        return self::isUnsafe($p, $anyAngleBracket) || in_array(self::normalize($p), ['behavior', '-ms-behavior'], true);
    }

    /** The value loads something from another host: `url()`, `image()`, `image-set()` or `src()` with `http:`, `https:`, `ftp:`, `ws:` or `//host`. */
    public static function hasRemoteUrl(string $v): bool
    {
        return (bool) preg_match('~(?:url|image|image-set|src|cross-fade)\(["\']?(?:https?:|ftp:|wss?:|//)|@import["\']?(?:https?:|//)~', self::normalize($v));
    }

    /** Lower-cased text with CSS escapes decoded (`\53 cript` is `Script`) and white space and control characters removed. */
    private static function normalize(string $v): string
    {
        $decoded = $v;
        if (strpos($v, '\\') !== false) {
            $decoded = (string) preg_replace_callback('/\\\\(?:([0-9a-fA-F]{1,6})[ \t\n\r\f]?|(.))/s', static function (array $m): string {
                if (isset($m[2]) && $m[2] !== '') {
                    return $m[2];
                }
                $cp = hexdec($m[1]);
                return $cp > 0 && $cp < 0x110000 && ($cp < 0xD800 || $cp > 0xDFFF) ? (function_exists('mb_chr') ? (string) mb_chr($cp, 'UTF-8') : chr($cp & 0xFF)) : '';
            }, $v);
        }
        return strtolower((string) preg_replace('/[\x00-\x20]+/', '', $decoded));
    }
}
