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
 * The resolved view of a Magento `listing` UI component.
 *
 * Produced by `ComponentResolver::resolveListing()`. Carries config-derived
 * data the listing renderer needs, with fallbacks already applied (primary
 * field), options resolved (column value maps, filter dropdowns), and URLs
 * routed (toolbar buttons, mass actions). The underlying instantiated
 * component remains attached for callers that need to walk it directly
 * (e.g. for the data provider).
 *
 * Request-aware concerns — placeholder substitution in `request_params`,
 * applying those params to the request before calling the data provider —
 * stay in `ListGrid` because they depend on the live HTTP request. The
 * resolver is request-agnostic.
 *
 * @phpstan-type ColumnEntry array{label: string, display?: string, value_map?: array<string, string>, sortable?: bool, bodyTmpl?: string, isHtmlFormatted?: bool}
 * @phpstan-type FilterEntry array{key: string, label: string, type: string, options?: list<array{value: string, label: string}>}
 * @phpstan-type ToolbarButton array{name: string, label: string, url: string, class: string, sort_order: int}
 * @phpstan-type MassAction array{type: string, label: string, url: string, confirm?: array}
 */
final class ResolvedListing
{
    /**
     * @param array<string, ColumnEntry> $columns
     * @param list<FilterEntry>          $filters
     * @param list<ToolbarButton>        $toolbarButtons
     * @param list<MassAction>           $massActions
     */
    public function __construct(
        public readonly string $namespace,
        public readonly string $primaryField,
        public readonly UiComponentInterface $component,
        public readonly array $columns,
        public readonly array $filters,
        public readonly array $toolbarButtons,
        public readonly array $massActions
    ) {
    }
}
