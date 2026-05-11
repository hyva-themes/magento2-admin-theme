Then we'll be done with this sessionsnis# Project context — Hyvä Admin Theme Next

A Tailwind CSS v4 + Alpine.js replacement for the Magento 2 admin UI. Ships as a single composer package (`hyva-themes/commerce-theme-admin-next`) containing two adminhtml themes plus the `Hyva_AdminThemeNext` module under `src/`.

For narrative architecture and rendering details, see [`docs/architecture.md`](docs/architecture.md). For project decisions, see [`docs/adr/`](docs/adr/).

## PHPCS guardrails

Use these defaults when writing or reviewing code in this repo to prevent recurring sniffs:

- **No `final` classes** in Magento module/theme code (including tests) unless an explicit local standards exception is agreed first.
- **Escape by output context in `.phtml`**:
  - HTML text nodes: `$escaper->escapeHtml(...)`
  - HTML attributes: `$escaper->escapeHtmlAttr(...)`
  - JS string payloads in inline scripts/Alpine handlers: `$escaper->escapeJs(...)` or `json_encode(...)` for JS literals
- **Do not use `addslashes()` in templates**; prefer `json_encode(...)` when embedding PHP strings into JavaScript.
- **Prefer `$escaper` over `$block->escape*()`** in templates.
- **Keep lines below 200 chars** (extract long inline SVG/style/JS fragments to local variables).
- **Use narrow PHPCS suppressions only when needed**:
  - Scope suppressions to the smallest block/function possible.
  - Add a short reason comment next to `phpcs:disable`.
  - Re-enable immediately with `phpcs:enable`.
- **Run `sniff src/` before pushing** (or at least run it on changed files) to catch regressions early.

## Glossary

Terms used throughout this codebase. Use these spellings — avoid synonyms.

- **Hyvä admin theme** — the active theme in this project. Composed of the *reset theme* and the *admin theme*.
- **Reset theme** — `adminhtml/Hyva/theme-admin-next-reset`. Strips legacy admin CSS/JS (`styles.css`, RequireJS, KnockoutJS, jQuery UI). No parent theme.
- **Admin theme** — `adminhtml/Hyva/theme-admin-next`. Tailwind-styled templates and layout overrides. Inherits from the reset theme.
- **Legacy theme** — `Magento/backend`. Stock Magento admin theme. Unmigrated routes fall back to it.
- **`Hyva_AdminThemeNext` module** — the companion PHP module. Theme detection, layout-handle prefixing, the `FormRenderer` and `ListGrid` blocks, plugins, view models.
- **ViewModel** — a Magento-aware adapter (implementing `ArgumentInterface`) that mediates between Magento services (helpers, models, registries, sessions, factories) and a `.phtml` template. Returns template-friendly types (arrays, strings, scalars) and owns invariants the template shouldn't carry. Templates require it via `$viewModels->require(SomeViewModel::class)` — see [view-model-registry rule](.claude/rules/view-model-registry.md). **Use a ViewModel for** page chrome, custom panels, and forms that don't go through the UI-component pipeline (the order *view* page, the system-account form, the editor preview, etc.). **Don't use a ViewModel for** anything driven by `AutoUiComponentPlugin` — `*_form`, `*_listing`, `*_grid` data is owned by the `ComponentResolver` / `FormRenderer` / `ListGrid` pipeline. Adding a parallel ViewModel for that data duplicates the resolver and goes stale.
- **`FormRenderer`** — `Hyva\AdminThemeNext\Block\Adminhtml\Form\FormRenderer`. Renders any Magento form UI component (`*_form`) via Alpine + Tailwind templates.
- **`ListGrid`** — `Hyva\AdminThemeNext\Block\Adminhtml\Grid\ListGrid`. Renders any Magento listing UI component (`*_listing`, `*_grid`).
- **`ComponentResolver`** — the module that reads a Magento UI component (form or listing) and returns a normalised, resolved view of it. Fallbacks applied (primary field, input scope), options resolved (from `OptionSourceInterface`, class strings, arrays, `toOptionArray()`), construction errors tolerated. Request-agnostic: returns config with placeholders intact; callers apply request substitution.
- **`ResolvedForm`** — the resolved view of a Magento `form` UI component, returned by `ComponentResolver::resolveForm()`. Carries the structural fieldset tree (with raw provider tokens — `FormRenderer` runs a substitution pass against form data), htmlContent children, the assembled section list (`allSections`) and the tab-eligible subset (`tabs`), the form-toolbar buttons (`toolbarButtons` — plain URLs; `FormRenderer` applies the request-aware `back=<route>` substitution), primary field, layout flags, and component label. Consumed by `FormRenderer`.
- **`ResolvedListing`** — the resolved view of a Magento `listing` UI component, returned by `ComponentResolver::resolveListing()`. Carries columns, filters, mass actions, toolbar buttons, primary field. Consumed by `ListGrid`.
- **Auto-discovery** — the `AutoUiComponentPlugin` mechanism that rewrites `<uiComponent name="*_form|*_listing|*_grid"/>` in the layout into a `FormRenderer` / `ListGrid` block. See [ADR-0001](docs/adr/0001-auto-form-discovery.md).
- **Tab provider** — an `<htmlContent>` child of a form UI component that wraps a legacy PHP block (e.g. customer Orders, Reviews, Newsletter tabs).
- **`tab_overrides`** — layout argument on a `FormRenderer` block mapping a tab name to a handler config (`block` or `listing` shape). The single configuration surface for migrating unsupported tabs.
- **`TabOverrideRenderer`** — the module that consumes `tab_overrides`, instantiates the configured legacy PHP block (or listing UI component), seeds any required registry state, applies placeholder substitution, and renders the result as Hyvä-shaped tab content. The seam ADR-0002's auto-tab-discovery extends.
- **Unsupported tab / `htmlContent` stub** — placeholder card emitted for an `<htmlContent>` child whose wrapped block hasn't been migrated. Replaced by a real render via `tab_overrides` (or auto-derivation per ADR-0002).
- **`placement`** — metadata on each htmlContent stub: `'top-level'` for stubs declared as a direct child of the form, `'in:<parentFieldsetName>'` for stubs nested inside a fieldset or container. Drives whether the stub renders as a standalone tab/section (`top-level`) or folds into the parent fieldset's primitive children (`in:...`). Captured by `ComponentResolver::collectHtmlContentStubs()`.
- **`tab_provider` entry** — primitive-tree entry type produced when a nested htmlContent stub is folded into its parent fieldset's `children` list. Renders inline within the fieldset via `Magento_Ui::form/component/tab-provider.phtml`, which delegates to `FormRenderer::renderTabProviderInline()` → `TabOverrideRenderer::renderHtmlContentStubInline()`. The unified seam through which nested htmlContents reach the same render path as top-level stubs.
- **`child_blocks`** — readonly field on each htmlContent stub carrying an ordered list of `{ class, template?, name?, children? }` descriptors parsed from the htmlContent's `<block><block/></block>` graph in the merged UI XML. `TabOverrideRenderer` synthesises a `children` map on the auto-derived override from this list, keyed by descriptor `name` (or class basename fallback). Enables Coupons-tab-style declared-children rendering without hand-authored `tab_overrides.children`.
- **Compound override key** — `tab_overrides` map key shape `<parentFieldsetName>.<stubName>` for disambiguating sibling fieldsets that share a literal stub name (sales_rule's `conditions/html_content` and `actions/html_content`). Bare-name lookup remains as a fallback so Phase 1's contract is preserved.
- **`tree_source`** — block argument on `Hyva\AdminThemeNext\Block\Adminhtml\Rule\Conditions` (`'conditions'` or `'actions'`). When `'actions'`, the block resolves the rule's root combine via `getActions()` rather than `getConditions()` and flips its default `outer_key` to `rule[actions]`. Lets a single block class drive both trees on Cart Price Rule's edit form.
- **`outer_key`** — block argument on the Conditions block (`'rule[conditions]'` or `'rule[actions]'`). Determines the outer POST-body key emitted by the conditions widget's hidden inputs. Defaults from `tree_source` but can be set explicitly for non-rule consumers.
- **Fallback route** — admin route listed in the module's `etc/adminhtml/di.xml` that falls back to the legacy theme. Removed when the route is migrated.
- **Layout handle prefixing** — observer-driven mechanism that prefixes every layout handle with `hyva_` when the Hyvä theme is active, so `hyva_default.xml` etc. only load under the Hyvä theme.
