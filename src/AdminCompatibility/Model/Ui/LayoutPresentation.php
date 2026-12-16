<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Ui;

use Magento\Backend\Block\Admin\Formkey;
use Magento\Framework\View\Element\Text;
use SimpleXMLElement;

class LayoutPresentation
{
    public const HEAD_DIRECTIVES = ['css', 'title', 'meta', 'link', 'attribute', 'remove'];
    public const HEADER_LEFT = 'header.inner.left';
    public const HEADER_HANDLE = 'hyva_admin_form_header_left';
    public const PLAIN_FORM = 'hyva_admin_form_without_wysiwyg';

    public function __construct(
        private readonly array $formBlocks = [],
        private readonly array $formsWithoutWysiwyg = [],
        private readonly array $replacedGridBlocks = []
    ) {
    }

    /**
     * A grid page block that the listing's native layout handle removes and replaces with its own control.
     *
     * Declared by block name with the original class and template, so a changed block keeps the original page.
     */
    public function isReplacedGridBlock(SimpleXMLElement $block): bool
    {
        $declared = $this->replacedGridBlocks[(string) $block['name']] ?? null;
        return is_array($declared) && $block->getName() === 'block'
            && (string) $block['class'] === ($declared['class'] ?? null)
            && (string) $block['template'] === ($declared['template'] ?? null);
    }

    public function supportsFormWithoutWysiwyg(string $component): bool
    {
        return !empty($this->formsWithoutWysiwyg[$component]);
    }

    public function supportsFormBlock(string $parent, SimpleXMLElement $block): bool
    {
        $class = (string) $block['class'];
        return $class !== '' && $block->getName() === 'block' && $block->count() === 0
            && in_array((string) $block['template'], $this->formBlocks[$parent][$class] ?? [], true)
            && !array_diff(array_keys(iterator_to_array($block->attributes())), [
                'name', 'class', 'template', 'as', 'before', 'after', 'ifconfig', 'aclResource',
            ]);
    }

    public function plainFormHeadAsset(SimpleXMLElement $asset): bool
    {
        $src = (string) $asset['src'];
        if ($src === 'Magento_Backend::js/bootstrap/editor.js' || $src === 'prototype/windows/themes/default.css') {
            return $asset->getName() === ($src === 'Magento_Backend::js/bootstrap/editor.js' ? 'link' : 'css')
                && count($asset->attributes()) === 1 && !$asset->count();
        }
        return $asset->getName() !== 'link'
            || preg_match('/\.(?:css|ico|png|svg|woff2?)(?:[?#]|$)/i', $src ?: (string) $asset['href'])
            || in_array((string) $asset['rel'], ['canonical', 'preconnect', 'dns-prefetch'], true);
    }

    public function isStandardEditorRegion(SimpleXMLElement $node): bool
    {
        $name = (string) $node['name'];
        if ($node->getName() === 'block' && $name === 'head.additional') {
            return (string) $node['class'] === \Magento\Framework\View\Element\Template::class
                && (string) $node['as'] === $name && (string) $node['template'] === 'Magento_PageBuilder::html/container.phtml'
                && count($node->attributes()) === 4 && $node->count() === 1
                && $this->matchesEditorBlock(
                    $node->children()[0],
                    'pagebuilder.babel.polyfill',
                    \Magento\PageBuilder\Block\Adminhtml\Html\Head\BabelPolyfill::class,
                    'html/head/babel_polyfill.phtml',
                    true
                );
        }
        if ($node->getName() !== 'referenceContainer' || count($node->attributes()) !== 1 || !$node->count()
            || !in_array($name, ['before.body.end', 'after.body.start'], true)
        ) {
            return false;
        }
        foreach ($node->children() as $child) {
            if ($name === 'before.body.end') {
                if ($child->getName() !== 'uiComponent' || count($child->attributes()) !== 1 || $child->count()
                    || !in_array((string) $child['name'], ['pagebuilder_modal_form', 'pagebuilder_stage_template'], true)
                ) {
                    return false;
                }
            } elseif (!$this->matchesEditorBlock($child, 'google.maps.api', \Magento\PageBuilder\Block\GoogleMapsApi::class, 'googlemaps.phtml')
                && !$this->matchesEditorBlock($child, 'wysiwyg.setup', \Magento\PageBuilder\Block\WysiwygSetup::class, 'wysiwyg_setup.phtml')
            ) {
                return false;
            }
        }
        return true;
    }

    private function matchesEditorBlock(SimpleXMLElement $block, string $name, string $class, string $template, bool $alias = false): bool
    {
        return $block->getName() === 'block' && !$block->count() && count($block->attributes()) === ($alias ? 4 : 3)
            && (string) $block['name'] === $name && (string) $block['class'] === $class
            && (!$alias || (string) $block['as'] === $name) && (string) $block['template'] === 'Magento_PageBuilder::' . $template;
    }

    public function isPlainTextBlock(SimpleXMLElement $block): bool
    {
        $argument = $block->arguments->argument ?? null;
        return (string) $block['class'] === Text::class && !isset($block['template'])
            && $block->children()->count() === 1 && $block->arguments->children()->count() === 1 && $argument !== null
            && (string) $argument['name'] === 'text' && $argument->children()->count() === 0
            && (string) $argument->attributes('http://www.w3.org/2001/XMLSchema-instance')['type'] === 'string'
            && count($argument->attributes()) === 1 && !str_contains((string) $argument, '<');
    }

    public function isPageTitle(SimpleXMLElement $node): bool
    {
        return $node->getName() === 'referenceContainer' && (string) $node['name'] === 'main.top'
            && count($node->attributes()) === 1 && $node->count() === 1 && isset($node->block)
            && (string) $node->block['name'] === 'page.title' && !$node->block->children()->count()
            && !array_diff(array_keys(iterator_to_array($node->block->attributes())), [
                'name', 'class', 'template', 'as', 'before', 'after',
            ]);
    }

    public function isSharedElement(SimpleXMLElement $node): bool
    {
        $tag = $node->getName();
        $name = (string) $node['name'];
        if ($tag === 'referenceBlock' && count($node->attributes()) === 1 && in_array($name, ['menu', 'page.title'], true)) {
            $method = $name === 'menu' ? 'setActive' : 'setTitleClass';
            return $node->count() === 1 && isset($node->action) && (string) $node->action['method'] === $method
                && $node->action->count() === 1 && isset($node->action->argument);
        }
        if ($tag === 'block' && $name === 'formkey' && $node->count() === 0) {
            return (string) $node['class'] === Formkey::class
                && (string) $node['template'] === 'Magento_Backend::admin/formkey.phtml';
        }
        return in_array($tag, ['referenceBlock', 'referenceContainer'], true)
            && ($name === 'hyva.admin.grid' || str_starts_with($name, 'hyva.admin.grid.'))
            && !isset($node['remove']) && !isset($node['display']);
    }
}
