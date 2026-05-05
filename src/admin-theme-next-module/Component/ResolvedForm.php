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
 * a substitution pass against form data), and the component itself.
 * Subsequent iterations will promote tabs/allSections and form-level
 * buttons so `FormRenderer` collapses to a thin block adapter.
 *
 * @phpstan-type HtmlContentStub array{type: string, name: string, label: string, sortOrder: int, visible: bool, has_fields: bool, listings: list<array{namespace: string, url: string}>, block_class: string}
 * @phpstan-type Fieldset array{name: string, label: string, sortOrder: int, collapsible: bool, opened: bool, visible: bool, has_fields: bool, has_primitives: bool, listings: list<array{namespace: string, url: string}>, fields: list<array<string, mixed>>, children: list<array<string, mixed>>}
 */
final class ResolvedForm
{
    /**
     * @param list<HtmlContentStub> $htmlContentStubs
     * @param list<Fieldset>        $fieldsets
     */
    public function __construct(
        public readonly string $namespace,
        public readonly string $primaryField,
        public readonly UiComponentInterface $component,
        public readonly array $htmlContentStubs,
        public readonly bool $isTabsLayout,
        public readonly string $componentLabel,
        public readonly array $fieldsets = []
    ) {
    }
}
