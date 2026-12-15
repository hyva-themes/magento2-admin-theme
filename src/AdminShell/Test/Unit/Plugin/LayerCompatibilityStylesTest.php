<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Plugin;

use Hyva\AdminShell\Plugin\LayerCompatibilityStyles;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Config\Renderer;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LayerCompatibilityStylesTest extends TestCase
{
    private const STATIC = 'https://example.test/static/version1/adminhtml/Magento/backend/en_US/';
    private const ORDER = '@layer properties, theme, base, magento-legacy, components, utilities, magento-runtime;';

    public static function layeredLinks(): array
    {
        $url = self::STATIC . 'Hyva_Admin/css/styles.css';
        return [
            // Magento's renderer: rel and type first, then the layout node's attributes, media="all" only without any.
            'default media' => [
                '<link rel="stylesheet" type="text/css" media="all" href="' . $url . '" />',
                '@import url("' . $url . '") layer(magento-legacy) all;',
            ],
            'upstream grid 2.x css node with defer' => [
                '<link rel="stylesheet" type="text/css" defer="defer" href="' . $url . '" />',
                '@import url("' . $url . '") layer(magento-legacy);',
            ],
            'async and media' => [
                '<link rel="stylesheet" type="text/css" async="async" media="print" href="' . $url . '" />',
                '@import url("' . $url . '") layer(magento-legacy) print;',
            ],
        ];
    }

    #[DataProvider('layeredLinks')]
    public function testImportsStylesheetLinksIntoTheLegacyLayer(string $link, string $import): void
    {
        $renderer = $this->createStub(Renderer::class);
        $html = $this->plugin('ha-compatibility-shell')->afterRenderAssets($renderer, $link . "\n");

        self::assertSame('<style data-hyva-admin-legacy-styles>' . self::ORDER . "\n" . $import . "</style>\n", $html);
    }

    public static function keptLinks(): array
    {
        $href = 'href="' . self::STATIC . 'css/styles.css"';
        return [
            'integrity' => ['<link rel="stylesheet" integrity="sha384-x" ' . $href . ' />'],
            'crossorigin' => ['<link rel="stylesheet" crossorigin="anonymous" ' . $href . ' />'],
            'id' => ['<link rel="stylesheet" id="theme" ' . $href . ' />'],
            'title' => ['<link rel="stylesheet" title="Alternative" ' . $href . ' />'],
            'disabled' => ['<link rel="stylesheet" disabled="disabled" defer="defer" ' . $href . ' />'],
            'bare attribute' => ['<link rel="stylesheet" defer ' . $href . ' />'],
            'not a stylesheet' => ['<link rel="preload" defer="defer" ' . $href . ' />'],
            'another host' => ['<link rel="stylesheet" defer="defer" href="https://cdn.example.test/a.css" />'],
        ];
    }

    #[DataProvider('keptLinks')]
    public function testKeepsLinksItCannotImportExactly(string $link): void
    {
        $html = $this->plugin('ha-compatibility-shell')->afterRenderAssets($this->createStub(Renderer::class), $link);

        self::assertSame('<style data-hyva-admin-legacy-styles>' . self::ORDER . '</style>' . $link, $html);
    }

    public function testLeavesPagesWithoutTheCompatibilityShellAlone(): void
    {
        $link = '<link rel="stylesheet" type="text/css" defer="defer" href="' . self::STATIC . 'a.css" />';

        $renderer = $this->createStub(Renderer::class);
        self::assertSame($link, $this->plugin('ha-shell')->afterRenderAssets($renderer, $link));
    }

    private function plugin(string $bodyClass): LayerCompatibilityStyles
    {
        $config = $this->createStub(Config::class);
        $config->method('getElementAttribute')->willReturn($bodyClass);
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn('https://example.test/static/version1/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $secureHtml = $this->createStub(SecureHtmlRenderer::class);
        $secureHtml->method('renderTag')->willReturnCallback(
            fn (string $tag, array $attributes, string $content): string => '<' . $tag
                . implode('', array_map(fn (string $name): string => ' ' . $name, array_keys($attributes)))
                . '>' . $content . '</' . $tag . '>'
        );

        return new LayerCompatibilityStyles($config, $stores, $secureHtml);
    }
}
