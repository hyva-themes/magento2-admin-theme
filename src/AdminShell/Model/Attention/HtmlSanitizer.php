<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Hyva\AdminShell\Model\Attention\Action\Link;

/**
 * Reduces a Magento system message to a few text tags and safe links, with every other attribute removed.
 */
class HtmlSanitizer
{
    private const TAGS = ['a', 'b', 'br', 'code', 'div', 'em', 'i', 'li', 'ol', 'p', 'span', 'strong', 'ul'];

    public function sanitize(string $html): string
    {
        $body = $this->parse($html);
        return $body === null ? '' : $this->toHtml($body);
    }

    /**
     * @return DOMElement|null The sanitised <body>, for callers that rework the markup further.
     */
    public function parse(string $html): ?DOMElement
    {
        if (trim($html) === '') {
            return null;
        }
        $document = new DOMDocument();
        if (!$document->loadHTML(
            '<meta charset="UTF-8"><body>' . $html . '</body>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        )) {
            return null;
        }
        $body = $document->getElementsByTagName('body')->item(0);
        if (!$body instanceof DOMElement) {
            return null;
        }

        $xpath = new DOMXPath($document);
        foreach ($xpath->query('.//* | .//comment() | .//processing-instruction()', $body) as $node) {
            if (!$node instanceof DOMElement || !in_array($node->tagName, self::TAGS, true)) {
                $node->parentNode?->removeChild($node);
                continue;
            }
            $href = $node->tagName === 'a' ? $node->getAttribute('href') : '';
            $newWindow = $node->getAttribute('target') === '_blank';
            while ($node->hasAttributes()) {
                $node->removeAttributeNode($node->attributes->item(0));
            }
            if (Link::isSafeUrl($href)) {
                $node->setAttribute('href', $href);
                if ($newWindow) {
                    $node->setAttribute('target', '_blank');
                    $node->setAttribute('rel', 'noopener noreferrer');
                }
            }
        }
        return $body;
    }

    public function toHtml(DOMElement $body): string
    {
        $html = '';
        foreach ($body->childNodes as $child) {
            $html .= $body->ownerDocument->saveHTML($child);
        }
        return trim($html);
    }

    public function toText(string $html): string
    {
        $spaced = preg_replace('~</?(?:br|div|li|p|ol|ul)\b[^>]*>~i', ' ', $html) ?? $html;
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode to plain text before normalising spacing.
        $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5);
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
