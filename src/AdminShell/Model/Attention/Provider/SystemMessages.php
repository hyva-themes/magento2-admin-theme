<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Provider;

use DOMElement;
use DOMText;
use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\ActionableMessageInterface;
use Hyva\AdminShell\Model\Attention\HtmlSanitizer;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ProviderInterface;
use Magento\AdminNotification\Model\ResourceModel\System\Message\Collection\Synchronized;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Notification\MessageList;
use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Magento's system messages (the `MessageList` in di.xml) as Needs attention items.
 *
 * A leading <strong> becomes the title; otherwise the first sentence does. Up to two links (one admin page, one
 * elsewhere) become buttons. A message listed in `replaces` (message class => item id) stays as a fallback and
 * is left out only while that item shows, so admins who can't see the replacement still get Magento's warning.
 * A message that can't be turned into an item is logged and skipped on its own.
 */
class SystemMessages implements ProviderInterface
{
    private const MAX_LABEL_WORDS = 3;

    /**
     * @param array<string, string> $replaces MessageInterface class name => id of the item that covers it.
     */
    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly MessageList $messageList,
        private readonly AuthorizationInterface $authorization,
        private readonly HtmlSanitizer $sanitizer,
        private readonly UrlInterface $urlBuilder,
        private readonly LoggerInterface $logger,
        private readonly array $replaces = []
    ) {
    }

    public function getItems(): array
    {
        if (!$this->authorization->isAllowed('Magento_AdminNotification::show_list')
            || !class_exists(Synchronized::class)
        ) {
            return [];
        }

        $items = [];
        foreach ($this->objects->create(Synchronized::class)->getItems() as $row) {
            $identity = (string) $row->getIdentity();
            try {
                $message = $this->messageList->getMessageByIdentity($identity);
                $item = $this->toItem(
                    $identity,
                    (string) $row->getText(),
                    (int) $row->getSeverity(),
                    $message instanceof ActionableMessageInterface ? $this->actions($message) : null,
                    $message === null ? null : $this->replacementFor($message)
                );
            } catch (\Throwable $exception) {
                $this->logger->warning(
                    sprintf('System message "%s" could not be shown in Needs attention.', $identity),
                    ['exception' => $exception]
                );
                continue;
            }
            if ($item !== null) {
                $items[] = $item;
            }
        }
        return $items;
    }

    /**
     * @param Action[]|null $actions The message's own actions; null turns its links into buttons.
     */
    public function toItem(
        string $identity,
        string $html,
        int $severity,
        ?array $actions = null,
        ?string $supersededBy = null
    ): ?Item {
        $body = $this->sanitizer->parse($html);
        if ($body === null || $this->sanitizer->toText($this->sanitizer->toHtml($body)) === '') {
            return null;
        }
        $severity = min(Item::SEVERITY_NOTICE, max(Item::SEVERITY_CRITICAL, $severity ?: Item::SEVERITY_MAJOR));

        $title = $this->takeHeading($body);
        $actions ??= $this->takeLinks($body);
        $descriptionHtml = $this->sanitizer->toHtml($body);
        $description = $this->sanitizer->toText($descriptionHtml);

        if ($title === '') {
            // Plain prose: the first sentence reads as the title. Markup that is left (lists, code, links) keeps
            // the message whole under a severity title instead, as before.
            if ($this->hasMarkup($descriptionHtml)) {
                $title = match ($severity) {
                    Item::SEVERITY_CRITICAL => (string) __('Critical'),
                    Item::SEVERITY_MAJOR => (string) __('Warning'),
                    default => (string) __('Notice'),
                };
            } elseif (preg_match('/^(.{8,160}?[.!?])\s+(\S.*)$/su', $description, $match)) {
                [, $title, $description] = $match;
                $descriptionHtml = null;
            } else {
                [$title, $description, $descriptionHtml] = [$description, '', null];
            }
        }

        return new Item(
            $this->itemId($identity),
            $title,
            $description,
            $severity,
            $actions,
            descriptionHtml: $descriptionHtml === null || $descriptionHtml === '' ? null : $descriptionHtml,
            supersededBy: $supersededBy
        );
    }

    /**
     * Identities are usually md5 hashes; anything longer or with other characters gets a stable hash instead.
     */
    private function itemId(string $identity): string
    {
        $id = 'system_message.' . $identity;
        return preg_match(Item::ID, $id) ? $id : 'system_message.' . hash('sha256', $identity);
    }

    private function replacementFor(object $message): ?string
    {
        foreach ($this->replaces as $class => $itemId) {
            if ($itemId !== '' && $message instanceof $class) {
                return (string) $itemId;
            }
        }
        return null;
    }

    /**
     * @return Action[]
     */
    private function actions(ActionableMessageInterface $message): array
    {
        $actions = [];
        foreach ($message->getAttentionActions() as $action) {
            if ($action instanceof Action) {
                $actions[] = $action;
            } else {
                $this->logger->warning(sprintf('%s returned an action that is not an Action.', $message::class));
            }
        }
        return $actions;
    }

    private function takeHeading(DOMElement $body): string
    {
        foreach ($body->childNodes as $node) {
            if ($node instanceof DOMText && trim($node->textContent) === '') {
                continue;
            }
            if ($node instanceof DOMElement && in_array($node->tagName, ['strong', 'b'], true)) {
                $title = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
                $body->removeChild($node);
                return $title;
            }
            return '';
        }
        return '';
    }

    /**
     * @return Action[]
     */
    private function takeLinks(DOMElement $body): array
    {
        $internal = null;
        $external = null;
        foreach (iterator_to_array($body->getElementsByTagName('a')) as $anchor) {
            $href = $anchor->getAttribute('href');
            if ($href === '') {
                continue;
            }
            if ($this->isAdminUrl($href)) {
                $internal ??= $anchor;
            } else {
                $external ??= $anchor;
            }
        }

        $actions = [];
        if ($internal !== null) {
            $text = trim(preg_replace('/\s+/u', ' ', $internal->textContent) ?? '', " \t\n.:");
            $actions[] = new Action(
                'open',
                $this->isLabel($text) ? $text : __('Review'),
                new Link(url: $internal->getAttribute('href'), newTab: $internal->getAttribute('target') === '_blank')
            );
        }
        if ($external !== null) {
            $actions[] = new Action(
                'learn_more',
                __('Learn more'),
                new Link(url: $external->getAttribute('href'), newTab: true),
                Action::STYLE_QUIET
            );
        }
        foreach ([$internal, $external] as $anchor) {
            $anchor?->parentNode?->replaceChild($body->ownerDocument->createTextNode($anchor->textContent), $anchor);
        }
        return $actions;
    }

    private function isAdminUrl(string $url): bool
    {
        if (str_starts_with($url, '/')) {
            return true;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Compare hosts only.
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Compare hosts only.
        return $host !== '' && $host === strtolower((string) parse_url($this->urlBuilder->getBaseUrl(), PHP_URL_HOST));
    }

    private function isLabel(string $text): bool
    {
        // Link text that names the destination ("Cache Management") reads well on a button; prose does not.
        return $text !== '' && preg_match('/^\p{Lu}/u', $text) === 1
            && count(preg_split('/\s+/u', $text) ?: []) <= self::MAX_LABEL_WORDS;
    }

    private function hasMarkup(string $html): bool
    {
        return preg_match('/<(?!\/?(?:strong|b|em|i|span)\b)[a-z]/i', $html) === 1;
    }
}
