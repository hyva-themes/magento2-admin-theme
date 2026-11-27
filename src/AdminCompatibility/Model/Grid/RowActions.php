<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;

class RowActions
{
    private const ACTION_KEYS = [
        'href' => true, 'label' => true, 'ariaLabel' => true, 'hidden' => true,
        'target' => true, 'post' => true, 'confirm' => true, 'data' => true,
    ];

    public function __construct(
        protected readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization,
        private readonly array $postResources = [],
        private readonly array $linkResources = [],
        private readonly array $postFields = [],
        private readonly array $confirmedLinkResources = []
    ) {
    }

    public function prepare(array $columns, array $rows): ?array
    {
        return $this->prepareActions($columns, $rows, null);
    }

    public function prepareDiscovered(array $columns, array $rows, PreparedAdminAction $discovered): ?array
    {
        return $this->prepareActions($columns, $rows, $discovered);
    }

    private function prepareActions(array $columns, array $rows, ?PreparedAdminAction $discovered): ?array
    {
        $hasPostActions = false;
        $hasConfirmedLinks = false;
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $base = parse_url($this->url->getBaseUrl());
        foreach ($columns as $name => $column) {
            if ($column['cell'] !== 'actions') {
                continue;
            }
            foreach ($rows as &$row) {
                $actions = $row[$name] ?? [];
                if (!is_array($actions)) {
                    return null;
                }
                foreach ($actions as $key => $action) {
                    if (!is_array($action)) {
                        return null;
                    }
                    if (!empty($action['hidden'])) {
                        unset($actions[$key]);
                        continue;
                    }
                    $href = $action['href'] ?? null;
                    if (!is_string($href) || !($url = $this->parseUrl($href))
                        || array_diff_key($action, self::ACTION_KEYS)
                        || !in_array($action['target'] ?? '_self', ['_self', '_blank'], true)
                        || !$this->isLabel($action['label'] ?? '')
                        || !$this->isLabel($action['ariaLabel'] ?? '')
                    ) {
                        return null;
                    }
                    $route = $base ? $this->backendRoute($url, $base) : '';
                    $resource = $this->linkResources[$route] ?? $discovered?->getResource($href, 'GET');
                    $post = !empty($action['post']);
                    $confirm = ($action['confirm'] ?? null) ?: null;
                    if ($post) {
                        $resource = $this->postResources[$route] ?? $discovered?->getResource($href, 'POST');
                        if ($action['post'] !== true || !$this->validPostData($route, $action['data'] ?? [])) {
                            return null;
                        }
                    } else {
                        if (array_key_exists('data', $action)) {
                            return null;
                        }
                        if ($confirm !== null) {
                            $resource = $this->confirmedLinkResources[$route] ?? $discovered?->getResource($href, 'GET');
                        }
                    }
                    if (($post || $confirm !== null) && (!$resource || isset($action['target'])
                        || isset($url['fragment']) || preg_match('~(?:^|/)\.{1,2}(?:/|$)|%~', $url['path'])
                        || !is_array($confirm) || !$this->isLabel($confirm['title'] ?? null)
                        || !$this->isLabel($confirm['message'] ?? null)
                        || array_diff_key($confirm, ['title' => true, 'message' => true])
                    )) {
                        return null;
                    }
                    if ($resource && !$this->authorization->isAllowed($resource)) {
                        unset($actions[$key]);
                    } elseif ($post) {
                        $hasPostActions = true;
                    } elseif ($confirm !== null) {
                        $hasConfirmedLinks = true;
                    }
                }
                $row[$name] = $actions;
            }
            unset($row);
        }

        return ['items' => $rows, 'hasPostActions' => $hasPostActions, 'hasConfirmedLinks' => $hasConfirmedLinks];
    }

    private function validPostData(string $route, mixed $data): bool
    {
        if (!is_array($data)) {
            return false;
        }
        $fields = $this->postFields[$route] ?? [];
        if (array_diff($fields, array_keys($data)) || array_diff(array_keys($data), $fields)) {
            return false;
        }
        foreach ($data as $name => $value) {
            if ($name === 'form_key' || !preg_match('/\A[a-zA-Z_]\w*\z/', (string) $name) || !is_string($value)) {
                return false;
            }
        }

        return true;
    }

    private function parseUrl(string $href): ?array
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $href)) {
            return null;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $url = parse_url($href);
        if (!$url || isset($url['user']) || isset($url['pass'])
            || (!isset($url['host']) && (!str_starts_with($href, '/') || str_starts_with($href, '//')))
            || (isset($url['host']) && !in_array($url['scheme'] ?? '', ['http', 'https'], true))
        ) {
            return null;
        }

        return $url;
    }

    private function backendRoute(array $url, array $base): string
    {
        if (isset($url['host']) && $this->origin($url) !== $this->origin($base)) {
            return '';
        }
        $prefix = rtrim($base['path'] ?? '', '/') . '/' . $this->url->getAreaFrontName() . '/';
        $path = $url['path'] ?? '';
        if (!str_starts_with($path, $prefix)) {
            return '';
        }

        return implode('/', array_slice(explode('/', substr($path, strlen($prefix))), 0, 3));
    }

    private function origin(array $url): array
    {
        $scheme = $url['scheme'] ?? '';
        return [$scheme, strtolower($url['host'] ?? ''), $url['port'] ?? ($scheme === 'https' ? 443 : 80)];
    }

    private function isLabel(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
