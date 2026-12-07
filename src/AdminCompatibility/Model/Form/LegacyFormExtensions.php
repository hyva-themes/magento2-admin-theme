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
     */
    public function __construct(
        private readonly array $elements = [],
        private readonly array $ignoredBlocks = [],
        private readonly array $useOriginal = [],
        private readonly array $pages = [],
        private readonly array $classes = []
    ) {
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
