<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\ReleaseNotification\Controller\Adminhtml\Notification\MarkUserNotified;
use Magento\ReleaseNotification\Model\ResourceModel\Viewer\Logger;
use Magento\ReleaseNotification\Ui\DataProvider\NotificationDataProvider;
use Magento\Ui\Component\Form;

class DashboardReleaseNotice
{
    public const COMPONENT = 'release_notification';
    private const ROUTE = 'releaseNotification/notification/markUserNotified';
    private const MODAL = 'notification_modal_';
    private const TAGS = ['p', 'br', 'div', 'h3', 'ul', 'ol', 'li', 'span', 'a', 'strong', 'b', 'em', 'i'];

    public function __construct(
        private readonly Session $session,
        private readonly CacheInterface $cache,
        private readonly ResourceConnection $resource,
        private readonly ProductMetadataInterface $product,
        private readonly AuthorizationInterface $authorization,
        private readonly UiComponentFactory $components,
        private readonly UrlInterface $urls
    ) {
    }

    public function prepare(): ?array
    {
        $userId = (int) $this->session->getUser()?->getId();
        $key = 'release-notification-popup-' . $userId;
        if (!$userId || $this->cache->load($key) !== false) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $lastSeen = $connection->fetchOne($connection->select()
            ->from($this->resource->getTableName(Logger::LOG_TABLE_NAME), 'last_view_version')
            ->where('viewer_id = ?', $userId));
        if ($lastSeen && version_compare($lastSeen, $this->product->getVersion(), '>=')) {
            return [];
        }

        $form = $this->components->create(self::COMPONENT);
        $provider = $form->getContext()->getDataProvider();
        $children = $form->getChildComponents();
        if (!$form instanceof Form || !$provider instanceof NotificationDataProvider
            || array_keys($children) !== [self::COMPONENT . '_data_source',
                self::MODAL . '1', self::MODAL . '2', self::MODAL . '3', self::MODAL . '4']
        ) {
            return null;
        }
        if (($children[self::MODAL . '1']->getData('config')['options']['autoOpen'] ?? null) === false) {
            return ['key' => $key, 'pages' => []];
        }
        $url = $provider->getConfigData()['data']['logAction'] ?? null;
        if ($url !== $this->urls->getUrl(self::ROUTE) || !$this->authorization->isAllowed(MarkUserNotified::ADMIN_RESOURCE)) {
            return null;
        }
        $pages = [];
        $done = '';
        for ($index = 1; $index <= 4; $index++) {
            $modal = $children[self::MODAL . $index];
            $config = $modal->getData('config');
            $options = $config['options'] ?? [];
            $fieldset = $modal->getChildComponents();
            $parts = ($fieldset['notification_fieldset'] ?? null)?->getChildComponents() ?? [];
            $text = ($parts['notification_text'] ?? null)?->getData('config') ?? [];
            $buttons = ($parts['notification_buttons'] ?? null)?->getChildComponents() ?? [];
            if (($config['component'] ?? '') !== 'Magento_ReleaseNotification/js/modal/component'
                || ($config['onCancel'] ?? '') !== 'actionCancel' || ($config['isTemplate'] ?? null) !== false
                || ($options['type'] ?? '') !== 'popup' || ($options['autoOpen'] ?? null) !== ($index === 1)
                || array_keys($fieldset) !== ['notification_fieldset']
                || array_keys($parts) !== ['notification_text', 'notification_buttons']
                || ($text['template'] ?? '') !== 'ui/form/components/complex'
                || !is_string($text['text'] ?? null) || !is_string($options['title'] ?? null)
            ) {
                return null;
            }
            $title = $this->document($options['title']);
            $body = $this->document($text['text']);
            $back = $index === 1 ? '' : $this->step($buttons['notification_button_back'] ?? null, $index, $index - 1);
            $next = empty($options['buttons']) ? $this->step($buttons['notification_button_next'] ?? null, $index, $index + 1) : '';
            if (!$title || !$body || $back === null || $next === null) {
                return null;
            }
            $heading = $title->textContent;
            $image = $this->image($title->firstElementChild, 'release-notification-title-with-image');
            $pages[] = ['title' => $heading, 'image' => $image, 'body' => $this->body($body), 'back' => $back, 'next' => $next];
            if (!empty($options['buttons'])) {
                $button = $options['buttons'][0] ?? [];
                $action = $button['actions'][0] ?? [];
                if (count($options['buttons']) !== 1 || count($button['actions'] ?? []) !== 1
                    || ($action['targetName'] ?? '') !== '${ $.name }' || ($action['actionName'] ?? '') !== 'closeReleaseNotes'
                    || !is_string($button['text'] ?? null)
                ) {
                    return null;
                }
                $done = $button['text'];
                break;
            }
        }

        return $done === '' ? null : compact('key', 'pages', 'url', 'done');
    }

    public function consume(array $notice): void
    {
        $this->cache->save(false, $notice['key']);
    }

    private function step(mixed $button, int $current, int $target): ?string
    {
        $config = $button?->getData('config') ?? [];
        $actions = $config['actions'] ?? [];
        if (($config['component'] ?? '') !== 'Magento_Ui/js/form/components/button'
            || array_column($actions, 'actionName') !== ['closeModal', 'openModal']
            || array_column($actions, 'targetName') !== array_map(
                static fn (int $page): string => 'ns = ${ $.ns }, index = ' . self::MODAL . $page,
                [$current, $target]
            )
            || !is_string($config['title'] ?? null)
        ) {
            return null;
        }
        return $config['title'];
    }

    private function document(string $html): ?DOMElement
    {
        $dom = new DOMDocument();
        if (!$dom->loadHTML(
            '<meta charset="UTF-8"><body>' . $html . '</body>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        )) {
            return null;
        }
        return $dom->getElementsByTagName('body')->item(0);
    }

    private function body(DOMElement $body): string
    {
        $document = $body->ownerDocument;
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('.//comment() | .//processing-instruction()', $body) as $node) {
            $node->parentNode?->removeChild($node);
        }
        foreach ($xpath->query('.//*', $body) as $node) {
            if (!in_array($node->tagName, self::TAGS, true)) {
                $node->parentNode?->removeChild($node);
                continue;
            }
            $href = $node->tagName === 'a' ? $this->link($node->getAttribute('href')) : '';
            $image = $this->image($node, 'highlight-item');
            while ($node->hasAttributes()) {
                $node->removeAttributeNode($node->attributes->item(0));
            }
            if ($href !== '') {
                $node->setAttribute('href', $href);
                $node->setAttribute('target', '_blank');
                $node->setAttribute('rel', 'noopener noreferrer');
            }
            if ($image !== '') {
                $figure = $document->createElement('img');
                $figure->setAttribute('src', $image);
                $figure->setAttribute('alt', '');
                $figure->setAttribute('loading', 'lazy');
                $figure->setAttribute('class', 'max-h-56 rounded-control object-contain');
                $node->insertBefore($figure, $node->firstChild);
            }
        }

        $html = '';
        foreach ($body->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }
        return $html;
    }

    private function image(?DOMElement $node, string $class): string
    {
        if ($node?->tagName !== 'div' || $node->getAttribute('class') !== $class
            || !preg_match('/\Abackground-image: url\("([^"]+)"\)\z/', $node->getAttribute('style'), $match)
        ) {
            return '';
        }
        return $this->link($match[1]);
    }

    private function link(string $url): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Inspect the full authority before accepting an external link.
        $parts = parse_url($url);
        return $parts && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && !str_contains($url, '\\') && !preg_match('/[\x00-\x20\x7f]/', $url) ? $url : '';
    }
}
