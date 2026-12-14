<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

/**
 * Decides whether another module's block output is plain markup a native page can print as it is.
 *
 * Plain markup is text and elements only: no scripts or styles, no event handler or Magento widget attributes, no
 * inline styles (Magento's markup hides what its scripts reveal with them), no embedded content and no form controls
 * (the native form neither validates nor posts fields it does not know). Anything else needs Magento's original page.
 *
 * `inspect()` also accepts inline scripts that are self-contained (`SelfContainedScript`) beside plain markup, and
 * returns their exact text so that the native page's policy can allow just those scripts by hash.
 */
class PlainBlockMarkup
{
    private const ELEMENTS = [
        'script' => 'script', 'noscript' => 'script', 'template' => 'script', 'style' => 'style', 'link' => 'style',
        'iframe' => 'embedded-content', 'object' => 'embedded-content', 'embed' => 'embedded-content',
        'frame' => 'embedded-content', 'frameset' => 'embedded-content', 'meta' => 'embedded-content',
        'base' => 'embedded-content', 'form' => 'form-control', 'input' => 'form-control',
        'select' => 'form-control', 'textarea' => 'form-control', 'button' => 'form-control',
    ];
    private const WIDGET_ATTRIBUTES = ['data-mage-init', 'data-bind', 'data-role', 'data-validate', 'x-data'];
    private const URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'xlink:href', 'srcdoc'];
    /** Script types a browser runs as a classic script. */
    private const CLASSIC_TYPES = ['', 'text/javascript', 'application/javascript'];

    /**
     * @param SelfContainedScript|null $scripts
     */
    public function __construct(private readonly ?SelfContainedScript $scripts = null)
    {
    }

    /**
     * Whether the markup can print on a native page with its inline scripts, and which scripts the page must allow.
     *
     * The markup outside the scripts must be plain (`blocker()`). Each script must be an inline classic script (no
     * `src`, no type other than JavaScript, no attribute but `type` and `nonce`) that is self-contained and looks up
     * only what the block's markup or the native form's `$hooks` provide. All or nothing: a block whose script cannot
     * run is not printed at all, so its markup never shows without the script that hides or reveals it.
     *
     * @param string $html
     * @param array{classes?: string[], ids?: string[]} $hooks The stock hooks the native form keeps.
     * @return array{blocker: string|null, detail: string|null, scripts: string[]} `scripts` is the exact text of each
     *         inline script, as the browser hashes it.
     */
    public function inspect(string $html, array $hooks = []): array
    {
        $scripts = [];
        $blocker = null;
        $markup = (string) preg_replace_callback(
            '/<script\b([^>]*)>(.*?)<\/script\s*>/is',
            function (array $match) use (&$scripts, &$blocker): string {
                $attribute = $this->scriptAttributeBlocker($match[1]);
                if ($attribute !== null || trim($match[2]) === '' || preg_match('/<!--|<\/?script\b/i', $match[2])) {
                    // Only a script whose text is exactly what the browser reads can be allowed by its hash.
                    $blocker ??= ['script', $attribute ?? 'script text'];
                }
                $scripts[] = $match[2];
                return '';
            },
            $html
        );
        $blocker ??= ($plain = $this->blocker($markup)) !== null ? [$plain, null] : null;
        if ($blocker === null && $scripts) {
            $known = $this->known($markup, $hooks);
            foreach ($scripts as $script) {
                $blocker ??= ($this->scripts ?? new SelfContainedScript())->blocker($script, $known);
            }
        }

        return $blocker === null
            ? ['blocker' => null, 'detail' => null, 'scripts' => $scripts]
            : ['blocker' => $blocker[0], 'detail' => $blocker[1], 'scripts' => []];
    }

    /**
     * Null when the markup is plain, otherwise what keeps it from a native page.
     *
     * @param string $html
     * @return string|null `script`, `style`, `embedded-content`, `form-control`, `event-handler`, `magento-widget`,
     *         `inline-style` or `javascript-url`.
     */
    public function blocker(string $html): ?string
    {
        if (trim($html) === '') {
            return null;
        }
        // Checked on the source too: the HTML parser may move or drop what it does not expect.
        if (preg_match('/<\s*script\b|x-magento-init/i', $html)) {
            return 'script';
        }
        if (preg_match('/<\s*style\b/i', $html)) {
            return 'style';
        }
        foreach ($this->elements($html) as $element) {
            /** @var \DOMElement $element */
            $blocker = self::ELEMENTS[strtolower($element->nodeName)] ?? null;
            if ($blocker !== null) {
                return $blocker;
            }
            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->nodeName);
                $value = (string) $attribute->nodeValue;
                if (str_starts_with($name, 'on')) {
                    return 'event-handler';
                }
                if (in_array($name, self::WIDGET_ATTRIBUTES, true) || str_starts_with($name, 'x-')
                    || str_starts_with($name, '@') || str_starts_with($name, ':')
                ) {
                    return 'magento-widget';
                }
                if ($name === 'style') {
                    return 'inline-style';
                }
                $url = (string) preg_replace('/[\x00-\x20]+/', '', $value);
                if (in_array($name, self::URL_ATTRIBUTES, true) && preg_match('/^(javascript|vbscript|data):/i', $url)) {
                    return 'javascript-url';
                }
            }
        }

        return null;
    }

    /**
     * The exact text of each inline classic script in the markup, for a block declared native.
     *
     * @param string $html
     * @return string[]
     */
    public function inlineScripts(string $html): array
    {
        preg_match_all('/<script\b([^>]*)>(.*?)<\/script\s*>/is', $html, $matches, PREG_SET_ORDER);
        $scripts = [];
        foreach ($matches as $match) {
            if ($this->scriptAttributeBlocker($match[1]) === null && trim($match[2]) !== ''
                && !preg_match('/<!--|<\/?script\b/i', $match[2])
            ) {
                $scripts[] = $match[2];
            }
        }

        return $scripts;
    }

    /**
     * What the markup offers to a script's lookups, plus the native form's hooks.
     *
     * @param string $markup
     * @param array{classes?: string[], ids?: string[]} $hooks
     * @return array{classes: string[], ids: string[], tags: string[], attributes: string[]}
     */
    private function known(string $markup, array $hooks): array
    {
        $known = ['classes' => $hooks['classes'] ?? [], 'ids' => $hooks['ids'] ?? [], 'tags' => [], 'attributes' => []];
        foreach ($this->elements($markup) as $element) {
            $known['tags'][] = strtolower($element->nodeName);
            foreach ($element->attributes as $attribute) {
                $known['attributes'][] = strtolower($attribute->nodeName);
            }
            $known['ids'][] = $element->getAttribute('id');
            array_push($known['classes'], ...(preg_split('/\s+/', $element->getAttribute('class')) ?: []));
        }

        return array_map(static fn (array $names): array => array_values(array_unique(array_filter($names))), $known);
    }

    /**
     * Null when a script tag's attributes make it an inline classic script, otherwise the attribute in the way.
     *
     * @param string $attributes The source between `<script` and `>`.
     * @return string|null
     */
    private function scriptAttributeBlocker(string $attributes): ?string
    {
        if (!preg_match('/^(?:\s+[\w:-]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*\s*$/', $attributes)) {
            return 'attributes';
        }
        foreach ($this->elements('<span' . $attributes . '></span>') as $element) {
            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->nodeName);
                if ($name === 'type'
                    && in_array(strtolower(trim((string) $attribute->nodeValue)), self::CLASSIC_TYPES, true)
                ) {
                    continue;
                }
                if ($name !== 'nonce') {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * The elements of an HTML fragment.
     *
     * @param string $html
     * @return \DOMElement[]
     */
    private function elements(string $html): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return iterator_to_array((new \DOMXPath($document))->query('//body//*') ?: [], false);
    }
}
