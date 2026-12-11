<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\View;

use Magento\Framework\Escaper;
use Magento\Framework\Translate\InlineInterface;

/**
 * Magento's escaper with a compact encoding for values echoed inside quoted HTML attributes.
 *
 * The stock escapeHtmlAttr() turns every character outside [A-Za-z0-9,._-] into an entity, so a space becomes
 * "&#x20;". Inside a double- or single-quoted attribute only the quotes, "&", "<" and ">" need encoding, and the
 * browser decodes both encodings to the same attribute value. This escaper encodes just those (always both quotes),
 * keeps Magento's replacement of control characters and its encoding of carriage return (which the browser would
 * otherwise read as a line feed), and falls back to the stock encoding while inline translation is on. Invalid UTF-8
 * is replaced with U+FFFD where Magento's escaper throws.
 *
 * Never use its escapeHtmlAttr() output in an unquoted attribute, a script or style element, or a JavaScript string:
 * there the stock output stays safe by accident and this one does not. UseCompactEscaper hands it to the templates of
 * opted-in modules only, and a unit test checks this package's templates for unquoted uses.
 */
class CompactEscaper extends Escaper
{
    /** Characters Magento replaces (C0 controls but tab, line feed and carriage return; DEL) or encodes (CR). */
    private const CONTROL = '/[\x00-\x08\x0B-\x1F\x7F]/';
    private const CONTROL_BYTES = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0B\x0C\x0D\x0E\x0F"
        . "\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F\x7F";

    public function __construct(
        private readonly InlineInterface $inlineTranslation
    ) {
    }

    /**
     * @param string|int|float|null $string
     * @param bool $escapeSingleQuote
     * @return string
     */
    public function escapeHtmlAttr($string, $escapeSingleQuote = true)
    {
        if (!$escapeSingleQuote || $this->inlineTranslation->isAllowed()) {
            return parent::escapeHtmlAttr($string, $escapeSingleQuote);
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.DiscouragedWithAlternative -- Preserve compact HTML5 attribute encoding.
        $escaped = htmlspecialchars((string) $string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        if (strpbrk($escaped, self::CONTROL_BYTES) === false) {
            return $escaped;
        }

        return (string) preg_replace_callback(
            self::CONTROL,
            static fn (array $match): string => $match[0] === "\r" ? '&#x0D;' : '&#xFFFD;',
            $escaped
        );
    }
}
