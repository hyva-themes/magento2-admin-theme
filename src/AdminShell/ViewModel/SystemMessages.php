<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Magento\AdminNotification\Model\ResourceModel\System\Message\Collection\SynchronizedFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

class SystemMessages implements ArgumentInterface
{
    private const TAGS = ['a', 'br', 'code', 'div', 'em', 'li', 'ol', 'p', 'span', 'strong', 'ul'];

    public function __construct(
        private readonly SynchronizedFactory $collection,
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger
    ) {
    }

    public function getMessages(): array
    {
        if (!$this->authorization->isAllowed('Magento_AdminNotification::show_list')) {
            return [];
        }

        try {
            $messages = $this->collection->create()->getItems();
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not load admin system messages.', ['exception' => $exception]);
            return [];
        }

        $rows = [];
        foreach ($messages as $message) {
            $document = new DOMDocument();
            if (!$document->loadHTML(
                '<meta charset="UTF-8"><body>' . $message->getText() . '</body>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            )) {
                continue;
            }
            $body = $document->getElementsByTagName('body')->item(0);
            if (!$body instanceof DOMElement) {
                continue;
            }
            $this->sanitize($body);
            $html = '';
            foreach ($body->childNodes as $child) {
                $html .= $document->saveHTML($child);
            }
            $preview = preg_replace('~</?(?:br|div|li|p|ol|ul)>~i', ' ', $html) ?? $html;
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the notification preview to plain text before normalizing spacing.
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($preview), ENT_QUOTES | ENT_HTML5)) ?? '');
            if ($text === '') {
                continue;
            }
            $rows[] = ['severity' => (int) $message->getSeverity(), 'text' => $text, 'html' => $html];
        }
        return $rows;
    }

    private function sanitize(DOMElement $body): void
    {
        $xpath = new DOMXPath($body->ownerDocument);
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
            if ($this->isSafeLink($href)) {
                $node->setAttribute('href', $href);
                if ($newWindow) {
                    $node->setAttribute('target', '_blank');
                    $node->setAttribute('rel', 'noopener noreferrer');
                }
            }
        }
    }

    private function isSafeLink(string $url): bool
    {
        if ($url === '' || str_contains($url, '\\') || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return false;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return true;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Validate the original authority and URL scheme before rendering the link.
        $parts = parse_url($url);
        return $parts && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
