<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Util;

/** Port of mini-svg-data-uri (the tiny `data:image/svg+xml,` encoding used by @tailwindcss/forms). */
final class SvgDataUri
{
    /** @var list<array{0:string,1:string,2:string}>|null */
    private static ?array $names = null;

    public static function encode(string $svg): string
    {
        if (strncmp($svg, "\xEF\xBB\xBF", 3) === 0) {
            $svg = (string) substr($svg, 3);
        }
        $body = self::shorterNames((string)preg_replace('/\s+/', ' ', trim($svg)));
        $body = str_replace('"', "'", $body);
        return 'data:image/svg+xml,' . self::payload($body);
    }

    private static function shorterNames(string $s): string
    {
        self::$names ??= json_decode((string)file_get_contents(__DIR__ . '/../../resources/plugins/svg-color-names.json'), true);
        foreach (self::$names as [$name, $source, $flags]) {
            $re = '~' . str_replace('~', '\~', $source) . '~' . (strpos($flags, 'i') !== false ? 'i' : '');
            if (preg_match($re, $s)) {
                $s = (string)preg_replace($re, $name, $s);
            }
        }
        return $s;
    }

    /** encodeURIComponent(), then the same hex-pair clean-up as mini-svg-data-uri. */
    private static function payload(string $s): string
    {
        $enc = strtr(rawurlencode($s), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
        return (string)preg_replace_callback('/%[\dA-F]{2}/', static function (array $m): string {
            switch ($m[0]) {
                case '%20':
                    return ' ';
                case '%3D':
                    return '=';
                case '%3A':
                    return ':';
                case '%2F':
                    return '/';
                default:
                    return strtolower($m[0]);
            }
        }, $enc);
    }
}
