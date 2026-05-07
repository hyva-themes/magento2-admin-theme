<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Component;

use Magento\Framework\View\Element\UiComponentInterface;

/**
 * The resolved view of a Magento `form` UI component.
 *
 * Produced by `ComponentResolver::resolveForm()`. Carries config-derived data
 * a form renderer needs, with fallbacks already applied (primary field) and
 * the underlying instantiated component still attached for callers that need
 * to walk it directly (e.g. for the data provider).
 *
 * Carries identity, primary field, layout flags, htmlContent stubs, the
 * structural fieldset tree (with raw provider tokens — `FormRenderer` runs
 * a substitution pass against form data), the fully-assembled section list
 * (fieldsets + htmlContent stubs walked in declared XML order with the
 * "sortOrder primary, declared position tie-break" rule applied), the
 * tab-eligible subset of those sections, the form-toolbar buttons (with
 * plain URLs — `FormRenderer` applies the request-aware `back=<route>`
 * substitution), and the component itself.
 *
 * @phpstan-type HtmlContentStub array{type: string, name: string, label: string, sortOrder: int, visible: bool, has_fields: bool, listings: list<array{namespace: string, url: string}>, block_class: string}
 * @phpstan-type Fieldset array{name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, has_fields: bool, has_primitives: bool, listings: list<array{namespace: string, url: string}>, fields: list<array<string, mixed>>, children: list<array<string, mixed>>}
 * @phpstan-type Section array<string, mixed>
 * @phpstan-type Tab array{id: string, name: string, label: string, type: string, section: array<string, mixed>}
 * @phpstan-type ToolbarButton array{name: string, label: string, class: string, sort_order: int, url: string, on_click: string, options: list<array<string, mixed>>, data_attribute: array<string, mixed>}
 */
class ResolvedForm
{
    /**
     * @param list<HtmlContentStub> $htmlContentStubs
     * @param list<Fieldset>        $fieldsets
     * @param list<Section>         $allSections
     * @param list<Tab>             $tabs
     * @param list<ToolbarButton>   $toolbarButtons
     */
    public function __construct(
        public readonly string $namespace,
        public readonly string $primaryField,
        public readonly UiComponentInterface $component,
        public readonly array $htmlContentStubs,
        public readonly bool $isTabsLayout,
        public readonly string $componentLabel,
        public readonly array $fieldsets = [],
        public readonly array $allSections = [],
        public readonly array $tabs = [],
        public readonly array $toolbarButtons = []
    ) {
    }
}
