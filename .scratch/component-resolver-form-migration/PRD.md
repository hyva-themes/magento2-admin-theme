# Complete the `FormRenderer` migration onto `ComponentResolver` / `ResolvedForm`

Status: complete (Slice A shipped 2026-05-05 ea5dc73-prior; Slice B shipped 2026-05-06 ea5dc73; Slice C shipped 2026-05-07 b8183e6; tests + follow-ups pending merge 2026-05-07). Three follow-up issues split out: 05 (deferred toolbar assertions), customer-toolbar-parity/01 (Delete buttons), save-and-continue-back-param/01 (Alpine ordering). Plus issue 06 — addresses-tab regression introduced by Slice B and fixed 2026-05-07.

## Problem Statement

`Hyva\AdminThemeNext\Block\Adminhtml\Form\FormRenderer` is still ~1,700 lines after the partial migration to `ComponentResolver` (see ADR-0003). The block today owns three tightly-coupled clusters of logic that prevent it from collapsing to a thin block adapter:

1. **Fieldset + field extraction** — `collectFieldsets`, `extractFieldConfig`, `resolveFieldLabel`, `resolveDataScope`, `sortFieldsetsByOrder`, `extractListingStubs`. Pure config-walking, no request dependency.
2. **The primitive extraction tree** — `extractPrimitiveEntry`, `resolvePrimitiveComponentType`, `extractContainerEntry`, `extractComponentEntry`, `extractButtonEntry`, `extractModalEntry`, `extractInsertFormEntry`, `extractInsertListingEntry`, `resolveImports`, `resolveProviderToken`. The `<insertListing>` and `<imports>` paths read the form's data provider via `getFormData()` to substitute provider tokens like `${ $.customer.entity_id }` into `request_params` for embedded grids.
3. **Tab assembly + content blocks** — `getAllSections` orchestrates fieldsets + htmlContent stubs + content blocks + `tab_overrides` from the layout XML, applies sortOrder + declared-position ordering, and delegates content-block rendering to `TabOverrideRenderer` (already extracted, see ADR-0004).
4. **Form-level toolbar buttons** — `getToolbarButtons` (form variant), `normalizeFormButton`, `resolveButtonProvider`, `resolveButtonBackParam`. Similar shape to the listing toolbar (already migrated) but with a form-specific class-mapping step and a request-aware `back` URL parameter.
5. **Form-level data and identity** — `getFormData`, `getEntityId`, `isNewEntity`, `getSaveUrl`, `getFormTitle`, `getFormInitialState`, `getPrimaryFieldInputName`, `getFieldInputName`, `resolveInputNameScope`, `isAssocArray`. Mostly request-aware (queries the data provider, reads from the request, builds URLs in the request scope).

The friction this leaves in place:

- **Locality** — fieldset + primitive extraction logic lives in `FormRenderer` but its sibling `ListGrid` already calls into `ComponentResolver` for analogous work. New contributors looking at "how does Hyvä read a UI component?" land in two different places depending on form vs listing.
- **Test surface** — fieldset traversal, primitive-type discrimination, htmlContent stub label/class extraction, and tab ordering are precisely the kind of pure-ish data transforms that benefit from unit tests, but they remain on a request-coupled block class. Today the package has no PHPUnit coverage at all.
- **ADR-0003's promise is half-kept** — the resolver pattern is established for listings end-to-end, partial for forms. Until form structure lives on `ResolvedForm`, every method `FormRenderer::getX()` either delegates to the resolver (post-migration) or carries its own walk (pre-migration), and contributors have to read the file to know which.

A separate prerequisite friction lives at the seam itself: the resolver is **request-agnostic** by contract (ADR-0003), but several primitive extractions today substitute provider tokens against form data inside the extraction call. To migrate them while keeping the seam clean, tokens must surface from the resolver as raw strings; the block applies form-data substitution as a follow-on pass.

## Solution

Complete the form-side migration in three sequenced slices:

- **Slice A — fieldsets + primitive tree.** Move the fieldset extraction (`collectFieldsets` and friends) and the primitive extraction tree into `ComponentResolver` as private methods. Promote `fieldsets` onto `ResolvedForm`. Establish the **two-pass token substitution design**: `resolveImports` and `extractInsertListingEntry` return `imports` / `request_params` with provider tokens **raw**, and `FormRenderer` runs a substitution pass after retrieving the resolved fieldsets that walks the structure and resolves tokens against `getFormData()` via `resolveProviderToken`. Form-data tokens that don't resolve stay verbatim (matches today's "client-side concern" semantics for sibling-component tokens).

- **Slice B — tab assembly.** Move `getAllSections` orchestration into the resolver. The orchestration combines fieldsets + htmlContent stubs (already on `ResolvedForm`) + the declared-order walk over the raw merged config + `tab_overrides` folding (which stays on `TabOverrideRenderer` per ADR-0004 — the resolver hands `TabOverrideRenderer` the structural list, the renderer applies overrides and returns the result). Promote `tabs` (plus the assembled `allSections`) onto `ResolvedForm`. Drop `FormRenderer::loadRawComponentData` once both `getHtmlContentStubs` and `getAllSections` route through the resolver's copy.

- **Slice C — form-level toolbar buttons + the small remaining config readers.** Migrate `getToolbarButtons` (form variant) onto `ResolvedForm` using the resolver's existing button resolution from the listing migration. Form-specific class mapping (`primary` → `btn-primary` etc.) lives in the resolver's form path. The `back` param remains request-aware and is applied by the block as a layered URL substitution after retrieving the resolved buttons. Migrate the small remaining config-only readers (`getFormTitle`'s component-label fallback path; any other pure-config getters left over).

The remaining form-level data methods (`getFormData`, `getEntityId`, `isNewEntity`, `getSaveUrl`, `getFormInitialState`, `getPrimaryFieldInputName`, `getFieldInputName`, `resolveInputNameScope`, `isAssocArray`) stay on `FormRenderer` by design — they are request-aware or layout-arg-aware, so they belong on the request-aware adapter side of the seam (per ADR-0003).

After all three slices, `FormRenderer` is roughly the size of `ListGrid` after its migration (~400 lines): a thin block adapter holding only request-aware orchestration, layout-arg-aware shape adapters, and rendering helpers. `ResolvedForm` carries the structural surface as readonly properties, which becomes the test surface for the most complex code in the package.

## User Stories

1. As a contributor reading the codebase, I want to find UI-component fieldset extraction logic in one place, so that I don't have to read both `FormRenderer` and `ListGrid` to understand how Hyvä reads a UI component.
2. As a contributor reading the codebase, I want `FormRenderer` to be a thin block adapter, so that the file fits comfortably in my head when I'm looking for rendering or request-aware logic.
3. As a contributor extending the form pipeline, I want `ResolvedForm` to carry a stable, well-typed structural surface, so that I can add new template features without reverse-engineering the block's private methods.
4. As a maintainer, I want the resolver's request-agnostic boundary preserved, so that future request-related changes (header/back param semantics, multi-store scoping) don't ripple into the structural extraction code.
5. As a maintainer, I want fieldset and primitive extraction unit-testable against fixture UI components, so that regressions like the empty Name/SKU rendering or the missing customer tabs are caught by tests rather than browser smoke checks.
6. As a contributor implementing ADR-0002 (auto-tab-discovery), I want the htmlContent stub generation to live next to fieldset extraction in the resolver, so that auto-derived overrides have the same data-shape vocabulary as hand-authored ones.
7. As a contributor adding a new admin form via `AutoUiComponentPlugin`, I want the form to render with full structural fidelity (all fieldsets, all htmlContent stubs labelled correctly, declared-order tab ordering, embedded `<insertListing>` grids scoped via `request_params`), so that I don't have to author per-form layout XML for typical cases.
8. As an admin user editing an entity backed by a form with `<insertListing>` children (e.g. a customer's orders or addresses), I want the embedded grids to be scoped to the current entity, so that I see only this customer's data instead of an unfiltered list.
9. As an admin user editing a customer (or any form with htmlContent tabs configured via `tab_overrides`), I want every configured tab to render with full content, so that I can complete admin tasks without falling back to the legacy theme.
10. As an admin user editing any form, I want the toolbar buttons (Save, Save and Continue, Reset, Reset Password, Force Sign-In, Login as Customer, etc.) to route to their correct destinations including the `back` URL preservation, so that "Save and Continue Edit" returns me to the same form rather than the listing.
11. As an admin user editing any form, I want the form title and component label to render correctly, so that I have visual confirmation of which entity I'm editing and which scope the form is scoped to.
12. As a third-party module author shipping a `<uiComponent name="acme_form"/>`, I want my form to inherit the same structural rendering pipeline first-party Hyvä forms use, so that I don't have to author Tailwind-specific glue.
13. As a contributor running the package's tests, I want resolver-level fixtures to validate the structural extraction against representative UI components (customer, CMS page, system config), so that I know the resolver handles the variety of shapes in production Magento before browser-testing.
14. As a contributor implementing tab-override auto-discovery (ADR-0002), I want a clean integration point where the resolver hands `TabOverrideRenderer` a fully-assembled section list, so that the auto-discovery logic only needs to handle the synthesis step rather than re-walking the merged config.
15. As a maintainer reviewing the diff, I want each migration slice to land independently with a smoke test of customer-edit, customer-grid, product-listing, and product-edit pages, so that any regression is bounded to a single slice and easy to bisect.
16. As a contributor watching `var/log/exception.log` during development, I want the resolver's failure modes (missing namespace, mis-instantiated component, bad token, missing data provider) to log at appropriate levels and degrade gracefully, so that one broken form doesn't 500 the admin.

## Implementation Decisions

### Module shape and seam

- The shared seam between `FormRenderer` / `ListGrid` is `ComponentResolver` (per ADR-0003). It owns: UI-component instantiation (via direct injection of `TolerantUiComponentFactory`), recursive `prepare()`, per-namespace caching, option resolution, primary-field resolution (form chain vs listing chain), and structural extraction returned via `ResolvedForm` / `ResolvedListing` value objects.
- `ResolvedForm` (value object) gains `fieldsets`, `tabs`, `allSections`, and `toolbarButtons` properties as the slices progress. The existing properties (`namespace`, `primaryField`, `component`, `htmlContentStubs`, `isTabsLayout`, `componentLabel`) remain.
- The resolver is **request-agnostic by contract**. Anything that depends on the live HTTP request (data provider data, request-param substitution, the toolbar `back` parameter, save URLs, registry seeding) stays on `FormRenderer` (or on `TabOverrideRenderer` for tab-override-specific request work).

### Slice A — fieldsets + primitive tree (two-pass token substitution)

- All extraction methods move into `ComponentResolver` as private methods. The resolver's structural output for primitives carries `imports` and `request_params` with **raw** provider tokens — no form-data substitution at extraction time.
- `FormRenderer` adds a substitution pass that walks the resolved fieldsets and primitives, finds `imports` and `request_params` entries containing tokens, and resolves them via the existing `resolveProviderToken` (which queries `getFormData()`). Tokens that resolve to a scalar form-data value are substituted; tokens pointing at sibling components stay verbatim (client-side concern).
- The substitution pass produces the final fieldset structure that `getFieldsets()` returns. The pass is request-aware and lives on the block.
- `extractListingStubs` (which uses `BackendUrl::getUrl('mui/index/render', ...)`) moves with the rest; the resolver already injects `BackendUrl`.
- `FormRenderer::getFieldsets()` and `getFormInitialState()` (which iterates fieldsets to seed Alpine state) become consumers of the resolved + substituted fieldsets.

### Slice B — tab assembly orchestration

- `getAllSections` moves into `ComponentResolver::resolveForm()`. The resolver returns the fully-assembled section list (fieldsets + htmlContent stubs + declared-order ordering) on `ResolvedForm` as `allSections`.
- `tab_overrides` folding stays on `TabOverrideRenderer` per ADR-0004. `FormRenderer::getAllSections()` becomes: read `$resolved->allSections`, hand to `TabOverrideRenderer::applyOverridesToSections($sections, $this->getTabOverrides())`, return.
- Content blocks (`getContentBlocks` already delegates to `TabOverrideRenderer`) remain a separate post-process step appended after declared-order sorting.
- `FormRenderer::loadRawComponentData()` is deleted once both `getHtmlContentStubs` and `getAllSections` route through the resolver's copy.

### Slice C — form-level toolbar buttons + leftover config readers

- `getToolbarButtons` (form variant) moves into the resolver. The resolver's existing button resolution chain (used by listing buttons) is extended with a form-specific class-mapping step (`primary` → `btn-primary`, etc., matching `normalizeFormButton`'s output shape).
- The resolver's button output carries plain URLs without the `back` query parameter applied. `FormRenderer` adds a layered substitution that walks the resolved buttons and appends `?back=<route>` to URLs that opt in via the `resolveButtonBackParam` chain — same pattern as the token substitution in Slice A.
- `getFormTitle`'s component-label fallback path uses `ResolvedForm::componentLabel` (already migrated). The form-data-driven path (`title` / `name` from data provider) remains in the block.

### Sequencing and rollback

- Each slice ships independently with its own DI compile, cache flush, and Playwright smoke check covering customer-edit, customer-grid, product-listing, and product-edit pages.
- When a slice introduces new constructor parameters on `ComponentResolver`, the di.xml binding (especially `uiConfigFactory` → `uiComponentConfigFactory`) is checked first — the regression that hid the customer tabs (#16) traced to a missing DI binding on a newly-injected dependency.
- Slice A is largest in line-count and risk. It can be split further if the substitution pass turns out to need its own iteration: (A1) move fieldset/field extraction without primitives, (A2) move primitive tree with two-pass design.

### Documentation side effects

- `CONTEXT.md` glossary entries for `ResolvedForm` get extended as properties are added.
- `docs/adr/0003-component-resolver.md` is updated to reflect "form fully migrated" once Slice C lands.
- The "Subsequent iterations will promote …" line in `ResolvedForm.php`'s docblock is trimmed as the iterations complete.

## Testing Decisions

### What makes a good test in this codebase

The deepened modules (`ComponentResolver`, `ResolvedForm`, `TabOverrideRenderer`) are the test surface. Tests assert on **external behavior** of those interfaces — given a UI component (real or fixture), the resolver returns a `ResolvedForm` with specific shape; given a section list and a `tab_overrides` map, the renderer returns the expected merged section list. Tests should not assert on internal method calls, private state, or which Magento APIs are called underneath.

The right level for most coverage is integration-style PHPUnit: boot the Magento ObjectManager, instantiate the resolver, call against a real merged UI component config (e.g. `customer_form`, `cms_page_form`, `system_config_form`), assert on the returned `ResolvedForm` properties. Pure unit tests (no Magento boot) are appropriate for the smaller modules — `LayoutHandlePrefixer::shouldPrefix()` mocks two collaborators; `prefixXmlUpdates()` is a pure transform on a `LayoutElement` fixture.

### Modules to test

- `ComponentResolver::resolveForm()` against `customer_form`, `cms_page_form`, `cms_block_form`, and one third-party form if available. Assert: primary field, fieldsets, tabs, htmlContent stubs (names, labels, block classes), allSections ordering, toolbar buttons, isTabsLayout, componentLabel.
- `ComponentResolver::resolveListing()` against `customer_listing`, `cms_page_listing`, `product_listing`. Assert: primary field, columns (including value_map for select columns), filters (including select-with-options), toolbar buttons (URLs routed), mass actions (URLs routed).
- `ComponentResolver::resolveOptions()` against representative shapes: array, `OptionSourceInterface` instance, `toOptionArray()`-only object, class-name string, nested option groups (depth indentation), broken sources (returns `[]` with logged warning).
- `TabOverrideRenderer::applyOverridesToSections()` with fixture sections + `tab_overrides` configs covering: no overrides (passthrough), `type: "block"` overrides, `type: "listing"` overrides, overrides whose block reports `canShowTab() === false` or `isHidden() === true` (passthrough preserved), missing `block_class` (passthrough).
- `LayoutHandlePrefixer::shouldPrefix()` and `prefixXmlUpdates()` — pure unit tests with mocked `RequestInterface` / `CurrentTheme` and a fixture `LayoutElement`.
- `FormRenderer`'s token-substitution pass (Slice A): given a resolved fieldset structure with raw tokens and a fixture form-data array, the pass produces the expected substituted structure. This is a pure transform once extracted into a private method.

### Prior art

The package has no existing PHPUnit tests, so no prior art to mirror. Looking at the broader Hyvä Commerce codebase and Magento integration test patterns is the closest precedent: integration tests that boot the Magento ObjectManager and assert on returned data shapes from services. Use Magento's `\Magento\TestFramework\Helper\Bootstrap::getObjectManager()` pattern for instantiating the resolver in integration tests.

The first round of tests should land in the same PR as Slice A. Without tests, the migration risks the same kind of silent regression that hid the customer tabs (#16).

## Out of Scope

- The form-level data methods (`getFormData`, `getEntityId`, `isNewEntity`, `getSaveUrl`, `getFormInitialState`, `getPrimaryFieldInputName`, `getFieldInputName`, `resolveInputNameScope`, `isAssocArray`) stay on `FormRenderer` by design. They are request-aware and belong on the adapter side of the seam.
- Rendering helpers (`renderFormField`, `renderFieldsetStub`, `renderFieldLabel`, `renderPrimitive`, `resolveFieldTemplate`, `hasFieldTemplate`, `getFieldTemplateByElement`) stay on `FormRenderer`. They are template-binding code that depends on the block's `$fieldTemplateMap` / `$componentTemplateMap` / `$primitiveTemplateMap` injected arrays.
- ADR-0002's auto-tab-discovery is not part of this PRD. It's a separate effort that lands inside `TabOverrideRenderer` once the resolver-side migration is complete.
- Performance optimization is not in scope. The resolver builds a fresh `ResolvedForm` on each call; per-namespace caching at the value-object level can be added later if profiling shows it matters. The underlying component is already cached per request via `resolveUiComponent`.
- Test infrastructure setup (Magento test bootstrap, CI integration, GitHub Actions workflow for `phpunit`) is adjacent work — the PRD assumes a standard Magento integration-test runner is available or can be added with minimal effort.
- Migration of `FormRenderer`'s `<imports>` resolution semantics (the `${ $.foo.bar }` token grammar) is preserved as-is. Any clean-up of that grammar belongs in a separate effort.

## Further Notes

- The project's domain glossary (`CONTEXT.md`) already names the relevant concepts: `ComponentResolver`, `ResolvedForm`, `ResolvedListing`, `FormRenderer`, `ListGrid`, `TabOverrideRenderer`, `tab_overrides`, "Tab provider", "Unsupported tab / htmlContent stub". Use these terms exactly throughout the implementation; do not introduce synonyms.
- ADRs `0003-component-resolver.md`, `0004-tab-override-renderer.md`, and `0005-layout-handle-prefixer.md` capture the architectural decisions made before this PRD. Read them first; they explain why the seam is shaped the way it is and which trade-offs were considered.
- Working directory note: this package lives at `local-src/theme-admin-next/` inside a Warden-managed Magento install. The Magento root is `../..`. Commands like `bin/magento setup:di:compile`, `bin/magento cache:flush`, `tail var/log/exception.log` run from there, typically via `warden env exec php-fpm <command>`.
- Browser smoke testing uses Playwright MCP. The local admin lives at `https://app.admin-theme-next.test/admin/` with credentials `dev` / `dev@123`. After each slice, smoke-test customer-edit (id=1), customer-grid, product-listing, and product-edit. Watch `var/log/exception.log` for new entries.
- The lesson from regression #16: when migrating a constructor-injected dependency from one class to another, **check the source class's `di.xml` for argument-bindings that need to follow**. The default Magento DI resolution often *almost* works for factory-style services like `DataInterfaceFactory`, which makes such regressions silent until a cache clear catches them.
- `FormRenderer::getFormComponent()` is currently a 4-line delegate to `$this->componentResolver->resolveUiComponent(...)`. After Slice C, it can disappear entirely; consumers within the block read `$this->componentResolver->resolveForm(...)?->component` directly.

## Comments

### 2026-05-05 — Slice A shipped

- Migrated to `ComponentResolver`: `collectFieldsets`, `sortFieldsetsByOrder`, `extractFieldConfig`, `resolveFieldLabel`, `resolveDataScope`, `resolveFieldOptions`, `extractListingStubs`, plus the full primitive-extraction tree (`extractPrimitiveEntry`, `resolvePrimitiveComponentType`, `extractContainerEntry`, `extractComponentEntry`, `extractButtonEntry`, `extractModalEntry`, `extractInsertFormEntry`, `extractInsertListingEntry`).
- `ResolvedForm` gained the `fieldsets` readonly property. Resolver populates it via a new private `resolveFormFieldsets(...)` orchestrator.
- Two-pass token substitution implemented as designed: resolver carries raw `${ $.provider }:...` tokens inside primitives' `imports` / `request_params` entries; `FormRenderer::getFieldsets()` runs `applyTokenSubstitution()` against `getFormData()` before returning the structure templates consume. `insertListing.request_params` drops entries that don't resolve to a scalar (preserves prior semantics — sibling-component tokens never become HTTP request parameters); `component.data` / `button.imports` / `insert_form.imports` keep raw tokens verbatim when unresolved (client-side concerns forwarded to the JS layer).
- `FormRenderer` shrank from 1,726 → 1,246 lines (−480, −28%). `ComponentResolver` grew accordingly (805 → 1,391 lines).
- No new constructor parameters on `ComponentResolver` — `BackendUrl`, `Escaper`, `LoggerInterface`, `ObjectManagerInterface`, `DataInterfaceFactory`, `ButtonProviderFactory`, `TolerantUiComponentFactory` already injected. **No DI binding regression** of the kind that hid the customer tabs (#16) — verified by smoke test.
- Smoke check passed: customer-edit (id=1) renders all 9 tabs (Customer View, Account Information, Addresses, Orders, Shopping cart, Newsletter, Billing Agreements, Product Reviews, Wish List unsupported); Account Information fields prefilled with Veronica's data; Orders tab embeds the customer-scoped listing (3 orders for customer_id=1 — confirms `request_params` substitution); customer-grid / product-listing / cms-page-listing populated with correct columns; cms-page-edit (id=2) renders all 5 fieldsets prefilled (`Home Page`, Content, SEO, Page in Websites, Design, Custom Design Update). Zero new entries in `var/log/exception.log`.
- Tests: shipped `Test/Unit/Block/Adminhtml/Form/FormRendererTokenSubstitutionTest.php` covering five cases (component/data resolution, sibling-token verbatim preservation, request_params scalar-only filter, container/modal recursion, field passthrough). 5 tests / 7 assertions / all green via `dev/tests/unit/phpunit.xml.dist`.
- **Deferred**: integration tests for `ComponentResolver::resolveForm()` against `customer_form` / `cms_page_form` / `cms_block_form`. Magento's `dev/tests/integration/phpunit.xml.dist` only discovers `app/code/*/*/Test/Integration` — the package lives under `vendor/hyva-themes/...`, so test discovery needs an additional `<directory>` entry or a custom suite. Treating that as adjacent infrastructure work per the PRD's "Out of Scope" caveat. Slice B is the right time to revisit.
- **Surprise**: `Magento\Framework\View\Element\ComponentVisibilityInterface` import was previously on `FormRenderer` because `collectFieldsets` honoured `isComponentVisible()` — that gate moved to the resolver alongside the recursion. Behaviour preserved (e.g. customer Addresses fieldset still hides on a not-yet-created customer).
- **Next slice**: B (tab assembly orchestration onto the resolver). Hand-off to human review before starting.

### 2026-05-06 — Slice B shipped

- Committed at `ea5dc73` ("Slice B: migrate tab assembly to ComponentResolver"). On `main`.
- `ResolvedForm` gained readonly `$allSections` + `$tabs`. `FormRenderer::getAllSections()` collapsed to an 18-line adapter; `getTabs()` re-derives from the override-applied list. Removed: `FormRenderer::loadRawComponentData()`, `getHtmlContentStubs()`, and the `DataInterfaceFactory $uiConfigFactory` DI binding.
- Browser verified across the canonical smoke set; zero new exception-log entries. See [`./issues/01-slice-b-tab-assembly.md`](./issues/01-slice-b-tab-assembly.md) Comments for full detail.

### 2026-05-07 — Slice C implemented (pending merge to main)

- `ResolvedForm` gained readonly `$toolbarButtons`. Resolver owns form-toolbar resolution end-to-end; `FormRenderer::getToolbarButtons()` is now a thin adapter that only applies the request-aware `back=<route>` substitution. `getFormComponent()` is gone; consumers read `$this->componentResolver->resolveForm(...)?->component`.
- ADR-0003 status updated to "form fully migrated; listing fully migrated". CONTEXT.md `ResolvedForm` glossary extended.
- `FormRenderer.php` ended at **1108 lines**, not the PRD's ~400-line target. The methods that would close the gap (form-data/identity cluster, token-substitution pass, rendering helpers) are listed as out-of-scope by this PRD by design — they are request-aware or template-binding code. Closing the remaining gap would require a follow-up PRD that carves out a thinner block adapter, e.g. by promoting more of the substitution pass into a sibling class.
- Browser verified by a follow-up agent on the uncommitted diff: all 8 acceptance steps pass on functional contract. See [`./issues/02-slice-c-toolbar-and-leftover-readers.md`](./issues/02-slice-c-toolbar-and-leftover-readers.md) Comments for full detail.
- Two pre-existing parity gaps surfaced (not Slice C regressions): Delete Customer + Delete Page missing on Hyvä toolbars ([`../customer-toolbar-parity/issues/01-delete-customer-button-missing.md`](../customer-toolbar-parity/issues/01-delete-customer-button-missing.md)); Save and Continue Edit Alpine event-ordering bug ([`../save-and-continue-back-param/issues/01-customer-edit-back-param-not-set.md`](../save-and-continue-back-param/issues/01-customer-edit-back-param-not-set.md)).

### 2026-05-07 — Test infrastructure caught up (pending merge to main)

- Issue 03 wired the integration-test runner (`dev/tests/integration/{phpunit.xml.dist,bootstrap.php}` + `Test/Integration/{SmokeTest.php,README.md}`). Lives on worktree branch `worktree-agent-a9a078a821d301647`.
- Issue 04 shipped the initial resolver test pass: 33 new tests / 226 assertions covering `resolveForm` (sans `toolbarButtons`), `resolveListing`, `resolveOptions`. Lives on worktree branch `worktree-agent-aa6c5b62c0322cbbb`.
- Combined suite: 34 tests / 227 assertions / all passing (per the runner command in `Test/Integration/README.md`).
- A bootstrap follow-up surfaced during issue 04 development: `AreaList::getArea(adminhtml)->load(PART_CONFIG)` is required for the resolver's `uiConfigFactory` binding to be picked up. Fix is in issue 04's worktree but must be folded onto issue 03's branch before that branch lands.
- The PRD's "first round of tests should land in the same PR as Slice A" promise was deferred at the time and is now fulfilled. The deferred toolbar-button assertions are tracked in [`./issues/05-resolver-form-toolbar-button-assertions.md`](./issues/05-resolver-form-toolbar-button-assertions.md).

### 2026-05-07 — Addresses-tab regression from Slice B (fixed)

Browser verification on `/admin/customer/index/edit/id/1/` (Veronica) Addresses tab on Hyvä Admin Default surfaced empty default-billing/shipping cards and an empty addresses grid — bug existed since Slice B (commit `ea5dc73`, 2026-05-06) but was not caught at the time because Slice B's verification covered tab order + Customer View + Account Information + Orders, not the Addresses tab content.

**Root cause:** Slice B promoted `getAllSections()` orchestration into `ComponentResolver::buildAllSections()`, which returns sections with **raw** provider tokens (request-agnostic by contract). Pre-Slice-B, the block-side `getAllSections()` iterated `getFieldsets()` first, which calls `applyTokenSubstitution()`. Slice B's new path returns the resolver's raw sections to `getTabs()` → templates, never substituted. Customer Addresses is the only fieldset that surfaced the regression because it's the only one with primitive children carrying `${ $.provider }:...` tokens that aren't routed through `tab_overrides` (Orders / Newsletter / Cart / Reviews / Wishlist all bypass via `tab_overrides`).

**Fix:** call `applyTokenSubstitution()` on the override-applied section list inside `FormRenderer::getAllSections()`, before content blocks are appended. One line of code + four lines of comment. Idempotent for non-token values, so safe across all section types.

Tracked under [`./issues/06-addresses-tab-regression.md`](./issues/06-addresses-tab-regression.md).

### 2026-05-07 — PRD complete from this branch's perspective

The three slices the PRD scoped (A on 2026-05-05, B on 2026-05-06, C on 2026-05-07) have shipped or are pending-merge. Test coverage caught up via issues 03 + 04. Three follow-up issues are drafted for separate scheduling — they are not part of this PRD's scope:

- [`./issues/05-resolver-form-toolbar-button-assertions.md`](./issues/05-resolver-form-toolbar-button-assertions.md) — extend the integration suite with `ResolvedForm::$toolbarButtons` assertions (deferred from issue 04 because Slice C wasn't on `main` yet).
- [`../customer-toolbar-parity/issues/01-delete-customer-button-missing.md`](../customer-toolbar-parity/issues/01-delete-customer-button-missing.md) — Delete Customer / Delete Page missing on Hyvä toolbars (vendor `<button name="delete"/>` shape unhandled).
- [`../save-and-continue-back-param/issues/01-customer-edit-back-param-not-set.md`](../save-and-continue-back-param/issues/01-customer-edit-back-param-not-set.md) — Alpine event-ordering bug on Save and Continue Edit.

The remaining gap from the PRD's "after all three slices, FormRenderer is roughly the size of `ListGrid` (~400 lines)" target — the actual landing was 1108 lines — is by design: the methods that would close the gap are out-of-scope per the PRD's "Out of Scope" section. A future PRD could carve a thinner block adapter if the size becomes a maintenance pain point.
