# Hyvä Admin Shell

`Hyva_AdminShell` registers the `Hyva/admin` theme and renders the shell around every native page: navigation, the top bar and footer, the sign-in pages, notifications, **Needs attention**, Appearance, keyboard shortcuts and per-admin settings. Install and enable it as described in the [package README](../../README.md#installation). Open **Dashboard** from the sidebar or select the logo to return to your workspace dashboard.

Ordinary authenticated admin pages use the Hyvä Admin shell. A page the translation layer cannot render keeps Magento’s original layout and assets inside the shell (the compatibility shell). A Configuration section it cannot render shows Magento’s original form in a frame inside the native Configuration page. Popups, partial requests, pages with a page layout the shell does not support, and pages a theme request filter declines stay on the original admin theme. The footer’s **Original Magento page** link opens any native page on the original admin theme. [How a request is rendered](../../docs/architecture.md#from-a-menu-click-to-a-page)

Enable `Hyva_AdminCompatibility` to translate standard UI listing pages and load the other prepared form and grid adapters.

The Operations dashboard in `Hyva_AdminCompatibility` uses Magento’s reports and sales totals. Store-restricted roles use Magento’s own reporting view. Sites with the separate Hyvä Commerce dashboard and its admin compatibility adapter can present the Widget Dashboard to permitted roles.

Sign in, Password Help, and Reset a Password use responsive Hyvä Admin forms on Magento’s login layout. Magento still handles authentication, validation, CAPTCHA, email delivery, reset tokens, and messages. Blocks other modules add beside the form (`login.content`) appear above or below the card in layout order; a block that needs RequireJS, or a replaced form such as the Adobe IMS sign-in, keeps Magento’s original page. Disabling Hyvä Admin restores the original forms.

Google Authenticator setup, sign-in, and identity verification use responsive Hyvä Admin forms. When adding a method, the identity verification screen shows Magento’s configured providers and email option. Magento prepares the setup QR code and signed verification actions and controls access, provider choice, and logout.

Set **Dashboard** as Magento’s startup page to open it after signing in.

```sh
bin/magento config:set admin/startup/menu_item_id Magento_Backend::dashboard
bin/magento cache:clean config
```

To disable Hyvä Admin and use the configured Magento theme, set `admin/hyva_admin/enabled` to `0` and clean the same cache types.

Under **Stores → Configuration → Advanced → Admin → Hyvä Admin → Native Handles**, enter exact Magento full action names, one per line or separated by commas. For example, `vendor_reports_summary_index` enables the Summary page. The native theme can render its PHTML directly and keep PHTML blocks alongside a supported grid. Pages with untranslated Magento UI components use the compatibility shell so their grids and forms can initialize. Registered route adapters keep their eligibility checks, and **Original Magento page** opens the legacy theme.

## Appearance

The sidebar keeps recently visited record titles and links in the authenticated session. It clears that history when the user's role permissions or granted stores and websites change. Moving a record to another store while the user’s grants stay the same can leave its earlier title in Recent for that session. Opening it runs the destination’s current access checks.

The sidebar opens each menu level in place. The control beside the brand collapses it to an icon rail on desktop. On narrow screens it opens as a drawer. The navigation and main workspace scroll independently beneath the top bar. With `Hyva_AdminImprovements` enabled, open Quick Search from the sidebar or press **Ctrl+K** or **⌘K**. Signed-in admins see destinations, settings, actions and records permitted by their search providers.

The notification bell shows Magento’s latest unread messages and links to the inbox. Authorized administrators can mark a message as read and update the count from the panel. On the first page after sign-in, Magento’s latest unread critical notification opens after any Dashboard notices. Read Details follows the notification link, and closing the dialog keeps the message unread.

**Needs attention** at the bottom of the menu counts what needs fixing and previews the first item on hover or keyboard focus. Open it to see each item with its fix as a button, followed by the demo-store notice and recent page feedback. Hyvä Admin ships items for stopped cron (**Fix** opens the cron set-up guide), invalidated cache types (**Refresh** cleans exactly those types) and invalid indexers (**Review** opens Index Management). Magento’s other system messages still appear. A leading bold phrase or first sentence becomes the title, and up to two of the message’s links become buttons. Magento shows action feedback on the page that receives it and Hyvä Admin keeps a short history in the current browser tab.

When Magento allows admin account sharing, the account menu opens **Account Activity**. It lists the current administrator’s active sessions using Magento’s session lifetime. Confirm **Log out all other sessions** to end the account’s other sessions through the original signed action.

When Aligent PCI 4 Compatibility is installed, Hyvä Admin warns before the Magento session expires. The warning follows authenticated activity across tabs. **Extend Session** uses the package’s original signed action.

When Magento’s admin inline translation is enabled, **Translate page labels** opens a searchable list of phrases prepared for the current page. Administrators with Content translation permission can save through Magento’s signed action. Reload the page to see the saved labels.

Open **Appearance** from the account menu. Its tabs hold the admin's own look, saved to the admin's account (so it follows them to other browsers and devices), cached in the browser and applied before the page paints:

- **Theme**: **System**, **Light** or **Dark** mode, a palette (or a **Custom** accent with a contrast check), **Surroundings** from light to deep, and navigation, page background and panel colours. Light and Dark each keep their own colours.
- **Layout**: **Flex** navigation (the default: pages in a panel beside the menu) or **Tree**, and **Comfortable** or **Compact** density.
- **Composer**: show or hide the composer, put it in the centre or the bottom right, and start it tucked away.
- **Accessibility**: motion (System, Full or Reduced), increased contrast, a cross and a tick inside every switch, and underlines on every link.
- **Catalog**: the low and plenty stock levels, and their colours.
- **Older pages**: turn off **Compatibility styles** to show Magento's original controls with their original palette. The preference also applies to embedded Configuration forms.

**Reset to defaults** forgets every saved choice, so later changes to the defaults reach you too.

The default palettes use neutral surfaces with a quiet blurple and pink gradient on the workspace and controls. The CSS custom properties in `view/adminhtml/tailwind/theme.css` define the defaults. Appearance overrides these properties and calculates readable foreground colours for custom backgrounds. Control animation follows the browser’s reduced-motion setting.

The shell serves its Inter Hum font files locally. [Font definitions](view/adminhtml/web/css/fonts.css) · [SIL Open Font License](view/adminhtml/web/fonts/OFL.txt)

## Extending the shell

[Register an admin child theme](../../docs/child-theme.md) with `Hyva/admin` as its parent. Select the child in **Admin Design** or set `admin/hyva_admin/theme` to the child path when the active admin theme is a legacy theme.

Use `hyva.admin.sidebar`, `hyva.admin.sidebar.tools` (search and notifications above the menu), `hyva.admin.sidebar.footer` (Needs attention, the account menu and the collapse button), `hyva.admin.topbar.title`, `hyva.admin.topbar.controls`, and `hyva.admin.main` to place blocks with layout XML. On wide screens there is no top bar: the top bar containers only show on narrow screens, and the page title heads the content unless the page renders its own heading. The shell also exposes Magento’s `content`, `page.messages`, and `page.main.actions` containers and the `messages` and `formkey` blocks. Templates under `Magento_Backend/templates/admin` can be overridden through normal theme inheritance.

The `hyva.admin.footer` container spans the main workspace and stays visible below the scrolling content. Add footer links to `hyva.admin.footer.links`.

### Needs attention items

Add items to **Needs attention** with a provider class registered in `etc/adminhtml/di.xml`. Templates stay untouched.

```xml
<type name="Hyva\AdminShell\Model\Attention\ItemPool">
    <arguments>
        <argument name="providers" xsi:type="array">
            <item name="acme_payments_key" xsi:type="array">
                <item name="provider" xsi:type="object">Acme\Payments\Model\Attention\KeyExpiry</item>
                <item name="sortOrder" xsi:type="number">100</item>
            </item>
        </argument>
    </arguments>
</type>
```

```php
namespace Acme\Payments\Model\Attention;

use Hyva\AdminShell\Model\Attention\{Action, ActionHandlerInterface, ActionResult, Item, ProviderInterface};
use Hyva\AdminShell\Model\Attention\Action\{Link, Post};

class KeyExpiry implements ProviderInterface, ActionHandlerInterface
{
    public function __construct(private readonly \Acme\Payments\Model\ApiKey $key) {}

    public function getItems(): array
    {
        $days = $this->key->daysLeft();
        if ($days > 7) {
            return [];
        }
        return [new Item(
            id: 'acme_payments.key_expiry',
            title: __('Payments API key expires in %1 days', $days),
            description: __('Card payments stop when it does.'),
            severity: $days <= 2 ? Item::SEVERITY_CRITICAL : Item::SEVERITY_MAJOR,
            actions: [
                new Action('renew', __('Renew'), new Post(confirm: __('Request a new key now?')), aclResource: 'Acme_Payments::config'),
                new Action('settings', __('Settings'), new Link('adminhtml/system_config/edit', ['section' => 'payment']), Action::STYLE_QUIET),
            ],
            aclResource: 'Acme_Payments::config',
        )];
    }

    public function handle(Item $item, Action $action, array $params): ActionResult
    {
        $this->key->renew(); // Throw a LocalizedException to show its message under the item.
        return ActionResult::success(__('Requested a new API key.'));
    }
}
```

`sortOrder` orders providers within a severity, lower first. Hyvä Admin's own use 10–40 and Magento’s system messages 1000. It is an item rather than the `sortOrder` attribute, which Magento ignores on array arguments. A bare `xsi:type="object"` item also works and counts as 500. To remove a provider, including a built-in one (`cron`, `cache`, `indexers`, `style_build`, `system_messages`), set its entry to `xsi:type="null"`.

`getItems()` runs on every admin page, so keep it cheap and cache anything that queries a large table. Return nothing when there is nothing to fix. Item ids must be unique, so prefix them with your module. Title and description are plain text and always escaped. Severity `SEVERITY_CRITICAL` (red) and `SEVERITY_MAJOR` (amber) count as urgent; `SEVERITY_MINOR` and `SEVERITY_NOTICE` are grey. An optional `count` shows beside the title. With `dismissible: true` the item gets a dismiss button, and each admin user stops seeing that id. Put a version in the id when the condition can come back.

Each action has an id, a label, a style (`STYLE_SECONDARY`, the default, `STYLE_PRIMARY`, `STYLE_QUIET` or `STYLE_DESTRUCTIVE`), an optional ACL resource and one target.

- `Link(route, params)` opens an admin route through the backend URL builder. `Link(url: …, newTab: true)` opens another site in a new tab.
- `Post()` shows a busy button and posts the form key to `hyva_admin_attention/action/run`. That controller rebuilds the item list, checks the action’s ACL resource and calls your provider’s `handle()`. A Post action must declare an ACL resource. Add `confirm` to ask first. With `route`, the panel posts to your own controller: `form_key`, `item` and `action`, plus each of the target’s `params` as its own top-level field. Treat every field as untrusted input and check ACL in the controller. A controller that extends `Magento\Backend\App\Action` gets the form-key check on POST from that base class. A controller that doesn’t extend it, or that also accepts GET, must validate the form key itself. Answer with `ActionResult::toArray()` as JSON.
- `ClientEvent('acme-payments:renew', $payload)` dispatches a bubbling event from the button for modules that open their own dialog. `event.detail` holds `item`, `action`, `payload`, `button`, `close()` and `resolve(message)`. `resolve(message)` removes the item.

A successful `ActionResult` shows its message as a toast and removes the item. Pass `resolved: false` to keep the item, or set `refresh: true` to reload the panel’s items. A failure shows its message under the item and leaves the button ready to try again. Actions the admin may not use are not rendered, and items whose ACL resource they lack are not shown.

A Magento system message (`MessageInterface`) can bring its own buttons by also implementing `Hyva\AdminShell\Model\Attention\ActionableMessageInterface`. To replace a system message with your own item, add `<item name="Message\Class" xsi:type="string">your_item.id</item>` to the `replaces` argument of `Hyva\AdminShell\Model\Attention\Provider\SystemMessages`. The message is hidden only while your item is shown to that admin. Otherwise it stays as the fallback, for example for a role without your item’s ACL resource. Any item can do the same with `supersededBy: 'other.item_id'`. A system message that can’t be shown is logged and skipped without affecting the others.

Blocks added to Magento’s `global.notices` container appear in the Needs attention panel below the items.

Add `view/adminhtml/layout/hyva_<handle>.xml` to extend a page under Hyvä Admin. These overrides load after the regular page layout. Use `hyva_default.xml` for shared admin changes. The original Content → Menus handle is `hyva_menu_builder_menu_index`, so its override is `hyva_hyva_menu_builder_menu_index.xml`. **Original Magento page** uses the regular page handles.

Use an optional Magento module to package support for an installed extension. [Admin compatibility modules](docs/compatibility-modules.md)

Change the shell’s layout utilities through the `classes` array argument on `hyva.admin.shell`. Its `root`, `skip`, `sidebar`, `topbar`, `workspace`, `main`, and `content` items each contain a complete Tailwind class list. The `menu` and `hyva.admin.brand` blocks have their own `classes` arrays. Use `htmlClass` for the named containers that render wrappers. Magento's layout schema allows only letters, digits, spaces and `-_/:.[]&@()` there, so put classes with `*`, `!`, `=`, `>` or `%` in a template. For additional Tailwind utilities, place the class sources in a module and add a `view/adminhtml/tailwind/hyva-admin.json` manifest so the stylesheet build scans them. A child theme can also load its own compiled CSS through layout XML.

Use `Hyva\AdminShell\Ui\ControlClasses` for reusable Tailwind class lists for buttons, inputs, labels, and other controls. The list includes the semantic hooks that shared behaviors use.

Admin templates can resolve shared view models with `$viewModels->require(ViewModelClass::class)`. Keep layout arguments for view models configured per block.

Get the icon view model with `$icons = $viewModels->require(\Hyva\AdminFoundation\ViewModel\Icons::class)`. Use `$icons->pinHtml('size-4')` for a top-level SVG or `$icons->renderHtml('shell/clock', 'size-4')` for an icon in a subfolder. Shared SVGs live under `AdminFoundation/view/adminhtml/web/svg/` and follow Magento’s theme fallback. Controls created in JavaScript can clone rendered icons from a template element.

The layout collector rewrites selected stock layout files for themes that inherit the reset. It preserves their handles and writes fingerprinted XML under `var/hyva-admin/layout`. Magento’s server-side session timeout continues to apply.

Hyvä Admin compiles one stylesheet from the Shell and every enabled module that takes part, in PHP. Static-content deployment, `bin/magento hyva:admin:build` or the first admin page builds it. The sign-in pages use a plain, hand-written stylesheet published as `/static/version…/styles.css`. [Style registration and build guide](view/adminhtml/tailwind/README.md)

### Adding to Appearance

The tabs, their sections and their settings are blocks in `hyva_admin_appearance.xml`, ordered by a `sort_order` argument. Add your own in the same file in your module:

- `Hyva\AdminShell\Block\Appearance\Tab` inside `hyva.admin.appearance`: `label`, `icon` and an optional `id`. The icon is an AdminFoundation icon such as `appearance/catalog`, or one of your own as `Vendor_Module::orders` (your module's `view/adminhtml/web/svg/orders.svg`). A missing or broken icon leaves the tab without one and logs a warning.
- `Hyva\AdminShell\Block\Appearance\Section` inside a tab (`hyva.admin.appearance.theme`, `.layout`, `.composer`, `.accessibility`, `.catalog`, `.older.pages`): `title` and `hint`. Give it your own `template` to draw anything; `Hyva\AdminShell\Ui\AppearanceClasses` has the class lists the built-in sections use.
- `Hyva\AdminShell\Block\Appearance\Setting` inside a section: `setting`, `control` (`switch`, the default, or `choice`), `label`, `description`, `default`, `options` for a choice (at least two), `attribute` and `depends` (another switch that must be on). A child block, such as a sample, renders under the setting, outside the control's label.

Settings share one store with the built-in ones, so prefix the name with your module (`vendorOrderTotals`, not `totals`). Names the built-in settings and controls use are reserved. A declaration that can't work is left out with a warning in the log: a bad or reserved name, a choice without options, or the same name declared a second time (the first one stays).

A setting saves and applies itself, before the first paint, with no script of your own. With an `attribute`, it is reflected on `<html>` as `data-<attribute>`: present while a switch is on, or the value of a choice other than its default. Style against that, or read it in a script with `hyvaAdminAppearance.get('name')` and listen for the `hyva-admin-appearance-change` event on `window`. **Reset to defaults** resets it too.

```xml
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceBlock name="hyva.admin.appearance">
            <block class="Hyva\AdminShell\Block\Appearance\Tab" name="vendor.appearance.orders">
                <arguments>
                    <argument name="label" xsi:type="string" translate="true">Orders</argument>
                    <argument name="icon" xsi:type="string">receipt</argument>
                    <argument name="sort_order" xsi:type="number">55</argument>
                </arguments>
                <block class="Hyva\AdminShell\Block\Appearance\Section" name="vendor.appearance.orders.list">
                    <arguments>
                        <argument name="title" xsi:type="string" translate="true">Order list</argument>
                    </arguments>
                    <block class="Hyva\AdminShell\Block\Appearance\Setting" name="vendor.appearance.orders.totals">
                        <arguments>
                            <argument name="setting" xsi:type="string">vendorOrderTotals</argument>
                            <argument name="label" xsi:type="string" translate="true">Show totals</argument>
                            <argument name="description" xsi:type="string" translate="true">A row of totals under the list.</argument>
                            <argument name="default" xsi:type="boolean">true</argument>
                            <argument name="attribute" xsi:type="string">vendor-order-totals</argument>
                        </arguments>
                    </block>
                </block>
            </block>
        </referenceBlock>
    </body>
</page>
```

```css
:root:not([data-vendor-order-totals]) .vendor-order-totals { display: none; }
```

Settings only a script knows about can be declared with `hyvaAdminAppearance.define('vendorName', { type: 'switch', default: false, attribute: 'vendor-name' })`, then read with `get()` and saved with `set()`. It returns `false`, with a console warning, for a reserved or already defined name. A control in the dialog saves itself when it has `data-appearance-setting` and the setting's name; `data-appearance-depends="<setting>"` greys out a block while that switch is off.

### Keyboard shortcuts

Every shortcut is in one registry, which `shortcuts.js` dispatches from a single `keydown` listener and the **Keyboard shortcuts** dialog lists (account menu, or `?`). Admins can change or remove any shortcut that is rebindable; only their changes are stored, in the `shortcuts` user setting, as `{ "<id>": "<combination>" | null }` plus `"@singleKeys": false` while single-key shortcuts are off.

Declare a shortcut in your module's `hyva_admin_shortcuts.xml`: a `Hyva\AdminShell\Block\Shortcuts\Shortcut` inside a group (`hyva.admin.shortcuts.global`, `.navigation`, `.lists`, `.editing`), or your own `Hyva\AdminShell\Block\Shortcuts\Group` (`id`, `label`, `sort_order`) inside `hyva.admin.shortcuts`.

```xml
<referenceBlock name="hyva.admin.shortcuts.lists">
    <block class="Hyva\AdminShell\Block\Shortcuts\Shortcut" name="vendor.shortcuts.orders.export">
        <arguments>
            <argument name="id" xsi:type="string">vendor.orders.export</argument>
            <argument name="label" xsi:type="string" translate="true">Export the orders</argument>
            <argument name="keys" xsi:type="string">Mod+Shift+E</argument>
            <argument name="action" xsi:type="string">click:[data-orders-export]</argument>
            <argument name="scope" xsi:type="string">page</argument>
            <argument name="when" xsi:type="string">[data-orders-export]</argument>
        </arguments>
    </block>
</referenceBlock>
```

Combinations are platform neutral: modifiers in the order `Mod`, `Ctrl`, `Alt`, `Shift`, `Meta`, then one key (`A`–`Z`, `0`–`9`, `F1`–`F24`, a named key such as `Enter` or `ArrowUp`, or one of `` / \ , . ; ' [ ] - = ` ``). `Mod` is ⌘ on macOS and Ctrl elsewhere. `keys` takes one or more, separated by spaces. The other arguments are `description`, `action` (`click:<selector>`, `focus:<selector>` or `event:<name>`, a cancelable event on `document` that a listener claims by cancelling it), `rebindable` (default `true`; `false` lists keys a widget handles itself), `scope` (`global` or `page`), `when` (a selector that must match something shown), `dialogs` (`true` to fire while a dialog is open), `hint` (a selector for controls that get a matching `aria-keyshortcuts`) and `sort_order`. A declaration that can't work, or a second one of the same id, is left out with a warning in the log.

In a script, run a shortcut with `hyvaAdminShortcuts.on('vendor.orders.export', event => …)`; return `false` to leave the keys to the browser. `hyvaAdminShortcuts.define({ id, label, group, groupLabel, keys: ['Mod+Shift+E'], handler })` declares one from JavaScript. Queue either with `(window.hyvaAdminShortcuts ||= []).push(api => …)` if your script may run first. Mark a control with `data-admin-shortcut="<id>"` for its `aria-keyshortcuts` (and its tooltip) to follow the admin's keys, and an element with `data-admin-shortcut-keys="<id>"` to show them. Shortcuts don't fire during IME composition, while a field has focus unless they hold Ctrl, ⌘ or Alt, or while a dialog is open unless they set `dialogs`. Changes fire `hyva-admin-shortcuts-change` on `window`.

### Admin user settings

Each admin's own settings are JSON documents in the `hyva_admin_user` table, one row per admin and code, removed with the admin user. Appearance is the `appearance` code. The profile picture is the server-only `avatar` code, written by `Model/Avatar/AvatarStorage.php` through `hyva_admin_settings/user/avatar`; templates render any admin's picture or initials with `ViewModel/AdminAvatar.php` (`renderHtml($userId, 'size-8 text-caption')`). A module registers its own code in `etc/di.xml` before the service or the browser can use it:

```xml
<type name="Hyva\AdminShell\Model\UserSettings\CodeRegistry">
    <arguments>
        <argument name="codes" xsi:type="array">
            <item name="vendor_feature" xsi:type="array">
                <item name="maxSize" xsi:type="number">8192</item>
                <item name="inline" xsi:type="boolean">true</item>
                <item name="sanitiser" xsi:type="object">Vendor\Module\Model\FeatureSanitiser</item>
            </item>
        </argument>
    </arguments>
</type>
```

Codes are lowercase letters, digits and `_`. `maxSize` limits the stored JSON (default 16 KB, at most 1 MB). `inline` prints the admin's document in the head of every page, so a script has it before the first paint without a request; it is for small documents and is ignored above 64 KB. `client` (default `true`) opens the code to the browser endpoint; `aclResource` limits that to admins with the resource. A `sanitiser` implements `Hyva\AdminShell\Api\UserSettingSanitiserInterface` and rejects a document by throwing a `LocalizedException`.

In PHP, inject `Hyva\AdminShell\Api\UserSettingsInterface`: `get()`, `getEntry()`, `set()`, `merge()` (a JSON Merge Patch: `null` removes a key) and `delete()`, for the signed-in admin unless you pass a user id.

In the browser, `window.hyvaAdminUserSettings` has `get(code)` (the local copy), `load(code)` (a promise of the account's copy), `set(code, value)`, `merge(code, patch)`, `delete(code)`, `flush()` and `onChange(code, callback)`. A change is kept in `localStorage` at once and sent to the account shortly after, or straight away when the page is left. A script that may run before the client queues itself with `(window.hyvaAdminUserSettings ||= []).push(api => …)`. Every change also fires `hyva-admin-user-settings-change` on `window`. When the browser and the account disagree, the most recent change wins.

## Baseline measurements

The [stock baseline](docs/baseline/README.md) records catalog workflow measurements and two original save payloads captured on a development installation. They are a snapshot from development, not a benchmark of this release.
