<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Avatar;

/**
 * The name and initials an admin is shown with: "John Doe" is "JD", one name gives one letter, and an admin without
 * names falls back to their username.
 */
final class Initials
{
    public static function name(?string $firstName, ?string $lastName, ?string $username): string
    {
        $name = trim(self::clean($firstName) . ' ' . self::clean($lastName));

        return $name !== '' ? $name : self::clean($username);
    }

    public static function of(?string $firstName, ?string $lastName, ?string $username): string
    {
        $letters = self::letter($firstName) . self::letter($lastName);

        return mb_strtoupper($letters !== '' ? $letters : self::letter($username), 'UTF-8');
    }

    /**
     * The first character of a name (a whole grapheme where intl is available, so "Émile" keeps its accent).
     */
    private static function letter(?string $value): string
    {
        $value = self::clean($value);
        if ($value === '') {
            return '';
        }
        if (function_exists('grapheme_substr')) {
            $letter = grapheme_substr($value, 0, 1);
            if (is_string($letter) && $letter !== '') {
                return $letter;
            }
        }

        return mb_substr($value, 0, 1, 'UTF-8');
    }

    private static function clean(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    }
}
