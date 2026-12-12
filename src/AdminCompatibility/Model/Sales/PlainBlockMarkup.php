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
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        foreach ((new \DOMXPath($document))->query('//body//*') as $element) {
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
}
