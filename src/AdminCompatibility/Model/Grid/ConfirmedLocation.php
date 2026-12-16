<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

/**
 * Reads Magento's confirmSetLocation('message', 'url') handler: a link the user confirms first, opened with GET.
 */
class ConfirmedLocation
{
    /**
     * A JavaScript string literal in either quote style, with only the escapes JSON also reads, plus \'.
     */
    private const LITERAL = '([\'"])((?:(?!\%1$d)[^\x5c\x00-\x1f]|\x5c(?:[\'"\x5c/bfnrt]|u[0-9a-fA-F]{4}))*)\%1$d';

    /**
     * The confirmation message (as plain text) and the URL, or null when the handler is anything else.
     *
     * @param mixed $click
     * @return array{message: string, url: string}|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless parser.
    public static function parse(mixed $click): ?array
    {
        if (!is_string($click) || !preg_match(
            '~\AconfirmSetLocation\(\s*' . sprintf(self::LITERAL, 1) . '\s*,\s*' . sprintf(self::LITERAL, 3)
                . '\s*\)\s*;?\z~D',
            trim($click),
            $match
        )) {
            return null;
        }
        $message = self::decode($match[2]);
        $url = self::decode($match[4]);
        if ($message === null || $url === null || trim($message) === '' || trim($url) === '') {
            return null;
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Magento escapes the message as HTML too.
        return ['message' => html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'url' => $url];
    }

    /**
     * The value of a string literal's body: \' becomes ', a bare " is escaped, the rest is read as JSON.
     *
     * @param string $body
     * @return string|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless parser.
    private static function decode(string $body): ?string
    {
        $json = (string) preg_replace_callback(
            '~\x5c(?:u[0-9a-fA-F]{4}|.)|"~s',
            static fn (array $token): string => match ($token[0]) {
                '"' => '\\"',
                "\\'" => "'",
                default => $token[0],
            },
            $body
        );
        $value = json_decode('"' . $json . '"', false);

        return is_string($value) ? $value : null;
    }
}
