<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use DOMDocument;
use DOMElement;
use DOMText;
use Stringable;

class PreparedHtml
{
    private const TAGS = ['a', 'b', 'br', 'code', 'div', 'em', 'i', 'p', 'small', 'span', 'strong'];

    private const TONES = [
        'grid-severity-critical' => 'danger',
        'grid-severity-major' => 'warning',
        'grid-severity-minor' => 'neutral',
        'grid-severity-notice' => 'success',
    ];

    public function normalise(mixed $value): ?array
    {
        if ($value !== null && !is_scalar($value) && !$value instanceof Stringable) {
            return null;
        }
        $html = (string) $value;
        if (strpbrk($html, '<&') === false) {
            return ['label' => $html, 'nodes' => $html === '' ? [] : [['text' => $html]]];
        }

        $document = new DOMDocument();
        $parsed = $document->loadHTML(
            '<html><head><meta charset="UTF-8"></head><body><div>' . $html . '</div></body></html>',
            LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
        );
        $body = $document->getElementsByTagName('body')->item(0);
        $root = $body?->firstChild;
        if (!$parsed || !$root instanceof DOMElement || $root->tagName !== 'div'
            || $body->childNodes->length !== 1 || $document->getElementsByTagName('head')->item(0)?->childNodes->length !== 1
        ) {
            return null;
        }

        $nodes = $this->children($root);

        return $nodes === null ? null : ['label' => trim($root->textContent), 'nodes' => $nodes];
    }

    private function children(DOMElement $element): ?array
    {
        $nodes = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMText) {
                $nodes[] = ['text' => $child->data];
                continue;
            }
            if (!$child instanceof DOMElement || !in_array($child->tagName, self::TAGS, true)) {
                return null;
            }
            $tag = $child->tagName;
            $allowed = $tag === 'a' ? ['class', 'title', 'href', 'target', 'rel'] : ['class', 'title', 'style'];
            foreach ($child->attributes as $attribute) {
                if (!in_array($attribute->name, $allowed, true)) {
                    return null;
                }
            }
            $descendants = $this->children($child);
            if ($descendants === null) {
                return null;
            }
            $node = ['tag' => $tag, 'children' => $descendants];
            if ($child->hasAttribute('title')) {
                $node['title'] = $child->getAttribute('title');
            }
            foreach (preg_split('/\s+/', $child->getAttribute('class')) as $class) {
                if (isset(self::TONES[$class])) {
                    $node['tone'] = self::TONES[$class];
                    break;
                }
            }
            if ($tag === 'a') {
                $url = $child->getAttribute('href');
                $target = $child->getAttribute('target') ?: '_self';
                if (!$this->isLink($url) || !in_array($target, ['_blank', '_self'], true)) {
                    return null;
                }
                $node['href'] = $url;
                $node['target'] = $target;
            }
            $nodes[] = $node;
        }

        return $nodes;
    }

    private function isLink(string $url): bool
    {
        if ($url === '' || preg_match('~[\x00-\x20\x7f\x5c]~', $url) || str_starts_with($url, '//')) {
            return false;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $parts = parse_url($url);

        return $parts && !isset($parts['user']) && !isset($parts['pass'])
            && (str_starts_with($url, '/')
                || (in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) && !empty($parts['host'])));
    }
}
