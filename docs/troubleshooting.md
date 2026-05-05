# Troubleshooting Hyvä Admin Theme Next

This page collects common issues encountered while using, customising, or developing against Hyvä Admin Theme Next, each with a specific cause and fix. Entries are written to be searchable — paste an error message into your search tool and the relevant entry should come up.

## New DI plugin not firing

**Symptom**: A plugin added to `etc/di.xml` or `etc/adminhtml/di.xml` does not execute. Debugger breakpoints inside the plugin never hit. No error in logs.

**Cause**: Magento caches the compiled plugin list at `generated/metadata/` and `generated/code/`. In developer mode, `bin/magento cache:flush` does not regenerate this metadata — it only clears `var/cache/`. The stale `plugin-list.php` files do not know about the new plugin.

**Solution**: Remove the compiled DI metadata and flush cache:

```sh
rm -rf generated/metadata generated/code
bin/magento cache:flush
```

The next request regenerates the metadata, and the new plugin is picked up.

!!! tip "Verify registration"
    Grep the compiled plugin list to confirm the plugin is registered after regeneration:

    ```sh
    grep -c "YourPluginClassName" "generated/metadata/primary|global|adminhtml|plugin-list.php"
    ```

    A non-zero count means the plugin is registered. Zero means `di.xml` is not being read — check the file path and XML syntax.

## Layout XML changes not taking effect

**Symptom**: Edit a layout XML file, reload the admin page, but the old layout still renders. `<referenceBlock>` arguments or new blocks are not applied.

**Cause**: Magento caches merged layout XML per theme + area + store + handle set. The cache is invalidated on `cache:flush` but not on file edits alone — even in developer mode.

**Solution**: Flush cache after every layout XML edit:

```sh
bin/magento cache:flush
```

If the change involves Redis or Varnish as the cache backend, `cache:flush` clears both because Magento dispatches cache invalidation to every configured backend.

## Admin page renders with no chrome (no sidebar or header)

**Symptom**: Visit an admin page, Hyvä styles load, but the sidebar menu, header, and logo are missing. The page body renders in isolation.

**Cause**: Layout generation failed silently for the admin shell. Usually a block class that throws during `__construct()` or `_prepareLayout()`, or a broken reference between `<referenceContainer>` directives.

**Solution**: Check `var/log/exception.log` for block generation errors:

```sh
tail -100 var/log/exception.log | grep -i "block\|layout"
```

Look for `Magento\Framework\Exception\LocalizedException` or `Magento\Framework\Data\Structure` errors. The stack trace names the offending block class. Common culprits:

- A UI component child throws during creation in a path not caught by `TolerantUiComponentFactory`.
- A theme layout file declares `<block>` with an explicit `name` that duplicates across the `hyva_` handle prefix (see [Layout handle duplication](#layout-handle-duplication-error)).

## Layout handle duplication error

**Symptom**: Error during admin page render: `Magento\Framework\Exception\LocalizedException: An element with a "block name" ID is already defined.`

**Cause**: The Hyvä admin theme adds `hyva_`-prefixed layout handles (see [Architecture](architecture.md)). A theme layout file that declares a child block with an explicit `name` attribute gets processed twice — once for the original handle, once for the `hyva_` clone — triggering the duplicate-ID check in `Magento\Framework\Data\Structure::renameElement`.

**Solution**: Do not give explicit `name` attributes to child blocks defined inline inside a parent block in theme layout files. The layout merge de-duplicates top-level `<referenceContainer>` and `<referenceBlock>` additions but not nested `<block>` children.

If the child block must exist, create it programmatically in PHP instead of declaring it in layout XML:

```php title="Inside a block or view model"
$childBlock = $this->getLayout()->createBlock($class);
$parentBlock->setChild('alias', $childBlock);
```

This bypasses the layout XML duplication path entirely.

## FormRenderer not picking up UI component

**Symptom**: An admin page with `<uiComponent name="*_form"/>` renders blank or shows the legacy form instead of the Hyvä-styled form.

**Cause**: Either auto-discovery is not firing (plugin not loaded — see [New DI plugin not firing](#new-di-plugin-not-firing)) or the Hyvä theme is not active for the current route.

**Solution**:

1. Verify `CurrentTheme::isHyvaAdminTheme()` returns true for the page. Set a breakpoint or add a `error_log()` statement at the top of `AutoUiComponentPlugin::beforeProcess()`.
2. Check the route is NOT in `fallbackRoutes` in [`etc/adminhtml/di.xml`](../src/admin-theme-next-module/etc/adminhtml/di.xml). If it is, remove it.
3. Flush cache after changes: `bin/magento cache:flush`.

## tab_overrides not rendering

**Symptom**: A layout XML `<referenceBlock name="customer_form">` with `tab_overrides` argument does not apply. The tab still renders as an "Unsupported" stub.

**Cause**: One of two common patterns.

**Cause A**: The layout file also declares `<referenceBlock name="customer_form" remove="true"/>`. The `remove="true"` kills the element from the scheduled structure before auto-discovery runs — the subsequent `<referenceBlock>` with arguments targets a now-nonexistent block.

**Cause B**: Cache not flushed after the layout XML edit. Layout XML is cached aggressively.

**Solution**:

```sh
# Remove the remove="true" line if present, then:
bin/magento cache:flush
```

Then verify with a breakpoint in [`FormRenderer::getTabOverrides()`](../src/admin-theme-next-module/Block/Adminhtml/Form/FormRenderer.php) — `$this->getData('tab_overrides')` should contain the expected array. If it is empty after cache flush, the referenceBlock is not being read — check XML syntax.

## Admin button throws ReferenceError: deleteConfirm is not defined

**Symptom**: Clicking a Delete, Reset Password, or Force Sign-In button in the admin throws `Uncaught ReferenceError: deleteConfirm is not defined` in the browser console. No confirmation dialog appears.

**Cause**: The legacy admin JavaScript globals shim ([`admin-legacy-compat.js`](../src/theme-admin-next/web/js/admin-legacy-compat.js)) failed to load. Normally it loads from [`Magento_Theme/templates/root.phtml`](../src/theme-admin-next/Magento_Theme/templates/root.phtml) via a plain `<script>` tag before any button `on_click` can fire.

**Solution**: Inspect the rendered HTML for `<script src=".../js/admin-legacy-compat.js">` in the `<head>`. If missing:

1. Check that the theme is Hyvä (not falling back to legacy): `Stores → Configuration → General → Design`.
2. Flush cache and redeploy static content:

    ```sh
    bin/magento cache:flush
    bin/magento setup:static-content:deploy -f
    ```

3. Check `var/log/exception.log` for template rendering errors in `Magento_Theme::root.phtml`.

## CSS not updating after hyva.config.json change

**Symptom**: Edit `hyva.config.json` to change a design token (for example a colour), rebuild, reload — the old colour still appears.

**Cause**: The token regeneration step was skipped. `hyva.config.json` drives `hyva-tokens.css`, which drives the Tailwind `@theme` layer. Just running `npm run build` uses the existing (stale) `hyva-tokens.css`.

**Solution**: Regenerate tokens, then rebuild:

```sh
cd src/theme-admin-next/web/tailwind/
npm run generate
npm run build
```

Then flush Magento cache and redeploy static content in production mode:

```sh
bin/magento cache:flush
bin/magento setup:static-content:deploy -f
```

## Fieldset not appearing in the form

**Symptom**: A fieldset declared in the UI component XML does not render in the Hyvä-themed form. Other fieldsets on the same form render normally.

**Cause**: `FormRenderer::collectFieldsets()` skips fieldsets that have no direct `<field>` children. This is intentional — an address-listing fieldset or a fieldset containing only `insertListing` components would otherwise render as an empty section.

**Solution**: Three possible fixes:

- If the fieldset is an htmlContent wrapper, hook it to a legacy block via `tab_overrides` (see [Adding and customising admin forms](forms.md)).
- If the fieldset contains an `insertListing` for a grid, it is expected to show as a "listing_stub" tab in tabbed forms. Migrate the listing per [Rendering admin grids](grids.md).
- If the fieldset should be visible but is not, verify it has `<field>` child nodes in the merged UI component XML. A fieldset containing only `<container>` children renders empty and is filtered out.

## Third-party form renders empty or malformed

**Symptom**: A third-party module's admin form renders with no fields, or with fields but no save button.

**Cause**: The form's UI component depends on custom block wiring in layout XML that Hyvä's auto-discovery does not replicate. Auto-discovery only rewrites the `<uiComponent>` element — any blocks the vendor adds via `<referenceContainer name="content">` under the same handle are independent.

**Solution**: Inspect the vendor's layout XML for the form handle (for example `grep -rn 'customer_form' vendor/<vendor>/<module>/view/adminhtml/layout/`). Look for:

- Blocks added to `content` alongside the `<uiComponent>` — these are independent and should render.
- `<referenceBlock>` directives targeting the UI component block name — these merge into the auto-discovered FormRenderer.
- DataProvider wiring in DI that the theme should not need to touch.

If fields are missing, the UI component XML probably declares fields inside a fieldset whose `<field>` children are dynamically generated. Hyvä's renderer iterates the instantiated component tree, not the raw XML, so dynamic fields should still appear. Check `var/log/debug.log` for `Hyva form component creation failed` warnings.

## cache:flush still shows old behaviour

**Symptom**: Even after `bin/magento cache:flush`, old behaviour persists — old layout, old CSS, old plugin not running.

**Cause**: Multiple caching layers in the stack. `cache:flush` clears Magento's caches but not:

- Redis (if configured as the Magento cache backend) — `cache:flush` does clear Redis for Magento caches, but not unrelated Redis databases.
- Varnish HTTP cache — sits in front of Magento and caches full-page responses.
- Browser cache — serves old CSS, JavaScript, or HTML locally.
- `generated/metadata/` and `generated/code/` (for DI plugin changes).

**Solution**: Clear the full stack:

```sh
# DI metadata
rm -rf generated/metadata generated/code

# Magento caches
bin/magento cache:flush

# Varnish (if used)
warden env exec varnish varnishadm "ban req.url ~ /"

# Static content (production mode)
bin/magento setup:static-content:deploy -f

# Browser: hard reload or open a private window
```

## Hyvä theme reverts to legacy after deployment

**Symptom**: After a deployment, admin pages load in the legacy theme even though `admin/system_admin_design/active_theme` is configured to `Hyva/theme-admin-next`.

**Cause**: Magento's design config has multiple layers. The global config points to Hyvä, but a stale admin user's per-user design preference, or a pre-compiled theme-deployment mismatch, can override it.

**Solution**:

1. Confirm global config: `Stores → Configuration → General → Design → Admin Design Theme` is `Hyvä Admin Default`.
2. Check per-user preferences: `System → All Users → <user> → Interface Locale / Design Theme`. Set to default or Hyvä.
3. Verify the theme is registered:

    ```sh
    bin/magento theme:info Hyva/theme-admin-next
    ```

4. Ensure static content is deployed:

    ```sh
    bin/magento setup:static-content:deploy -f -a adminhtml
    ```

## Related topics

- **[Architecture of Hyvä Admin Theme Next](architecture.md)** — understanding how layout observers and plugins fit together helps diagnose issues at their root.
- **[Adding and customising admin forms](forms.md)** — the normal form rendering path and its override mechanism.
- **[Legacy admin compatibility](legacy-compatibility.md)** — how fallback routes work when a page does not render through Hyvä.
- **[Customising Hyvä Admin Theme Next](customization.md)** — build commands and cache management.
