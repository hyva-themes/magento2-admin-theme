<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Plugin;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Config\Renderer;
use Magento\Store\Model\StoreManagerInterface;

class LayerCompatibilityStyles
{
    /** magento-runtime: style elements the page's scripts add (js/legacy-styles.js), above Hyvä's layers. */
    private const LAYERS = '@layer properties, theme, base, magento-legacy, components, utilities, magento-runtime;';
    /** Script attributes a `<css>` layout node may carry (Hyvä Admin grid 2.x sets defer); a link ignores them. */
    private const INERT_ATTRIBUTES = ['defer', 'async'];
    private const LINK = '~<!--.*?-->|<link((?:\s+[a-z][\w:-]*="[^"]*")+)\s*/?>~is';

    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $stores,
        private readonly SecureHtmlRenderer $secureHtml
    ) {
    }

    public function afterRenderAssets(Renderer $subject, string $html): string
    {
        $classes = (string) $this->config->getElementAttribute(Config::ELEMENT_TYPE_BODY, 'class');
        if (!preg_match('/(?:^|\s)ha-compatibility-shell(?:\s|$)/', $classes)) {
            return $html;
        }

        $staticBase = rtrim($this->stores->getStore()->getBaseUrl(UrlInterface::URL_TYPE_STATIC), '/') . '/';
        $imports = [self::LAYERS];
        $remaining = preg_replace_callback(self::LINK, function (array $tag) use ($staticBase, &$imports): string {
            $import = isset($tag[1]) ? $this->toImport($tag[1], $staticBase) : null;
            if ($import === null) {
                return $tag[0];
            }
            $imports[] = $import;
            return '';
        }, $html);

        return $remaining === null ? $html : $this->secureHtml->renderTag(
            'style',
            ['data-hyva-admin-legacy-styles' => ''],
            implode("\n", $imports),
            false
        ) . $remaining;
    }

    private function toImport(string $attributes, string $staticBase): ?string
    {
        preg_match_all('/\s+([a-z][\w:-]*)="([^"]*)"/i', $attributes, $matches, PREG_SET_ORDER);
        $link = [];
        foreach ($matches as [, $name, $value]) {
            $name = strtolower($name);
            if (in_array($name, self::INERT_ATTRIBUTES, true)) {
                continue;
            }
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the rendered link attribute once before parsing its URL.
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!in_array($name, ['rel', 'href', 'type', 'media'], true)
                || (isset($link[$name]) && $link[$name] !== $value)
            ) {
                return null;
            }
            $link[$name] = $value;
        }
        $url = $link['href'] ?? '';
        $media = trim($link['media'] ?? '');
        if (($link['rel'] ?? '') !== 'stylesheet' || ($link['type'] ?? 'text/css') !== 'text/css'
            || !str_starts_with($url, $staticBase) || !preg_match('~\Ahttps?://~i', $url)
            || preg_match('~[\x00-\x20\x7f"<>\\\\]~', $url)
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Inspect the encoded stylesheet path separately from its query and fragment.
            || !str_ends_with((string) parse_url($url, PHP_URL_PATH), '.css')
            || !preg_match('~\A[\w (),.:%/-]*\z~', $media)
        ) {
            return null;
        }

        return '@import url("' . $url . '") layer(magento-legacy)' . ($media === '' ? '' : ' ' . $media) . ';';
    }
}
