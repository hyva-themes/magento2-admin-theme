<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * The declarations a compatibility module makes in etc/adminhtml/di.xml for discovered legacy PHP forms
 * (a Magento\Backend\Block\Widget\Form\Container with Widget\Form blocks, optionally inside Widget\Tabs).
 */
class LegacyFormExtensions
{
    /**
     * @param array<string, array|LegacyElementAdapterInterface> $elements keyed by element class or renderer class:
     *        ['as' => '<stock type>'] reads a custom element class as that stock type (text, textarea, select,
     *        multiselect, hidden, checkbox, checkboxes, radios, date, label, note, password), ['as' => 'default'] says
     *        a custom renderer outputs the element's own control like Magento's field renderer, ['ignore' => true]
     *        drops a display-only element that has no input name, or an adapter object translates it
     * @param array<string, bool> $ignoredBlocks block classes that only display information (a notice, a help
     *        panel) and may sit in the form area without being translated
     * @param array<string, bool> $useOriginal full action names ("adminhtml_vendor_item_edit") or container classes
     *        that must keep the original Magento page
     * @param array<string, array{content: string, left?: string}> $pages full action names whose controller adds the
     *        container (and tabs) itself after loading the layout (`_addContent()`, `_addLeft()`), with those classes
     * @param array<string, bool> $classes CSS classes on elements that Magento's form validation does not read, for
     *        a class named like a validation rule (validate-*, required-*) that is only a style hook
     * @param array<string, array|LegacyCompanionInterface> $companions blocks the page layout adds beside the form,
     *        keyed by block class: ['ignore' => true] for a block whose output the native form makes unnecessary, or
     *        an adapter that carries its behaviour into the native form
     * @param array<string, array<string, array|LegacyCompanionInterface>> $pageCompanions the same, for one page only:
     *        keyed by full action name, then by block name in the layout
     * @param array<string, bool> $scripts container classes whose form scripts only do what the native form does
     *        itself (checked by reading the script)
     * @param array<string, LegacyTabAdapterInterface> $tabs tab blocks that are not form blocks, keyed by class, with
     *        the adapter that reads them
     * @param array<string, bool> $renderers rendering methods of form blocks ("Class::method", the class that declares
     *        it) that only add a script the native form does without
     */
    public function __construct(
        private readonly array $elements = [],
        private readonly array $ignoredBlocks = [],
        private readonly array $useOriginal = [],
        private readonly array $pages = [],
        private readonly array $classes = [],
        private readonly array $companions = [],
        private readonly array $pageCompanions = [],
        private readonly array $scripts = [],
        private readonly array $tabs = [],
        private readonly array $renderers = []
    ) {
    }

    /**
     * The declaration for a block beside the form: by page and block name first, then by class.
     */
    public function companion(string $action, string $name, string $class): array|LegacyCompanionInterface|null
    {
        $declaration = $this->pageCompanions[$action][$name] ?? $this->companions[$class] ?? null;
        return $declaration instanceof LegacyCompanionInterface || (is_array($declaration) && !empty($declaration['ignore']))
            ? $declaration : null;
    }

    public function allowsScripts(string $containerClass): bool
    {
        return !empty($this->scripts[$containerClass]);
    }

    public function allowsRendering(string $class, string $method): bool
    {
        return !empty($this->renderers[$class . '::' . $method]);
    }

    public function tab(string $class): ?LegacyTabAdapterInterface
    {
        $adapter = $this->tabs[$class] ?? null;
        return $adapter instanceof LegacyTabAdapterInterface ? $adapter : null;
    }

    public function element(string ...$classes): array|LegacyElementAdapterInterface|null
    {
        foreach ($classes as $class) {
            $declaration = $this->elements[$class] ?? null;
            if ($declaration instanceof LegacyElementAdapterInterface || is_array($declaration)) {
                return $declaration;
            }
        }
        return null;
    }

    public function ignoresBlock(string $class): bool
    {
        return !empty($this->ignoredBlocks[$class]);
    }

    public function usesOriginal(string ...$keys): bool
    {
        foreach ($keys as $key) {
            if ($key !== '' && !empty($this->useOriginal[$key])) {
                return true;
            }
        }
        return false;
    }

    /** @return array{content: string, left: ?string}|null */
    public function page(string $action): ?array
    {
        $page = $this->pages[$action] ?? null;
        $content = is_array($page) ? $page['content'] ?? null : null;
        $left = is_array($page) ? $page['left'] ?? null : null;
        return is_string($content) && $content !== '' && ($left === null || (is_string($left) && $left !== ''))
            ? ['content' => $content, 'left' => $left] : null;
    }

    public function isStyleClass(string $class): bool
    {
        return !empty($this->classes[$class]);
    }
}
