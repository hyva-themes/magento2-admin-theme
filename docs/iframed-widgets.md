# Iframed widgets

A small set of legacy admin widgets are too tightly coupled to RequireJS,
Knockout, and the legacy admin chrome for a clean port to Hyvä + Alpine. For
those widgets the strategy is to **keep the original implementation, render it
inside an iframe under the legacy theme, and bridge values back to the parent
Hyvä form** via a documented protocol.

The first widget to use this pattern was the WYSIWYG / pagebuilder editor on
the CMS Page and CMS Block forms (see `wysiwyg.phtml`). The same bridge will
be reused for the heavier product-form widgets: media gallery, configurable
variations wizard, custom options, downloadable links, and bundle items.

This page documents the **shell** that wraps the bridge so future widget
authors can add a new iframed widget by following a recipe rather than
re-inventing the protocol.

## The pieces

| Side    | File                                                              | Role                                                                    |
|---------|-------------------------------------------------------------------|-------------------------------------------------------------------------|
| Parent  | `src/theme-admin-next/Magento_Ui/templates/form/widget/iframed-widget.phtml` | Reusable shell. Emits modal + iframe + (optional) hidden input + Alpine bridge. |
| Parent  | `FormRenderer::renderIframedWidget($widgetConfig)`                | PHP entrypoint a field/primitive template calls to invoke the shell.    |
| Parent  | `src/theme-admin-next/web/js/hyva-form-serialiser.js` — `window.hyvaFormSerialiser.collectIframedWidgetDrafts(formEl, formState)` | On-submit draft collector. Runs before the parent form posts; walks every shell and copies each iframe's current draft into the parent's hidden input under the widget's `field_name`. See **Save collection** below. |
| Iframe  | A controller routed under `/hyva_admin_next/...` (or another route added to `ThemeAdminhtmlSwitcherPlugin::isEditorAction()`) that **forces the legacy theme** and renders the legacy widget. | The "editor" page loaded inside the iframe. |
| Iframe  | A small `<script>` that reads the initial value from sessionStorage, posts `hyva-editor-save` / `hyva-editor-cancel` events back to `window.parent`, AND exposes `window.hyvaGetEditorContent()` as a synchronous draft reader for the parent's on-submit collector. | Bridge inside the iframe. The canonical implementation is `view/adminhtml/templates/editor/index.phtml` in `Hyva_AdminThemeNext`. |

## The protocol

The parent and the iframe communicate through three channels:

### 1. Initial value handoff via `sessionStorage`

Same-origin sessionStorage is shared between the parent page and the iframe,
so the parent seeds the current field value under a request-scoped key
before opening the iframe.

- **Key shape**: `hyva-editor-{requestId}`
- **Value**: the field's current value as a string. For object/array fields
  the caller is responsible for serialising before passing it to the shell.

The shell mints the `requestId` on open. To prevent collisions when multiple
iframed widgets sit on the same page (e.g. a product form with both a WYSIWYG
description and a media gallery) the request id is prefixed with the
caller-supplied `request_id_namespace`:

```
requestId = `{request_id_namespace}-{Date.now()}`
```

The iframe receives the `requestId` as a `request_id` query parameter on its
URL, reads `sessionStorage.getItem('hyva-editor-' + requestId)` to load the
seed value, and removes that key once it has applied the value. The storage
key shape itself is fixed at `hyva-editor-{requestId}` for compatibility with
the existing editor implementation.

### 2. `request_id` query parameter

The shell appends `?request_id={requestId}` (or `&request_id=...` when the
`frame_url` already carries a query string) before assigning to the iframe's
`src`. The widget controller / view must echo this id back in the postMessage
payload so the parent can correlate responses to requests (today's listeners
ignore `requestId` because each widget identifies itself by `field`, but it's
part of the contract for future use).

### 3. `postMessage` events

The iframe communicates results back via `window.parent.postMessage(payload,
window.location.origin)`. Two event types are defined:

#### `hyva-editor-save`

```js
{
  type: 'hyva-editor-save',
  field: '<the widget config\'s field_name>',
  requestId: '<the request_id query param>',
  value: '<the new value as a string>'
}
```

When the parent's Alpine listener receives this event it:

1. Verifies `$event.origin === window.location.origin`.
2. Verifies `$event.data.field` matches the widget instance's `field_name`.
3. Assigns `$event.data.value` (coerced to a string) to the configured
   `model_expression` (e.g. `formState['description']`).
4. Closes the modal (`open = false`).

#### `hyva-editor-cancel`

```js
{
  type: 'hyva-editor-cancel',
  field: '<the widget config\'s field_name>',
  requestId: '<the request_id query param>',
  value: '<unchanged or empty>'
}
```

The parent ignores `value`, runs the same origin + field checks, and just
closes the modal.

The same-origin guard is non-negotiable — without it, any document the user
loads in a tab on the same browser session could spam fake `hyva-editor-save`
events with attacker-controlled values into the admin form.

## Save collection

The `hyva-editor-save` postMessage event is the happy path: the user clicks
Apply inside the iframe, the iframe posts the value, the parent updates its
hidden input, the modal closes, and the parent form submits whenever the user
clicks Save on the parent form.

The unhappy path: the user edits content inside the iframe, then clicks the
**parent** form's Save without first clicking Apply inside the iframe. Without
extra plumbing, the iframe's draft would be lost — only the value the parent
already had when the modal opened would post.

To prevent that, the parent form's `@submit` handler runs a **draft-collection
pass** before validating and posting:

1. It walks every `[data-hyva-iframed-widget]` shell inside the form.
2. For each shell, it inspects the Alpine state's `lastSaveAt` and
   `lastOpenedAt` timestamps. If `lastSaveAt >= lastOpenedAt` the saved value
   is authoritative (the user clicked Apply more recently than they reopened
   the iframe) and the collector skips the iframe — the value is already in
   `formState[fieldName]` and the hidden input is already up to date.
3. Otherwise (the user reopened the iframe after the last save, or never
   saved), the collector reads the iframe's current draft via the documented
   contract (see below), writes it into `formState[fieldName]`, and copies it
   directly into the shell's hidden input so the form's native multipart POST
   carries it.

The collector lives at `window.hyvaFormSerialiser.collectIframedWidgetDrafts(formElement, formState)`
and returns a list of `{ fieldName, value, source }` records useful for tests
and observability.

### Same-origin draft contract

Each iframe-side controller exposes a synchronous reader on its own
`contentWindow`:

```js
window.hyvaGetEditorContent = function () { return '<current draft value>'; }
```

The canonical implementation lives in `view/adminhtml/templates/editor/index.phtml`
and reads either `tinyMCE.get('editor_content').getContent()` (when the
WYSIWYG editor is present) or the value of `#editor_content` (the plain
textarea fallback). Every new iframed-widget controller MUST either expose
the same function name on its content window or render a draft node tagged
with `data-hyva-editor-draft`, which the collector picks up as a fallback.

The collector layers its fallbacks in this order:

1. **`contentWindow.hyvaGetEditorContent()`** — canonical, synchronous, no
   DOM coupling. Used by the wysiwyg/pagebuilder iframe today.
2. **DOM scrape of `[data-hyva-editor-draft]`** — for future widgets whose
   draft lives directly in a labeled DOM node rather than behind an
   editor instance.
3. **DOM scrape of `#editor_content`** — final fallback for legacy callers
   that mirror the canonical editor's textarea id.

Cross-origin iframes always bail (we can't and shouldn't read across
origins). All iframed widgets in this codebase are same-origin by
construction (the legacy-theme controller is served from the same admin
host), but the guard is there for defence-in-depth.

### When the draft wins, when the save wins

The collector's gating rule is intentionally simple — no comparison of
draft *content* timestamps, just two opens/closes timestamps:

| State                                             | Collector action                                          |
|---------------------------------------------------|-----------------------------------------------------------|
| Iframe never opened                               | Skip; `formState[fieldName]` already holds the initial value. |
| User opened, did not save: `lastSaveAt = 0`       | Scrape iframe → write into `formState` + hidden input.    |
| User opened then saved: `lastSaveAt > lastOpenedAt` | Skip; the `hyva-editor-save` handler already wrote the value to `formState`. |
| User saved, then reopened: `lastOpenedAt > lastSaveAt` | Scrape iframe → write into `formState` + hidden input. The most recent open trumps the older save. |

This avoids comparing draft text against a snapshot — the timestamp pair is
enough because the iframe's content window is the source of truth for the
draft, and any save action stamps `lastSaveAt` synchronously.

### Verification recipe

To verify a widget participates in draft collection correctly, in a Playwright
MCP session against the CMS Page form (`/admin/cms/page/edit/page_id/2/`):

1. Open the content iframe, type a unique string (e.g. `DRAFT-collected-on-submit`)
   into the editor body — do **not** click Apply inside the iframe.
2. Without closing the iframe (or after closing the modal manually), click the
   parent form's **Save** button.
3. Capture the outgoing POST body and assert `content=DRAFT-collected-on-submit`
   is in it. The page reload after a successful save will also show the new
   value in the editor preview.

## Calling the shell

A field or primitive template invokes `renderIframedWidget()` on the
`FormRenderer` with a config:

```php
$widgetConfig = [
    // Required.
    'frame_url'            => $formBlock->getEditorUrl($field['code']),
    'field_name'           => $field['code'],
    'model_expression'     => 'formState[' . json_encode($field['code']) . ']',

    // Optional.
    'input_name'           => $formBlock->getFieldInputName($field),
    'request_id_namespace' => 'wysiwyg-' . $field['code'],
    'button_label'         => __('Edit Content'),
    'modal_title'          => __('Content Editor'),
    'show_preview'         => true,
];

echo $formBlock->renderIframedWidget($widgetConfig);
```

### Config keys

| Key                    | Required | Purpose                                                                                       |
|------------------------|----------|-----------------------------------------------------------------------------------------------|
| `frame_url`            | yes      | Base URL for the iframe. The shell appends `request_id` as a query param on open.             |
| `field_name`           | yes      | The discriminator the iframe must echo back in `postMessage.data.field`. Distinct from `input_name` — multiple widgets may post under the same canonical field while emitting different DOM inputs. |
| `model_expression`     | yes      | Alpine expression carrying the current value (read for preview + seed, written on save).      |
| `input_name`           | no       | When non-empty, the shell renders a hidden `<textarea>` under this name bound to `model_expression` so the value posts with the parent form. Leave empty when the caller renders the value-carrying input itself. |
| `request_id_namespace` | no       | Prefix segment for request ids. Defaults to `field_name`. Set to something distinctive when multiple widgets share a `field_name`. |
| `button_label`         | no       | Trigger button text. Defaults to `Edit`.                                                      |
| `modal_title`          | no       | Accessible `title` attribute on the iframe. Defaults to `Editor`.                             |
| `show_preview`         | no       | When true (default) a read-only preview of the current value renders above the button.        |

## Adding a new iframed widget

1. **Build the iframe-side controller**. Mirror
   `Hyva\AdminThemeNext\Controller\Adminhtml\Editor\Index` — set the legacy
   design theme (`$design->setDesignTheme('Magento/backend', 'adminhtml')`)
   and return a page that renders the legacy widget. The page must include a
   small inline script that:
    - reads `request_id` from the query string,
    - loads the seed value from `sessionStorage.getItem('hyva-editor-' + requestId)`,
    - posts `hyva-editor-save` / `hyva-editor-cancel` events back to
      `window.parent` with `field` and `value` fields,
    - **exposes `window.hyvaGetEditorContent` as a synchronous reader** so
      the parent's on-submit draft collector (see "Save collection" above)
      can pick up the current draft when the user submits the parent form
      without clicking Apply inside the iframe. Alternatively, render the
      draft node with `data-hyva-editor-draft` and the DOM-scrape fallback
      picks it up.
   The reference implementation lives in
   `view/adminhtml/templates/editor/index.phtml`.

2. **Add the new route to the legacy-theme allow-list** in
   `Hyva\AdminThemeNext\Plugin\ThemeAdminhtmlSwitcherPlugin::isEditorAction()`
   so the theme switcher hands the iframe the legacy backend theme rather
   than the (RequireJS-stripped) Hyvä admin theme. Without this the legacy
   widget's bundled JS will fail to load.

3. **Call the shell from a field template** (or directly from a primitive
   template when the widget isn't a UI-component field). Pass the
   `widget_config` shape above. If the new widget is for a `formElement` the
   `FormRenderer` doesn't yet recognise, add an entry to `fieldTemplateMap`
   in `etc/adminhtml/di.xml` pointing at the new template.

4. **Verify the bridge end-to-end** under Playwright MCP: open the parent
   form, click the trigger, observe the iframe load with the seed value,
   edit the value, click save, assert the parent input now carries the
   updated value and the modal has closed. The CMS Page WYSIWYG smoke test
   in [`issue 01`](../.scratch/product-form-parity/issues/01-iframe-widget-renderer.md) is the prior art.

## Why this shape

A few questions that come up:

**Why sessionStorage for the seed and `postMessage` for the result?**
sessionStorage gives the iframe a synchronous, blocking read for the initial
value, which lets the embedded editor's `init` code populate itself in the
same tick. `postMessage` is the right channel for the result because the
iframe doesn't have direct DOM access to the parent's form (cross-frame DOM
scripting works only when both frames opt in via `window.parent` / `window`
references, and is brittle to load ordering).

**Why is `field_name` separate from `input_name`?**
The `field_name` is the protocol-level discriminator — the postMessage
payload carries it so the parent's listener can demultiplex events when
multiple widgets coexist. The `input_name` is the HTML form field name (e.g.
`customer[content]`), which is a scoped string that may differ from the
discriminator. Decoupling them lets a future widget post a single canonical
event while emitting several `input` elements under different names, and
keeps the field discriminator stable even when the form-scope changes.

**Why a `request_id_namespace` if the storage key is fixed?**
Two iframed widgets opened in quick succession on the same page could mint
identical `Date.now()` request ids. The namespace prefix turns the request
id into something like `wysiwyg-description-1714234834567` vs.
`media-gallery-1714234834567`, eliminating that collision class without
changing the storage-key shape the editor side relies on.
