# Scripts: shared helpers and events

This page is for third-party developers who want their module's scripts to work with the admin's own scripts without patching them. It covers the shared helpers in `window.hyvaAdminUtils`, the custom DOM events you can listen for or dispatch, and the other `window.hyvaAdmin*` script APIs.

Hyvä Admin is in alpha, so [extension points can still change](../README.md#alpha-status). Events not listed on this page are internal and may change without notice.

## Load your script

Add your script to the head of a `hyva_*.xml` layout, deferred:

```xml
<head>
    <script src="Vendor_Module::js/row-flags.js" defer="defer"/>
</head>
```

Admin scripts are plain files: an IIFE each, no bundler and no inline scripts, so they work under a strict Content Security Policy. Write yours the same way. Put data your script needs in data attributes and read it with `json()`.

### What loads when

- In the head, not deferred: `utils.js` (`window.hyvaAdminUtils`) and `appearance.js`, so every later script can use them.
- Deferred, on every page: the shell's scripts (navigation, menus, tooltips, toasts, motion, notifications) and the small loaders below.
- Deferred, from the page's `hyva_*.xml` layout: each page's own scripts (a grid's, an editor's).
- When the page first needs them: the scripts in [Loaded on demand](#loaded-on-demand), and the shortcuts dialog, the Appearance dialog, the quick search palette and the store view switcher, which load on first use. Their globals (such as `hyvaAdminShortcuts`) are there on every page; queue a callback with `push` if your script may run first.

### Loaded on demand

`Hyva_AdminCompatibility::js/on-demand.js` loads a script once the page has an element for it, now or later (added, or shown by removing its `hidden` attribute), so pages that have none skip it. A script the page already has a `<script src>` tag for is left to that tag:

| Selector | Script |
| --- | --- |
| `input[type="file"][data-file-field]` | `file-field.js` |
| `[data-sortable-list]` | `sortable-list.js` |
| `input[type="date"]` | `ui-date-picker.js` |
| `input[type="color"], input[data-colour-field]` | `ui-colour-field.js` |
| `[data-product-configurations]:not([data-product-dormant] *)` | the eleven `product-configurable-*` and `product-configurations-*` scripts, in order: on a configurable product at once, on a simple or virtual one when Add variants wakes the section |
| `[data-inline-widget] [data-widget-entity]` | `widget-entity.js`, once the Insert Widget dialog shows a widget with an entity chooser |
| `[data-inline-widget] [data-catalog-rule-conditions]` | `catalog-price-rule.js`, once the Insert Widget dialog shows a widget with conditions |

The `hyva_admin_category_selector` handle loads `category-selector-loader.js`, which sets `window.hyvaAdminCategorySelector` at once and loads `category-selector.js` when the page has a `[data-category-selector-field]` control, or on the first `open()`, `lookup()`, `attach()`, `mount()` or `hyva:admin-category-selector:mount`. Until then `open()` and `lookup()` wait for it, `attach()` and `mount()` run once it has loaded (so `attach()` returns nothing), `close()` does nothing and `isOpen` is `false`. `hyva:admin-category-selector:ready` still fires when `category-selector.js` has run.

To load your own script this way, add an item to the `hyva.admin.on-demand` block (or a block of your own with the `Hyva_AdminCompatibility::on-demand-scripts.phtml` template) in a `hyva_*.xml` layout. The files of one item run in the order listed:

```xml
<referenceBlock name="hyva.admin.on-demand">
    <arguments>
        <argument name="scripts" xsi:type="array">
            <item name="vendor-map" xsi:type="array">
                <item name="selector" xsi:type="string">[data-vendor-map]</item>
                <item name="files" xsi:type="array">
                    <item name="0" xsi:type="string">Vendor_Module::js/map.js</item>
                </item>
            </item>
        </argument>
    </arguments>
</referenceBlock>
```

A script loaded on demand runs after the page has loaded, so it enhances what is there when it starts and watches for more (a `MutationObserver`) rather than waiting for `DOMContentLoaded`.

## Shared helpers

`Hyva_AdminShell::js/utils.js` defines `window.hyvaAdminUtils`, a frozen object of small helpers. The shell layout (`Hyva_AdminShell::layout/hyva_admin_shell.xml`) loads it first in the head (the `head.critical` block, ahead of every stylesheet) without `defer`, before the page's own scripts, so a deferred script can use it at once (being first also lets it settle a page transition the browser skips while a slow page loads, which is not an error):

```js
const { json, post, announce, fill } = window.hyvaAdminUtils;
```

### json(element, name, fallback = null)

Returns the value of a data attribute parsed as JSON. `name` is a dataset key (`pickerLabels`) or a full attribute name (`data-picker-labels`; any name with a hyphen is read as an attribute). A missing element, a missing attribute or an empty value returns `fallback`. Unreadable JSON returns `fallback` and logs a console warning that names the attribute and the element, once per element.

```js
const labels = json(root, 'pickerLabels', {});
```

### parse(text, fallback = null, source = 'JSON')

Returns JSON text (a response body, stored text) as a value. Text that is not a string, or is blank, returns `fallback`. Unreadable text returns `fallback` and logs a console warning that includes `source`.

```js
const saved = parse(localStorage.getItem('vendor-state'), {}, 'saved state');
```

### formKey(context = null)

Returns the form key as a string. It looks in this order: the `form_key` field of `context` (a form, a control's form, or the form around an element), then `window.FORM_KEY`, then the first `input[name="form_key"]` on the page. It returns `''` when it finds none.

```js
const key = formKey(button);
```

### post(url, data = {}, options = {})

Sends a POST request the way Magento's AJAX controllers expect, and returns a promise of the parsed JSON body (`null` for an empty or unreadable body). Use it, and `get()`, rather than `fetch()`: they keep the admin's rules for requests.

- `data` is a plain object, `URLSearchParams` or `FormData`. Object entries that are `undefined` or `null` are left out.
- It adds `form_key` (from `formKey(options.form)`) and, unless `options.ajax` is `false`, `isAjax=true`, when `data` has none.
- It refuses, before sending, a URL on another origin. It sends same-origin credentials, follows no redirect (a redirect, such as to the login page, rejects), and gives up after `options.timeout` milliseconds (30000; `0` for none, as for an upload). Pass `options.signal` to abort.
- It sends `X-Requested-With: XMLHttpRequest` (unless `options.ajax` is `false`) and, for JSON, `Accept: application/json`, plus `options.headers`.
- `options.as` chooses the result: `'json'` (the default), `'text'` (an HTML fragment) or `'response'` (the `Response` itself, unread, for its status or headers; it does not reject on a status).
- For JSON it rejects with an `Error` when the response is not OK or the body has `error: true`. The message is the body's `message`, else the HTTP status text or code. `error.response` holds the response and `error.body` the parsed body. Where `error: true` is an answer your script shows (a refused validation), read it from `error.body`.

```js
const result = await post(url, { id: 4 });
const html = await post(url, form, { as: 'text', ajax: false });
```

### get(url, params = null, options = {})

Sends a GET request with the same rules and options as `post()`, adding `params` (an object or `URLSearchParams`) to the query string. It is never served from the browser cache.

```js
const rows = await get(searchUrl, { q: term }, { signal });
```

### announce(message, { assertive = false } = {})

Reads a message to screen reader users through one visually hidden live region for the page. It is polite by default; `assertive: true` interrupts. Announcing the same text twice reads it twice. Returns nothing.

```js
announce(fill(labels.added, name));
```

### place(panel, anchor, options = {})

Positions a fixed-position panel (a popover or menu) beside `anchor` (an element or a `DOMRect`), inside the viewport. It sets the panel's `left` and `top` and returns nothing. The panel goes below the anchor, or above it when it does not fit below.

| Option | Default | Effect |
| --- | --- | --- |
| `gap` | `6` | Pixels between anchor and panel. |
| `margin` | `8` | Pixels kept clear of the viewport edges. |
| `align` | `'start'` | `'start'` lines the panel up with the anchor's start edge, `'end'` with its end edge. |
| `rtl` | from the anchor | Right-to-left. Read from the anchor's computed `direction` when the anchor is an element. |
| `fallback` | `'below'` | When the panel fits neither below nor above: `'below'` keeps it below, clamped to the viewport; `'top'` pins it to the top margin. |

```js
place(panel, button, { gap: 4, align: 'end' });
```

### Popover placement

A popover must never paint before it is placed. `showPopover()` (or a `popovertarget` click) shows the panel at once, but its `toggle` event comes in a later task, after the browser may already have painted the panel at its last spot or at the corner a fixed `inset-auto` panel falls back to. So do not place a popover in its `toggle` event alone: give it a placer.

- `placeOnOpen(target, place)`: `target` is a popover element or a selector. From `beforetoggle` the panel is see-through (opacity 0, focus still works); `place(panel)` runs in the next animation frame, before the first paint, and again whenever the panel's size changes while open (content that arrives later), then the panel shows. A popover already open when its placer arrives is placed at once.
- `awaitPlacer(selector)`: for a placer that comes with an on-demand script (the store view switcher's loader calls it). Such popovers stay see-through until the placer arrives (at most a second).

Popovers without a placer that a script still places (they have a `left` or `top` of their own, or no inset at all) show once they moved, or in the first frame after their `toggle` event. Popovers the stylesheet places (dialogs, drawers, toasts) are left alone.

```js
utils.placeOnOpen(panel, () => utils.place(panel, field));
```

### follow(update)

Calls `update` while the page scrolls (any scroller) or resizes, at most once a frame. Returns a function that stops it. Call that function when the panel closes.

```js
const stop = follow(() => place(panel, button));
```

### debounce(fn, wait = 200)

Returns a function that calls `fn` once `wait` milliseconds have passed without another call.

```js
input.addEventListener('input', debounce(search, 300));
```

### throttle(fn, wait = 0)

Returns a function that calls `fn` at most once per `wait` milliseconds, or once per animation frame when `wait` is `0`. Calls made while one is pending are dropped.

```js
window.addEventListener('resize', throttle(measure));
```

### element(tag, className = '', text = undefined)

Returns a new element. It sets the class attribute when `className` is not empty, and the text when `text` is not `undefined`, `null` or `''`.

```js
const note = element('p', 'text-sm text-muted', labels.empty);
```

### styled(tag, style, text = undefined)

Returns a new element whose classes are the named style `style`, read from `window.hyvaAdminStyles`. The page must print that style name, or the element gets no classes and the console warns once. Add the names your script uses to the `names` argument of the `hyva.admin.style.classes` block in your layout. See [In scripts](theme-styles.md#in-scripts).

```js
const help = styled('p', 'control.help', labels.hint);
```

### fill(text, ...values)

Returns `text` with its `%1`, `%2`… placeholders filled in. Every occurrence of a placeholder is replaced. A `$` in a value stays as it is; it is not read as a replacement pattern.

```js
fill('%1 of %2 saved', 3, 5); // "3 of 5 saved"
```

### formatNumber(value, options = {})

Returns a number formatted in the page's locale (the `lang` of `<html>`), with `Intl.NumberFormat` options.

```js
formatNumber(0.25, { style: 'percent' });
```

### formatSize(bytes)

Returns a file size in the page's locale, in binary multiples as Magento's limits are: bytes, kilobytes, megabytes or gigabytes. Bytes and kilobytes have no decimals; larger units have at most one.

```js
formatSize(2516582); // "2.4 MB" in English
```

### loadScript(src, isReady = null)

Loads a script once and returns a promise that resolves when it has run. Scripts asked for together download at once and run in the order they were asked for. A second call for the same URL returns the same promise; after a failure the next call tries again. With `isReady` (a function), it rejects when the script loaded but `isReady()` is still false. Use it to load a script on first use; see also [Loaded on demand](#loaded-on-demand).

```js
await loadScript(dialog.dataset.script, () => Boolean(window.vendorDialog));
```

### importModule(path, base)

Imports an ES module from `path` resolved against `base` (`import.meta.url`, or a classic script's own `src`), and refuses a module on another origin.

```js
const { openEditor } = await importModule(root.dataset.editorModule, import.meta.url);
```

### reducedMotion()

Returns `true` when motion should be reduced: the admin's Appearance setting when it is Reduced or Full, else the system's `prefers-reduced-motion`. Check it before an animation or a smooth scroll; a check of the media query alone ignores the admin's choice.

```js
element.scrollIntoView({ behavior: reducedMotion() ? 'instant' : 'smooth' });
```

### setText(element, value)

Puts `value` in `element` as its only text by rewriting the text node already there. Use it for text that changes as the admin works (counts, summaries, status lines): assigning `textContent` swaps the node, and each added or removed node makes the browser recheck the `:has()` rules on every ancestor.

```js
setText(form.querySelector('[data-vendor-count]'), String(rows.length));
```

### setStatus(element, message, error = false)

Shows `message` in a status line: the text in red for an error, muted otherwise.

```js
setStatus(form.querySelector('[data-vendor-status]'), labels.saved);
```

### treeKey(event, item, tree)

Gives a tree the arrow keys of a WAI-ARIA tree view, for a `keydown` on `item` (a treeitem): Up and Down move to the visible items before and after, Home and End to the first and last, Right opens a closed item or moves into an open one, Left closes an open item or moves to its parent. In a right-to-left tree Left and Right swap. `tree` describes the tree: `items()` (its visible items in order), `isOpen(item)` (`true`, `false`, or `null` for an item without children), `setOpen(item, open)`, `firstChild(item)`, `parent(item)` and `focus(item)`. It returns `true` when it handled the key (and called `preventDefault()`), so your handler goes on to its own keys (Enter, Space, typing) only when it returns `false`.

```js
tree.addEventListener('keydown', event => {
    const item = event.target.closest('[role="treeitem"]');
    if (item && !treeKey(event, item, shape)) handleOwnKeys(event, item);
});
```

### webUrl(value, base = location.href)

Returns `value` (a string or a `URL`) as a `URL` resolved against `base`, when it is an `http:` or `https:` address without a user name or password. Anything else returns `null`. Check an address that comes from data before you use it as an image source or a link.

```js
const url = webUrl(row.thumbnail);
if (url) image.src = url.href;
```

### Menus

`Hyva_AdminShell::js/menus.js`, on every page, runs every popover menu, so a menu needs no script of its own. Put `popover="auto"`, `role="menu"` and `data-menu` on the panel, right after its trigger button, which has `data-menu-trigger`, `popovertarget`, `aria-haspopup="menu"` and `aria-expanded="false"` (`data-grid-actions-menu` and `data-grid-actions-trigger` work too). The menu then opens beside its trigger inside the viewport and follows it while the page scrolls; the trigger's `aria-expanded` follows it; the first item takes the focus (the last when Arrow Up opened it); the arrow keys move and wrap, Home and End jump, a letter jumps to the next item starting with it; Tab closes it and returns the focus to the trigger; Escape closes it. A trigger in a table row opens its menu over its own row, and a right-click on a grid row (a long press on touch screens) opens that row's menu (`grid-actions.js`). `data-menu-align="start"` lines the menu up with its trigger's start edge.

A menu your script opens itself (a context menu on right-click) uses `window.hyvaAdminMenus`: `openAt(menu, x, y, details)` shows it at a point with its first item focused and closes it on a press outside, Escape, Tab or a resize (also on a scroll outside it with `details.closeOnScroll`); `current()` returns the open menu's `details` with `menu`, and `close(restoreFocus)` closes it. `navigate(event, menu)` gives any `role="menu"` element the menu keys, `items(menu)` lists its usable items, and `place(menu, anchor)` places a fixed menu beside its trigger.

### Slim header

An editor whose header should leave a slim bar at the top once it scrolls away needs no script of its own: mark the editor `data-slim-header`, the header to watch `data-slim-watch`, the two places for the actions `data-slim-slot="header"` and `data-slim-slot="slim"`, and the actions `data-slim-actions`. `Hyva_AdminCompatibility::js/slim-header.js` sets `data-product-slim` on the editor while the bar shows and moves the actions between the slots, never while one of their menus or dialogs is open. After you replace the header, dispatch `hyva:admin-slim-header:refresh` on the editor.

### Section index

A record editor's "On this page" index and its field search need no script of their own: put `data-section-index` on the editor's root with a JSON object of selectors (`form`, `section`, `title`, `nav`, `link`, and optionally cards, the search, a folded picker for narrow pages and the other options listed at the top of `Hyva_AdminCompatibility::js/section-index.js`). `section-index.js` is loaded by the `hyva_admin_record_editor` layout handle. `editor/sections.phtml` prints a ready-made index beside a long form whose sections carry `data-editor-find-section`. What the search hides gets the class `ha-find-miss`.

### Leaving with unsaved changes

`Hyva_AdminCompatibility::js/leave-guard.js`, on every page, asks before a page with unsaved changes is left. A page has unsaved changes while one of these is on it: a save bar `[data-editor-toolbar]` with `data-dirty` (`editor-savebar.js` keeps it in step with `data-dirty-source`), any element with `data-leave-guard` and `data-dirty`, or Configuration's framed section with `data-config-dirty`. Set and remove `data-dirty` on your editor's element; add a recovered draft's `data-dirty` on the server. When that draft stays stored after the page is left (it would show again on the next visit, or on Back), also print `data-leave-discard="<address>"` on the same element, with the address that drops it (the form's Reset). Print it only while the page shows such a draft.

A plain click on a link that takes the tab to another admin page opens the shared "Leave with unsaved changes?" dialog (`hyva.admin.leave-dialog` in `hyva_admin_shell.xml`). Keyboard activation and a script's `link.click()` count as clicks. A link your own click handler took over (`preventDefault()`) is left alone. The dialog offers three choices:

- **Stay**, Escape or × keeps the page and puts focus back.
- **Discard** goes, and the next page shows "Changes discarded". When a dirty element has `data-leave-discard`, the guard requests that address first (a same-origin GET with the session's cookies, given up after four seconds), so the draft is gone when the record is opened again.
- **Save** clicks the page's Save, so your validation and double-submit protection run as for any save. The page that comes back goes on to the link only when the save held: it loaded normally within two minutes, from the page that saved, without an error or warning message among the save's own messages (`.ha-page-messages .message-error`, `.message-warning`; the attention panel's standing notices do not count) and without unsaved changes. Its success message goes along as a toast. A refused save stays where it landed, with its error. The guard stops waiting for the save on an `invalid` event, on a click or key press outside a dialog, and after 30 seconds. Once the save has gone, the next click or key press on the same page (a submission that turned into a download) drops the note too.

Save is offered only when one click saves everything unsaved on the page. By default that is the first shown `[data-admin-save]`. The dirty element can name another with `data-leave-save="<selector>"`, or none with `data-leave-save="none"`; keep the value current when the page has several forms (the customer editor names the one tab form with changes, and says `none` while two have changes). Save is left out when the control is hidden (a Save in a closed tab could not show its errors), `disabled`, `aria-disabled="true"` or inside `[aria-busy="true"]`; when dirty elements of different editors are on the page at once (one is not inside the other), or they name different Saves; and when the control posts another form than the one a dirty element is or sits in. Without Save the dialog asks to save on the page first or discard; with no dirty element, or when the script asked with `save: false`, it says only that the changes have not been saved. `data-leave-subject` on the dirty element names what is unsaved ("Your changes to General have not been saved."). Without it the dialog says "Your changes have not been saved."

The browser's own prompt stays for reload, back and forward, closing the tab, and links that open elsewhere: a new tab or window (`target`, Ctrl, ⌘, Shift or Alt), a download, another site, or a fragment of the same page. A link that posts (`a[data-post]`) is left to `data-post.js`: its own confirmation, then the browser's prompt. A form submission, a link with `data-discard-changes` (Discard, Reset, a form's Delete) and `hyva:admin-editor:leave` let the page go without asking. A link with its own question (`data-admin-confirm`, Magento's "Run Now") opens the dialog once that question is accepted.

A script that leaves another way (a store view select) uses `window.hyvaAdminLeaveGuard`. `dirty()` tells whether the page has unsaved changes. `ask(url, { from, toast, save })` opens the dialog for `url` whether or not it is dirty, so check `dirty()` first. `from` gets the focus back on Stay (default: the focused element), and `toast` replaces "Changes discarded" on the next page. Pass `save: false` to leave Save out when saving would not take the person where they asked: a switch on a record not created yet (a new product's attribute set or store view, a new category's store view) would create it and then open a blank form. Put your control back to its saved value before you ask: the dialog goes on to `url` itself.

```js
select.addEventListener('change', () => {
    const guard = window.hyvaAdminLeaveGuard;
    if (guard?.dirty()) {
        const url = select.value;
        select.value = initial;
        guard.ask(url);
        return;
    }
    document.dispatchEvent(new Event('hyva:admin-editor:leave'));
    location.assign(select.value);
});
```

### Class names in scripts

A script that builds markup reads class names from `window.hyvaAdminStyles` (`Hyva_AdminShell::js/style-classes.js`), rather than hard-coding classes. It has `get(name, fallback)`, `has(name)`, `button(size, variant, icon, fallback)` and `from(element, attribute)`. The page prints only the names listed in the `names` argument of the `hyva.admin.style.classes` block, so add yours there. See [Change the admin's look with layout XML](theme-styles.md#in-scripts).

## Events

Each table lists the element an event is dispatched on, whether it bubbles or is cancelable, and its `detail`. "Listen" events tell your script that something happened. "Dispatch" events make a component act; dispatch them yourself with the same target and options.

When a listener is on `document`, dispatch with `bubbles: true` or it will not arrive.

### Grid

A grid's root element is `[data-admin-grid]`. Its rows are `[data-grid-row]`. Its `data-grid-id` is the grid block's layout name, with every character other than letters, digits, `_` and `-` replaced by `-`.

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva:admin-grid:before-refresh` | Listen | Grid root | Bubbles, cancelable | `href`, `followHistory` |
| `hyva:admin-grid:updated` | Listen | New grid root | Bubbles | `href`, `previous`, `replace`, `searchSent` after a refresh; `{}` after a mount |
| `hyva:admin-grid:control-replaced` | Listen | Grid root | Bubbles | `previous`, `control` |
| `hyva:admin-grid:inline-edit-rows` | Listen | Grid root | Bubbles | `rows`, `remove` |
| `hyva:admin-grid:refresh` | Dispatch | Grid root | Bubbles | `href` (optional), `replace` (optional) |
| `hyva:admin-grid:mount` | Dispatch | Grid root, or an element inside it | Bubbles | None |

- **before-refresh** fires before the grid fetches new rows. Call `preventDefault()` to stop the refresh.
- **updated** fires after the grid replaced its root with fresh markup. `event.target` is the new root. `detail.previous` is the old root, no longer in the page. `detail.searchSent` is what the search box held when the request left (undefined without a search box); the grid keeps only text typed after that. The grid does not fire it for its first render, so handle grids already on the page when your script runs.
- **control-replaced** fires when an action's option control is swapped for a new one.
- **inline-edit-rows** fires when rows open for inline editing (`remove: false`) and when they close (`remove: true`). `rows` holds the row elements.
- **refresh** reloads the grid. The event's target must be the grid root itself. `href` must be a URL of the grid's own endpoint. Without `href` the grid reloads its current state (`data-grid-state-url`). `replace: true` replaces the history entry instead of adding one.
- **mount** binds a grid added to the page after load. A grid that is already bound is left alone. After binding, the grid fires `hyva:admin-grid:updated` with an empty `detail`.

```js
grid.dispatchEvent(new CustomEvent('hyva:admin-grid:refresh', { bubbles: true }));
```

### Picker and selectors

The option picker enhances `select[data-config-picker]` elements inside a picker root, `[data-picker-labels][data-picker-classes]`. A grid root is also a picker root. When your script adds or removes such selects, tell the picker.

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva:admin-picker:mounted` | Dispatch | Container of new markup | Bubbles | None |
| `hyva:admin-picker:unmounting` | Dispatch | Container about to be removed | Bubbles | None |
| `hyva-admin-config-rows-changed` | Dispatch | A row inside the picker root | Bubbles | `row`, `remove` |
| `hyva-admin-config-control-replaced` | Dispatch | The new control | Bubbles | `previous`, `control` |
| `hyva:admin-category-selector:mount` | Dispatch | Container of new markup | Bubbles | None |
| `hyva:admin-category-selector:change` | Listen | The control | Bubbles | `ids`, `categories` |
| `hyva:admin-category-selector:ready` | Listen | `document` | No | None |
| `hyva-admin:scope-select` | Listen | `[data-scope-switcher]` | Bubbles, cancelable | `value`, `type`, `label` |
| `hyva:admin-sortable:mount` | Dispatch | Container of new markup | Bubbles | None |
| `hyva:admin-sortable:moved` | Listen | `[data-sortable-list]` | Bubbles | `item`, `from`, `to` |
| `hyva:admin-table:mounted` | Dispatch | Container of new markup | Bubbles | None |

- **picker:mounted** enhances the picker selects and choice cards inside the target. **picker:unmounting** releases the selects inside it; dispatch it before you remove or replace the markup. A picker select may sit in a modal `<dialog>`: its list then opens inside that dialog, because the rest of the page is inert while the dialog is open.
- **config-rows-changed** enhances the picker selects in `row`, or releases them when `remove` is `true`. The picker listens on the page's first picker root, so dispatch from an element inside it.
- **config-control-replaced** moves the picker from `previous` to `control` after you replace one select with another. The target must be inside a picker root.
- **category-selector:mount** attaches the category selector to every `[data-category-selector-field]` control inside the target, and to the target itself when it is one.
- **category-selector:change** fires after the control's own `input` and `change` events. `ids` is the list of chosen IDs and `categories` the chosen categories.
- **category-selector:ready** fires once `category-selector.js` has run. `window.hyvaAdminCategorySelector` is there before it, on every page with the handle, and loads the selector on first use ([Loaded on demand](#loaded-on-demand)).
- **scope-select** fires when the admin picks a scope in the store view switcher. `preventDefault()` keeps the current scope.
- **sortable:mount** makes every `[data-sortable-list]` inside the target sortable. **sortable:moved** fires after a row moved, and after `input` and `change` on the row's `[data-sortable-order]` field (or the list). `from` and `to` are indexes.
- **table:mounted** binds the `[data-pager]` controls inside the target. No admin script dispatches it today; dispatch it after you insert a paged table.

### Product page

The product form is `[data-product-form]`.

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva:admin-product:prepare-save` | Listen | Product form | No | `waitUntil(promise)` |
| `hyva:admin-product:fields-inserted` | Listen | Product form | Bubbles | `fields` |
| `hyva:admin-product-attribute:mounted` | Listen | `form#hyva-admin-product-attribute` | Bubbles | None |
| `hyva:admin-product-attribute:unmounting` | Listen | `form#hyva-admin-product-attribute` | Bubbles | None |
| `hyva:admin-product-attribute:saved` | Listen | `form#hyva-admin-product-attribute` | Bubbles | `code` |
| `hyva:admin-editor-row:takeover` | Dispatch | `[data-product-page-builder]` | No | `active` |

- **prepare-save** fires when the admin saves. Pass a promise to `waitUntil()` and the save waits for it. If it rejects, the save stops and the form shows the error's `message`. Listen on the form itself; the event does not bubble.
- **fields-inserted** fires after the form inserted fields, after an attribute set change or when attributes are added. `fields` holds the inserted elements.
- **product-attribute:mounted** and **unmounting** fire when the new-attribute form in the attributes dialog is added and before it is removed. **saved** fires after that form saved, with the attribute code.
- **editor-row:takeover** folds Page Builder's row when `active` is `true` and unfolds it when `false`. See [Editor row](ui-components.md#editor-row).

### Category page

The category form is `[data-category-form]`.

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva:admin-category:prepare-save` | Listen | Category form | No | `waitUntil(promise)` |
| `hyva:ui-tree:refresh` | Dispatch | `document` | No | None |

- **prepare-save** works as on the product page. A rejected promise stops the save and shows its `message`.
- **ui-tree:refresh** sets up every `ul[role="tree"][data-ui-tree]` on the page that is not set up yet. Dispatch it after you insert a tree.

### Order and sales

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva:admin-order:toolbar-updated` | Listen | The new order toolbar | Bubbles | None |
| `hyva:admin-sales-draft-preview` | Listen | `[data-sales-draft]` form | No | The preview data |

- **toolbar-updated** fires after the order view replaced its toolbar and sidebar with fresh markup. The old parts get `hyva:admin-picker:unmounting` and the new ones `hyva:admin-picker:mounted` first.
- **sales-draft-preview** fires after an invoice, shipment or credit memo draft loaded a new preview. `detail` is the preview data, including `totals`, `adjustments`, `controls` and `canSubmit`. Listen on the form itself.

### Media gallery

The Media Gallery page's root is `[data-media-gallery]`. It is also a grid root, so the grid events apply to it.

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva:media-gallery:opened` | Listen | Gallery root | Bubbles | `id`, `asset`, `dialog`, `signal`, `setError`, `markDirty` |
| `hyva:media-gallery:menu-action` | Listen | Gallery root | Bubbles | `action`, `id`, `ids`, `folder`, `trigger` |
| `hyva:media-gallery:delete` | Dispatch | Gallery root | Bubbles | `assetId`, `ids`, `path`, `trigger`, `refreshOnCancel` |
| `hyva:media-gallery:action-complete` | Dispatch | Gallery root | Bubbles | `ids`, `message` |
| `hyva:media-gallery:notice` | Dispatch | Gallery root | No | `message`, `error` |

- **opened** fires when the asset details dialog has loaded an asset. `signal` aborts when the dialog closes. Call `setError(text)` to show an error, and `markDirty()` so the gallery refreshes when the dialog closes.
- **menu-action** fires for a card menu action the gallery does not handle itself. `action` is the action name.
- **delete** opens the delete confirmation for `assetId`. The target must be the gallery root.
- **action-complete** removes `ids` from the selection, shows `message` and refreshes the gallery. Dispatch it when your own action has finished.
- **notice** shows `message` in the gallery's notice area, as an error when `error` is `true`.

A selection action button with `data-gallery-event="<name>"` dispatches that event on the gallery root, bubbling, with `{ ids, trigger }`. A button in the details dialog with `data-details-action-event="<name>"` dispatches that event instead of `hyva:media-gallery:delete`, with the same `detail`.

The shared media picker dispatches `hyva:media-picker:open`, `close`, `folder`, `view`, `selection`, `preview`, `choose` and `render-item` on its dialog. They do not bubble, and `detail.picker` is the picker's extension API. See [Media picker extensions](media-picker.md#media-picker-extensions) for each event's `detail`.

### Shell and settings

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva-admin-appearance-change` | Listen | `window` | No | None |
| `hyva:stock-thresholds` | Listen | `document` | No | `low`, `high` |
| `hyva-admin-user-settings-change` | Listen | `window` | No | `code`, `value`, `source` |
| `hyva-admin-shortcuts-change` | Listen | `window` | No | `source` |
| `hyva-admin-styles-ready` | Listen | `window` | No | `href` |
| `hyva-admin:composer-submit` | Listen | `[data-admin-composer]` | Bubbles, cancelable | `text`, `url` |
| `hyva-admin:quick-search-open` | Dispatch | `document` | Cancelable | `term` |

- **appearance-change** fires after Appearance settings were applied to the page.
- **stock-thresholds** fires when the admin changed the low and high stock levels in Appearance.
- **user-settings-change** fires when a user setting changed. `source` is `'local'`, `'server'` or `'storage'` (another tab). `hyvaAdminUserSettings.onChange(code, callback)` is the simpler way to follow one setting.
- **shortcuts-change** fires when the shortcut registry changed. `source` is `'define'`, `'local'` or `'settings'`.
- **styles-ready** fires when the page swapped in a newly built admin stylesheet. `href` is its URL. The page also fires `resize` just before, so scripts can measure again.
- **composer-submit** fires when the admin sends text from the composer. Call `preventDefault()` to handle the text yourself. Otherwise Quick Search opens with it.
- **quick-search-open** opens Quick Search with `term` typed in. Quick Search calls `preventDefault()`, so `dispatchEvent()` returns `false` when it opened.

A keyboard shortcut whose action is `event:<name>` dispatches `<name>` on `document`, cancelable, with `detail` `{ id, event }`. Call `preventDefault()` to mark the key as handled. See [Keyboard shortcuts](../src/AdminShell/README.md#keyboard-shortcuts).

### Editors and session

| Event | Use | Target | Bubbles / cancelable | `detail` |
| --- | --- | --- | --- | --- |
| `hyva:admin-cms:prepare-save` | Listen | `[data-cms-form]` | No | `duplicate`, `waitUntil(promise)` |
| `hyva:admin-customer-section:mounted` | Listen | The section panel | Bubbles | None |
| `hyva:admin-editor:leave` | Dispatch | `document` | No | None |
| `hyva:admin-leave:ask` | Listen | `document` | No | `url` |
| `hyva:admin-session:before-login` | Listen | `document` | No | `waitUntil(promise)` |
| `hyva:admin-session:ended` | Listen | `document` | No | None |

- **cms-form prepare-save** works as on the product page. `duplicate` is `true` when the submit button's value is `duplicate`.
- **customer-section:mounted** fires when a customer edit section has loaded on demand.
- **editor:leave** tells the unsaved-changes guard that your script has already asked or saved, so the page can leave without asking. Dispatch it just before you navigate. After Save in the leave dialog it also counts as the save going out, like a submitted form (for a script that submits with `form.submit()`).
- **leave:ask** fires just before the leave dialog opens, for `url`. Close a popover of your own that the link sat in.
- **session:before-login** fires when the admin follows Go to Login after the session ended. Pass a promise to `waitUntil()` and the login page opens once every promise resolves. If one rejects, the page stays and the login link opens in a new tab instead.
- **session:ended** fires when the admin session has ended.

## Script APIs

These globals are part of what you can rely on. Each lists the keys of the object it holds.

| Global | Keys | More |
| --- | --- | --- |
| `hyvaAdminUtils` | `json`, `parse`, `formKey`, `post`, `get`, `announce`, `place`, `follow`, `debounce`, `throttle`, `element`, `styled`, `fill`, `formatNumber`, `formatSize`, `webUrl`, `loadScript`, `importModule`, `reducedMotion`, `setStatus`, `treeKey` | [Shared helpers](#shared-helpers) |
| `hyvaAdminMenus` | `items`, `navigate`, `place`, `openAt`, `close`, `current` | [Menus](#menus) |
| `hyvaAdminStyles` | `get`, `has`, `button`, `from` | [In scripts](theme-styles.md#in-scripts) |
| `hyvaAdminLeaveGuard` | `dirty`, `ask` | [Leaving with unsaved changes](#leaving-with-unsaved-changes) |
| `hyvaAdminToasts` | `show(text)` for a success toast, `change(options)` for a reversible change with Undo | |
| `hyvaAdminMotion` | `reduced`, `enter`, `leave`, `settle`: enter and leave motion that respects reduced motion | |
| `hyvaAdminAppearance` | `define`, `get`, `set`, `defaultOf`, `scheme`, `activeScheme`, `navigation`, `stock`, `compatibilityStyles`, `palette`, `palettes`, `customAccent`, `reducedMotion`, `contrast`, `readableInk`, `getColour`, `isColour`, `setScheme`, `setNavigation`, `setCompatibilityStyles`, `setColour`, `setPalette`, `setStock`, `reset` | [Adding to Appearance](../src/AdminShell/README.md#adding-to-appearance) |
| `hyvaAdminUserSettings` | `has`, `get`, `load`, `set`, `merge`, `delete`, `flush`, `onChange`, `mergePatch`, `push` | [Admin user settings](../src/AdminShell/README.md#admin-user-settings) |
| `hyvaAdminShortcuts` | `mac`, `define`, `on`, `get`, `list`, `groups`, `bindings`, `activeBindings`, `defaults`, `isOverridden`, `set`, `reset`, `resetAll`, `update`, `check`, `singleKeys`, `setSingleKeys`, `version`, `isSingleKey`, `normalise`, `resolve`, `comboFromEvent`, `caps`, `text`, `spoken`, `aria`, `label`, `syncHints`, `push` | [Keyboard shortcuts](../src/AdminShell/README.md#keyboard-shortcuts) |
| `hyvaAdminProductSelector` | `open`, `listingSource`, `close`, `isOpen` | [Open the product selector](form-extensions.md#open-the-product-selector) |
| `hyvaAdminManageProducts` | `open`, `close`, `isOpen` | [Manage products](ui-components.md#manage-products) |
| `hyvaAdminAddProductField` | `create` | [Related list and Add field](ui-components.md#related-list-and-add-field) |
| `hyvaAdminCategorySelector` | `open`, `attach`, `lookup`, `mount`, `close`, `isOpen` | [Choose categories](form-extensions.md#choose-categories) |
| `hyvaAdminProductCollectionKinds` | A registry you add a kind to: `{ setup(api), list(api, collection, rows, options) }` | [Add or restyle a product collection kind](form-extensions.md#add-or-restyle-a-product-collection-kind) |

`hyvaAdminShortcuts` and `hyvaAdminUserSettings` may load after your script. Queue a callback that receives the API either way:

```js
(window.hyvaAdminShortcuts ||= []).push(shortcuts => shortcuts.on('vendor.orders.export', () => { /* … */ }));
```

## Example: add a flag to every grid row

This module script adds a short note to each grid row, on the first render and after every refresh, and announces how many rows it changed.

`view/adminhtml/layout/hyva_admin_shell.xml` loads the script on every Hyvä Admin page and prints the labels:

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <head>
        <script src="Vendor_Module::js/row-flags.js" defer="defer"/>
    </head>
    <body>
        <referenceContainer name="before.body.end">
            <block name="vendor.module.row-flags" template="Vendor_Module::row-flags.phtml"/>
        </referenceContainer>
    </body>
</page>
```

`view/adminhtml/templates/row-flags.phtml`:

```php
<?php
/** @var \Magento\Framework\Escaper $escaper */
$labels = ['flag' => __('Checked')->render(), 'updated' => __('%1 rows checked')->render()];
?>
<template id="vendor-module-row-flags"
          data-labels="<?= $escaper->escapeHtmlAttr(json_encode($labels, JSON_THROW_ON_ERROR)) ?>"></template>
```

`view/adminhtml/web/js/row-flags.js`:

```js
(() => {
    'use strict';

    const { json, announce, fill, styled } = window.hyvaAdminUtils;
    const labels = json(document.getElementById('vendor-module-row-flags'), 'labels', {});
    if (!labels.flag) return;

    function flag(grid) {
        const rows = grid.querySelectorAll('[data-grid-row]:not([data-vendor-flagged])');
        for (const row of rows) {
            row.setAttribute('data-vendor-flagged', '');
            row.firstElementChild?.append(styled('span', 'control.help', labels.flag));
        }
        return rows.length;
    }

    // Grids on the page now; the grid fires no event for its first render.
    document.querySelectorAll('[data-admin-grid]').forEach(flag);

    // event.target is the new grid root. Check event.target.dataset.gridId to act on one grid only.
    document.addEventListener('hyva:admin-grid:updated', event => {
        const count = flag(event.target);
        if (count) announce(fill(labels.updated, count));
    });
})();
```

`control.help` is printed on every page by the shell. For another style name, add it to the `names` argument of the `hyva.admin.style.classes` block in the same layout file.
