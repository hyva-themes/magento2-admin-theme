# Hyvä Admin developer documentation

Every guide for building on Hyvä Admin and for maintaining it. Installation, settings and commands are in the [package README](../README.md).

## Start here

| Guide | Read this when… |
| --- | --- |
| [Start here: third-party developers](start-third-party.md) | you want your module or admin theme to work in Hyvä Admin and need to know where each task is covered. |
| [Start here: maintainers](start-maintainers.md) | you change this repository and need its layout, rules, tests and release steps. |
| [What changed in this release for extension developers](changes-for-extension-developers.md) | you upgrade from `v4` and want the new extension points, deprecations and removals. |
| [How Hyvä Admin renders a request](architecture.md) | you need to know how a page is chosen, translated or handed back to Magento, or why a page fell back. |

## Building on the admin

| Guide | Read this when… |
| --- | --- |
| [Compatibility playbook](compatibility-playbook.md) | a page of your extension shows Magento's original and you want the smallest declaration that fixes it. |
| [Extend a Magento admin form](form-extensions.md) | you add a custom field control, validator, value adapter, form section, panel, legacy PHP form or Configuration field. |
| [Extend a Magento admin grid](grid-extensions.md) | you set grid presentation options or the row menu, render a cell natively, or a grid needs a filter, column, bulk action, export, pre-made view or report page that discovery cannot read alone. |
| [Use and extend the media picker](media-picker.md) | you add views, sections or actions to the shared media picker, or listen to its events. |
| [Scripts: shared helpers and events](scripts.md) | your module's scripts should use the admin's helpers or react to its events. |
| [Quick Search](quick-search.md) | you add Quick Search providers or actions, or call its JSON endpoints. |
| [Create an admin child theme](child-theme.md) | you brand the admin, override its templates or translate its labels for one installation. |
| [Change the admin's look with layout XML](theme-styles.md) | you change the classes of buttons, inputs, cards and other shared parts. |
| [Ship it as a compatibility module](compatibility-playbook.md#ship-it-as-a-compatibility-module) | you package Hyvä Admin support for someone else's extension. Grid cells are in the grid guide, owning a route in the architecture page. |

## Reference

| Guide | Read this when… |
| --- | --- |
| [Shared UI components](ui-components.md) | you reuse a card, picker, row editor or file field. |
| [What the translation layer covers](admin-compatibility.md) | you need to know what an area of the admin translates and when it keeps Magento's original. |
| [Supported workflows](supported-workflows.md) | you check coverage on a particular installation, edition or role. |
| [Hyvä Admin Shell](../src/AdminShell/README.md) | you extend the shell, Needs attention, Appearance, shortcuts or user settings. |
| [Hyvä Admin Compatibility](../src/AdminCompatibility/README.md) | you look for where a part of the translation layer lives in the code. |
| [Hyvä Admin Improvements](../src/AdminImprovements/README.md) | you extend Quick Search, Configuration search or the Media Gallery page. |
| [Upstream Hyvä Admin grids](../src/AdminHyvaGrid/README.md) | your module uses the optional upstream Hyvä Admin grid module. |
| [Admin styles](../src/AdminShell/view/adminhtml/tailwind/README.md) | you add module styles or need to know how the admin stylesheet is built. |

## Maintaining

| Guide | Read this when… |
| --- | --- |
| [Add a component](start-maintainers.md#add-a-component) | you add a shared component: holder class, partial, script and its documentation. |
| [Report declaration mistakes](start-maintainers.md#report-declaration-mistakes) | you add a declared argument and need it to report mistakes. |
| [Before a release](start-maintainers.md#before-a-release) | you prepare a release and need the checks to run. |
| [Tests](start-maintainers.md#tests) | you add or run a unit or Playwright test. |
| [Bundled tw-php](../src/TwPhp/README.md) | you refresh the bundled PHP Tailwind compiler. |
