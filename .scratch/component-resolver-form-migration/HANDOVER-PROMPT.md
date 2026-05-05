# Handover prompt for new agent team

Copy the prompt below verbatim into the new agent's first message. It briefs the agent on the current state, points it at the PRD and ADRs, and sets expectations on workflow.

---

You're picking up an architecture-deepening effort on the `hyva-themes/commerce-theme-admin-next` package — a Tailwind/Alpine replacement for Magento's admin UI.

## Read these first, in this order

1. **`CONTEXT.md`** — the domain glossary. Use these terms exactly: `ComponentResolver`, `ResolvedForm`, `ResolvedListing`, `FormRenderer`, `ListGrid`, `TabOverrideRenderer`, `tab_overrides`, "Tab provider", "Unsupported tab / htmlContent stub", "Layout handle prefixing". Don't drift into "service", "adapter" (in the wrong sense), or "component" as synonyms.
2. **`docs/adr/0003-component-resolver.md`** — explains why `ComponentResolver` exists, what its contract is, and the request-agnostic boundary that all of this work respects. The "Considered alternatives" section documents trade-offs already weighed; don't re-litigate them.
3. **`docs/adr/0004-tab-override-renderer.md`** and **`docs/adr/0005-layout-handle-prefixer.md`** — sister extractions shipped in the same effort. Skim for context on the decomposition pattern.
4. **`.scratch/component-resolver-form-migration/PRD.md`** — your spec. Three sequenced slices (A, B, C). The "Implementation Decisions" section locks the design choices already made, including the **two-pass token substitution** that's the key prerequisite for Slice A.

## Project layout

This package lives at `local-src/theme-admin-next/` inside a Warden-managed Magento install. The Magento root is `../..`. Magento commands run from there, typically via `warden env exec php-fpm <command>`. Examples:

- DI compile: `cd ../.. && warden env exec php-fpm bin/magento setup:di:compile`
- Cache flush: `cd ../.. && warden env exec php-fpm bin/magento cache:flush`
- Tail exceptions: `cd ../.. && warden env exec php-fpm tail -20 var/log/exception.log`

The package layout:
- `src/admin-theme-next-module/` — the PHP module. `Component/` (resolver + value objects), `Block/Adminhtml/Form/` (`FormRenderer`, `TabOverrideRenderer`), `Block/Adminhtml/Grid/` (`ListGrid`), `Service/` (`CurrentTheme`, `LayoutHandlePrefixer`), `Observer/`, `Plugin/`.
- `src/theme-admin-next/` — the Hyvä admin theme (Tailwind v4 build, .phtml templates).
- `src/theme-admin-next-reset/` — the reset theme that strips legacy admin assets.
- `docs/adr/` — ADRs.

## Workflow expectations

- **Land each slice as its own iteration.** Slice A is largest; if it gets unwieldy, split into A1 (fieldset/field extraction without primitives) and A2 (primitive tree with two-pass design).
- **DI binding check, every time.** When you add a constructor parameter to `ComponentResolver` (or any class), check the source class's `di.xml` block for argument-bindings (especially `uiConfigFactory` → `uiComponentConfigFactory` virtualType — that one bit us). Add the matching binding before recompiling.
- **Smoke-test in browser after each slice.** Use Playwright MCP. The local admin is at `https://app.admin-theme-next.test/admin/`. Credentials are stored in your memory under `local_admin_credentials.md` (`dev` / `dev@123`). The minimum smoke set:
  - `/admin/customer/index/edit/id/1/` — customer-edit form. Should show all tabs: Customer View, Account Information, Addresses, Orders, Shopping cart, Newsletter, Billing Agreements, Product Reviews, Wish List (Wish List shows "unsupported" — that's correct, no tab_override defined for it).
  - `/admin/customer/index/` — customer grid. Rows render with all columns populated.
  - `/admin/catalog/product/` — product listing. Name and SKU columns must render values (the bodyTmpl template fix lives in `src/theme-admin-next/Magento_Ui/templates/listing/grid.phtml` line 285 — protect that condition).
  - `/admin/cms/page/` — CMS page listing. Different shape from product/customer, useful regression check.
- **Watch `var/log/exception.log`.** Any new entries from your slice are a regression signal. The pre-existing warnings dated before today are noise.
- **Write tests with each slice.** PRD's Testing Decisions section names the modules and approach. The package currently has zero PHPUnit coverage; that's the highest-leverage work alongside the migration. Don't ship Slice A without tests for at least `ComponentResolver::resolveForm()` against `customer_form` and the new token-substitution pass.
- **Update `CONTEXT.md` and the relevant ADR docblocks** as `ResolvedForm` properties land. Keep the glossary in lockstep with the value objects.

## Specific things to be careful about

- **The request-agnostic boundary on `ComponentResolver` is load-bearing.** If you find yourself wanting to call `$this->_request` or `$this->getRequest()` inside the resolver, stop — the work belongs in the block. The two-pass design exists exactly to keep this boundary clean.
- **`FormRenderer::resolveProviderToken()` is the substitution primitive.** Slice A's substitution pass calls it for each provider token in the resolved structure. Don't move `resolveProviderToken` into the resolver — it reads `getFormData()` which is request-aware.
- **`extractListingStubs` uses `BackendUrl::getUrl(...)`.** When you move it into the resolver, use the resolver's already-injected `BackendUrl` (do not use the block's `getUrl()` helper).
- **`TabOverrideRenderer` handles the `tab_overrides` folding.** Slice B should NOT move tab-override application into the resolver. The resolver hands `TabOverrideRenderer` a section list; the renderer applies overrides; the result goes back to the template. ADR-0004 explains why.
- **htmlContent stub block-class extraction has a fallback chain** (direct array → `__class__` recursive lookup → inline layout-XML parse). The third path is the one that catches `customer_form`'s real shapes. Don't simplify it without testing against customer-edit.

## Scope guardrails

The PRD's "Out of Scope" section is enforced. In particular:
- Don't migrate `getFormData`, `getEntityId`, `isNewEntity`, `getSaveUrl`, `getFormInitialState`, `getPrimaryFieldInputName`, `getFieldInputName`, `resolveInputNameScope`, `isAssocArray`. These stay on `FormRenderer` by design.
- Don't migrate the rendering helpers (`renderFormField`, `renderFieldsetStub`, `renderFieldLabel`, `renderPrimitive`, `resolveFieldTemplate`, `hasFieldTemplate`, `getFieldTemplateByElement`). Template-binding stays on the block.
- Don't implement ADR-0002's auto-tab-discovery. It's adjacent work that lands after this migration completes.

## When you finish a slice

1. Update the PRD's Comments section with what shipped, what's deferred, what surprised you.
2. Smoke-test all four URLs above.
3. Mark the relevant queued task complete (`#9a` / `#9b` / `#9d`).
4. Hand back to the human for review before starting the next slice — don't chain slices unsupervised.

Begin with Slice A. Read the PRD, then start with the file reads needed to see the current shape of `FormRenderer` and `ComponentResolver`. Don't write code until you've sketched the two-pass design's interface in plain English in your first response.
