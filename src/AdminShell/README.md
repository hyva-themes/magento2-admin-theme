# Hyvä Admin

Activate Hyvä Admin after installing the modules. Open **Dashboard** from the sidebar or select the logo to return to your workspace dashboard.

Ordinary authenticated admin pages use the Hyvä Admin shell. Pages that require their original controls keep Magento’s original layout and assets inside the shell. The footer’s **Original Magento page** link opens the configured legacy theme. Standalone editors with their own page layout and popup and partial requests keep their normal rendering.

Enable `Hyva_AdminCompatibility` to translate standard UI listing pages and load the other prepared form and grid adapters.

The Operations dashboard in `Hyva_AdminCompatibility` uses Magento’s reports and sales totals. Store-restricted roles use Magento’s own reporting view. Sites with the separate Hyvä Commerce dashboard and its admin compatibility adapter can present the Widget Dashboard to permitted roles. A separate `Hyva_AdminContent` installation can also provide a Content workspace.

Sign in, Password Help, and Reset a Password use responsive Hyvä Admin forms on Magento’s login layout. Magento still handles authentication, validation, CAPTCHA, email delivery, reset tokens, and messages. Disabling Hyvä Admin restores the original forms.

Google Authenticator setup, sign-in, and identity verification use responsive Hyvä Admin forms. When adding a method, the identity verification screen shows Magento’s configured providers and email option. Magento prepares the setup QR code and signed verification actions and controls access, provider choice, and logout.

```sh
bin/magento module:enable Hyva_AdminFoundation Hyva_AdminShell
bin/magento setup:upgrade
bin/magento cache:clean config
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f --area adminhtml en_US
bin/magento hyva:admin:layout:prewarm
bin/magento config:set admin/hyva_admin/enabled 1
bin/magento cache:clean config layout block_html
```

Set **Dashboard** as Magento’s startup page to open it after signing in.

```sh
bin/magento config:set admin/startup/menu_item_id Magento_Backend::dashboard
bin/magento cache:clean config
```

To disable Hyvä Admin and use the configured Magento theme, set `admin/hyva_admin/enabled` to `0` and clean the same cache types.

Under **Stores → Configuration → Advanced → Admin → Hyvä Admin → Native Handles**, enter exact Magento full action names, one per line or separated by commas. For example, `vendor_reports_summary_index` enables the Summary page. The native theme can render its PHTML directly and keep PHTML blocks alongside a supported grid. Pages with untranslated Magento UI components use the compatibility shell so their grids and forms can initialize. Registered route adapters keep their eligibility checks, and **Original Magento page** opens the legacy theme.

## Appearance

The sidebar keeps recently visited record titles and links in the authenticated session. It clears that history when the user's role permissions or granted stores and websites change. Existing sessions start a new history after this upgrade. Moving a record to another store while the user’s grants stay the same can leave its earlier title in Recent for that session. Opening it runs the destination’s current access checks.

The sidebar opens each menu level in place. The control beside the brand collapses it to an icon rail on desktop. On narrow screens it opens as a drawer. The navigation and main workspace scroll independently beneath the top bar. With `Hyva_AdminImprovements` enabled, open Quick Search from the sidebar or press **Ctrl+K** or **⌘K**. Signed-in admins see destinations, settings, actions and records permitted by their search providers.

The notification bell shows Magento’s latest unread messages and links to the inbox. Authorized administrators can mark a message as read and update the count from the panel. On the first page after sign-in, Magento’s latest unread critical notification opens after any Dashboard notices. Read Details follows the notification link, and closing the dialog keeps the message unread.

The warning icon previews the first notice on hover or keyboard focus. Open it to see the demo-store notice, authorized system messages, and recent page feedback. Magento shows action feedback on the page that receives it and Hyvä Admin keeps a short history in the current browser tab.

When Magento allows admin account sharing, the account menu opens **Account Activity**. It lists the current administrator’s active sessions using Magento’s session lifetime. Confirm **Log out all other sessions** to end the account’s other sessions through the original signed action.

When Aligent PCI 4 Compatibility is installed, Hyvä Admin warns before the Magento session expires. The warning follows authenticated activity across tabs. **Extend Session** uses the package’s original signed action.

When Magento’s admin inline translation is enabled, **Translate page labels** opens a searchable list of phrases prepared for the current page. Administrators with Content translation permission can save through Magento’s signed action. Reload the page to see the saved labels.

Open **Appearance** to choose **System**, **Light**, or **Dark** mode. Set the accent, navigation, page background, and panel colours independently for light and dark. Preferences are saved for your account in the current browser.

In **Fallback pages**, turn off **Use compatibility styles** to show Magento's original controls with their original palette. The preference also applies to embedded Configuration forms.

The default palettes use neutral surfaces with a quiet blurple and pink gradient on the workspace and controls. The CSS custom properties in `view/adminhtml/tailwind/theme.css` define the defaults. Appearance overrides these properties and calculates readable foreground colours for custom backgrounds. Control animation follows the browser’s reduced-motion setting.

The shell serves its Inter Hum font files locally. [Font definitions](view/adminhtml/web/css/fonts.css) · [SIL Open Font License](view/adminhtml/web/fonts/OFL.txt)

## Extending the shell

[Register an admin child theme](../../docs/child-theme.md) with `Hyva/admin` as its parent. Select the child in **Admin Design** or set `admin/hyva_admin/theme` to the child path when the active admin theme is a legacy theme.

Use `hyva.admin.sidebar`, `hyva.admin.sidebar.tools` (search and notifications above the menu), `hyva.admin.sidebar.footer` (Needs attention, the account menu and the collapse button), `hyva.admin.topbar.title`, `hyva.admin.topbar.controls`, and `hyva.admin.main` to place blocks with layout XML. On wide screens there is no top bar: the top bar containers only show on narrow screens, and the page title heads the content unless the page renders its own heading. The shell also exposes Magento’s `content`, `page.messages`, and `page.main.actions` containers and the `messages` and `formkey` blocks. Templates under `Magento_Backend/templates/admin` can be overridden through normal theme inheritance.

Blocks added to Magento’s `global.notices` container appear in the header warning panel. The `hyva.admin.footer` container spans the main workspace and stays visible below the scrolling content. Add footer links to `hyva.admin.footer.links`.

Add `view/adminhtml/layout/hyva_<handle>.xml` to extend a page under Hyvä Admin. These overrides load after the regular page layout. Use `hyva_default.xml` for shared admin changes. The original Content → Menus handle is `hyva_menu_builder_menu_index`, so its override is `hyva_hyva_menu_builder_menu_index.xml`. **Original Magento page** uses the regular page handles.

Use an optional Magento module to package support for an installed extension. [Admin compatibility modules](docs/compatibility-modules.md)

Change the shell’s layout utilities through the `classes` array argument on `hyva.admin.shell`. Its `root`, `skip`, `sidebar`, `topbar`, `workspace`, `main`, and `content` items each contain a complete Tailwind class list. The `menu` and `hyva.admin.brand` blocks have their own `classes` arrays. Use `htmlClass` for the named containers that render wrappers. For additional Tailwind utilities, place the class sources in a module and add a `view/adminhtml/tailwind/hyva-admin.json` manifest so the stylesheet build scans them. A child theme can also load its own compiled CSS through layout XML.

Use `Hyva\AdminShell\Ui\ControlClasses` for reusable Tailwind class lists for buttons, inputs, labels, and other controls. The list includes the semantic hooks that shared behaviors use.

Admin templates can resolve shared view models with `$viewModels->require(ViewModelClass::class)`. Keep layout arguments for view models configured per block.

Get the icon view model with `$icons = $viewModels->require(\Hyva\AdminFoundation\ViewModel\Icons::class)`. Use `$icons->pinHtml('size-4')` for a top-level SVG or `$icons->renderHtml('shell/clock', 'size-4')` for an icon in a subfolder. Shared SVGs live under `AdminFoundation/view/adminhtml/web/svg/` and follow Magento’s theme fallback. Controls created in JavaScript can clone rendered icons from a template element.

The layout collector rewrites selected stock layout files for themes that inherit the reset. It preserves their handles and writes fingerprinted XML under `var/hyva-admin/layout`. Magento’s server-side session timeout continues to apply.

Hyvä Admin compiles one stylesheet from the Shell and every enabled module that takes part, in PHP. Static-content deployment, `bin/magento hyva:admin:build` or the first admin page builds it. The sign-in pages use a plain, hand-written stylesheet published as `/static/version…/styles.css`. [Style registration and build guide](view/adminhtml/tailwind/README.md)

## Phase 2 reference

The [stock baseline](docs/baseline/README.md) records the catalog workflows and the two original save payloads on this installation.
