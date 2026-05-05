# Hyvä Admin Theme Next Documentation

This directory contains project-local documentation for Hyvä Admin Theme Next — a Tailwind CSS v4 and Alpine.js replacement for the Magento 2 admin UI. The pages below are organised by topic, but most readers benefit from following one of the recommended reading paths in this index rather than picking pages at random.

## Recommended reading paths

The right starting point depends on what you are trying to do. The three paths below cover the most common intents.

### Path 1: Understand what Hyvä Admin Theme Next is

For merchants, project managers, and anyone evaluating the theme for a Magento installation.

1. **[Overview](overview.md)** — What Hyvä Admin Theme Next is, what it replaces, and the core goal: combine a better admin UI, faster performance, backward compatibility, and easier customisation in one theme.
2. **[Legacy admin compatibility](legacy-compatibility.md)** — How Hyvä coexists with unmigrated admin pages through route-level fallback.

After these two pages you will know whether Hyvä Admin Theme Next is a fit, what it covers today, and what still needs to route through the legacy theme.

### Path 2: Add or customise an admin form in a module

For extension developers shipping a Magento module with an admin form.

1. **[Overview](overview.md)** — Skim for context.
2. **[Adding and customising admin forms](forms.md)** — Auto-discovery of `*_form` UI components, the `<referenceBlock>` override pattern, the full FormRenderer argument reference, and tab override wiring.
3. **[Rendering admin grids](grids.md)** — If your module also ships a listing UI component.
4. **[Troubleshooting](troubleshooting.md)** — Reference when something does not render as expected.

Most extension authors need nothing beyond the forms page. Auto-discovery handles the majority of admin forms with no theme-level wiring required.

### Path 3: Contribute to or customise the theme itself

For theme contributors, Hyvä maintainers, and teams building site-specific theme layers on top of Hyvä Admin Theme Next.

1. **[Overview](overview.md)** — Baseline context.
2. **[Architecture](architecture.md)** — Two-theme inheritance chain, `Hyva_AdminThemeNext` PHP module, layout observers and plugins, FormRenderer / ListGrid blocks, Tailwind CSS v4 setup, request lifecycle.
3. **[Customising Hyvä Admin Theme Next](customization.md)** — Design tokens, template overrides, build commands, admin shell extensions.
4. **[Adding and customising admin forms](forms.md)** and **[Rendering admin grids](grids.md)** — Integration points for forms and listings.
5. **[Legacy admin compatibility](legacy-compatibility.md)** — Fallback routes, the legacy JS globals shim, known incompatibilities.
6. **[Troubleshooting](troubleshooting.md)** — Common issues with DI metadata, layout cache, handle duplication.

## All documentation pages

Every page in this directory, listed alphabetically for quick reference.

| Page | Purpose |
|---|---|
| **[architecture.md](architecture.md)** | How the package is structured: themes, module, plugins, layout lifecycle. |
| **[customization.md](customization.md)** | Design tokens, template overrides, build commands, admin shell extensions. |
| **[forms.md](forms.md)** | Auto-discovery and manual customisation of admin forms via FormRenderer. |
| **[grids.md](grids.md)** | ListGrid block for listing UI components. |
| **[legacy-compatibility.md](legacy-compatibility.md)** | Fallback routes, JavaScript globals shim, Hyvä / legacy coexistence. |
| **[migrating-unsupported-tabs.md](migrating-unsupported-tabs.md)** | Recipe for replacing "Unsupported" stub tabs via `tab_overrides`. |
| **[migration-status.md](migration-status.md)** | Forms migrated to FormRenderer, remaining targets, fallback routes. |
| **[overview.md](overview.md)** | What Hyvä Admin Theme Next is and its benefits. |
| **[troubleshooting.md](troubleshooting.md)** | Symptom / cause / solution entries for common issues. |

## Reading tips

!!! tip "Use in-page navigation"
    Every page has descriptive section headings. If a page is long (architecture, forms, troubleshooting), scan the headings first and jump to the section you need rather than reading top-to-bottom.

!!! info "Related Topics links"
    Each page ends with a "Related Topics" section linking to neighbouring pages. Follow these to build context when one page references a concept defined elsewhere.

!!! note "Upstream Hyvä documentation"
    This directory documents the admin theme specifically. General Hyvä Commerce documentation — installation, storefront themes, hyva.config.json schema — lives at https://docs.hyva.io/. Links in the pages here point to https://docs.hyva.io/ where topics overlap.

## Architecture decisions

Architecture decision records (ADRs) capturing the rationale for non-trivial design choices live at [`adr/`](adr/):

- **[ADR-0001 — Auto-discovery of admin form UI components](adr/0001-auto-form-discovery.md)** — design and trade-offs of the form/listing auto-swap plugin.
- **[ADR-0002 — Auto-discovery of tab providers](adr/0002-auto-tab-provider-discovery.md)** — proposed (not yet implemented) extension to auto-derive `tab_overrides` from the merged UI config.
- **[ADR-0003 — `ComponentResolver`](adr/0003-component-resolver.md)** — the shared seam between `FormRenderer` and `ListGrid` that owns UI-component instantiation, option resolution, and structural data extraction. Listing fully migrated; form migration in progress.
- **[ADR-0004 — `TabOverrideRenderer` extraction](adr/0004-tab-override-renderer.md)** — the legacy-tab subsystem carved out of `FormRenderer` into a dedicated peer block. Where ADR-0002's auto-tab-discovery work lands.
- **[ADR-0005 — `LayoutHandlePrefixer`](adr/0005-layout-handle-prefixer.md)** — consolidates the "every layout handle has a `hyva_`-prefixed twin" rule into one module; the two observers become thin dispatchers.
