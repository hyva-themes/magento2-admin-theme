<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

/**
 * Decides whether another module's inline script can run on a native page as it is.
 *
 * A script qualifies when it is self-contained: plain browser JavaScript that needs nothing from Magento's script
 * runtime (RequireJS, jQuery, Prototype, Knockout, `varienForm`, the admin's globals), evaluates no strings, writes no
 * markup, and looks up only elements the native page is known to have: those of the block's own markup and the stock
 * hooks the native form keeps. Lookups are checked through literal selectors only; a selector built at run time, or
 * one using pseudo-classes, cannot be checked, so the script does not qualify. When in doubt the answer is a blocker.
 */
class SelfContainedScript
{
    /** What betrays a script that needs Magento's script runtime or would break under the native policy. */
    private const RUNTIME = [
        '/(?<![\w$.])(?:require|requirejs|define)\s*[(.]/' => 'require',
        '/\bjQuery\b|(?<![\w$.])\$\$?\s*\(|(?<![\w$.])\$\./' => 'jquery',
        '/\b(?:Ajax\.\w|Event\.observe\b|Class\.create\b|Prototype\.\w|Element\.(?:extend|observe|update|insert)\b|'
            . 'Form\.(?:Element|serialize)\b)/' => 'prototype',
        '/\b(?:ko|knockout)\.\w/' => 'knockout',
        '/x-magento-init|data-mage-init|data-bind/' => 'magento-widget',
        '/\b(?:varien\w*|FORM_KEY|BASE_URL|editForm|productConfigure|AdminOrder)\b/' => 'magento-global',
        '/(?<![\w$.])(?:eval|Function)\s*\(|\bnew\s+Function\b|\bset(?:Timeout|Interval)\s*\(\s*[\'"`]/'
            => 'eval',
        '/\b(?:import|importScripts)\s*\(|^\s*(?:import|export)\s/m' => 'module',
        '/\.(?:innerHTML|outerHTML)\s*\+?=|\binsertAdjacentHTML\s*\(|\bdocument\.write(?:ln)?\s*\(|'
            . '\bsetAttribute\s*\(\s*[\'"](?:style|on\w+)[\'"]|\bcreateContextualFragment\b/' => 'markup-injection',
    ];
    private const LOOKUPS = 'querySelector|querySelectorAll|closest|matches|getElementById|getElementsByClassName|'
        . 'getElementsByTagName|getElementsByName';
    /** Tags every native document form has with Magento's own names and meaning. */
    private const FORM_TAGS = ['form', 'input', 'textarea', 'button'];
    /** Attributes that keep Magento's values on the native form. */
    private const FORM_ATTRIBUTES = ['name', 'type', 'value'];

    /**
     * Null when the script can run on the native page, otherwise what keeps it from there.
     *
     * @param string $script The script's text.
     * @param array{classes?: string[], ids?: string[], tags?: string[], attributes?: string[]} $known What the page
     *        has: the block's own markup plus the native form's stock hooks.
     * @return array{0: string, 1: string}|null The blocker (`script-runtime` or `script-target`) and its detail.
     */
    public function blocker(string $script, array $known): ?array
    {
        foreach (self::RUNTIME as $pattern => $needs) {
            if (preg_match($pattern, $script)) {
                return ['script-runtime', $needs];
            }
        }
        $calls = preg_match_all('/(?<![\w$])(?:' . self::LOOKUPS . ')\s*\(/', $script);
        $literal = preg_match_all(
            '/(?<![\w$])(' . self::LOOKUPS . ')\s*\(\s*(?:\'([^\'\\\\\n]*)\'|"([^"\\\\\n]*)")\s*\)/',
            $script,
            $lookups,
            PREG_SET_ORDER
        );
        if ($calls !== $literal) {
            return ['script-target', 'dynamic selector'];
        }
        foreach ($lookups as $lookup) {
            $value = trim(($lookup[3] ?? '') !== '' ? $lookup[3] : $lookup[2]);
            $selector = match ($lookup[1]) {
                'getElementById' => '#' . $value,
                'getElementsByClassName' => '.' . implode('.', preg_split('/\s+/', $value) ?: []),
                'getElementsByName' => '[name]',
                default => $value,
            };
            if (!$this->isKnown($selector, $known)) {
                return ['script-target', $value];
            }
        }

        return null;
    }

    /**
     * True when every part of the selector names something the page has.
     *
     * @param string $selector
     * @param array<string,string[]> $known
     * @return bool
     */
    private function isKnown(string $selector, array $known): bool
    {
        $compound = '/^(?:[a-zA-Z][\w-]*)?(?:\.[\w-]+|#[\w-]+|'
            . '\[[\w-]+(?:[~|^$*]?=(?:"[^"]*"|\'[^\']*\'|[\w-]+))?\])*$/';
        foreach (explode(',', $selector) as $group) {
            $parts = preg_split('/\s*[>+~]\s*|\s+/', trim($group)) ?: [];
            foreach ($parts as $part) {
                if ($part === '' || !preg_match($compound, $part)) {
                    return false;
                }
                $bare = (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '""', $part);
                preg_match_all('/^[a-zA-Z][\w-]*|\.([\w-]+)|#([\w-]+)|\[([\w-]+)/', $bare, $simple, PREG_SET_ORDER);
                foreach ($simple as $match) {
                    $found = match (true) {
                        ($match[3] ?? '') !== '' => in_array(strtolower($match[3]), [
                            ...self::FORM_ATTRIBUTES, ...($known['attributes'] ?? []),
                        ], true),
                        ($match[2] ?? '') !== '' => in_array($match[2], $known['ids'] ?? [], true),
                        ($match[1] ?? '') !== '' => in_array($match[1], $known['classes'] ?? [], true),
                        default => in_array(
                            strtolower($match[0]),
                            [...self::FORM_TAGS, ...($known['tags'] ?? [])],
                            true
                        ),
                    };
                    if (!$found) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
