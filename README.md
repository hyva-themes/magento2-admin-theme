# Hyvä Admin

Hyvä Admin gives Magento a native admin shell and translates supported Magento grids, forms, and Configuration sections. Magento continues to own permissions, data preparation, and saves. When a page needs a control the translator cannot render, the original Magento workflow remains available.

| Module | Responsibility |
| --- | --- |
| `Hyva_AdminFoundation` | Selects the admin theme and registers reset layouts, assets, and route capabilities. |
| `Hyva_AdminShell` | Renders navigation, the header and footer, and shared Tailwind and CSP-compatible Alpine controls. |
| `Hyva_AdminCompatibility` | Translates Magento's existing grids and forms. Calls the original controllers for saves and actions. |
| `Hyva_AdminImprovements` | Adds [Quick Search, Configuration sidebar search, and Media Gallery](src/AdminImprovements/README.md). |
| `Hyva_AdminHyvaGrid` | Themes existing grids built with the optional [Hyvä Admin grid module](src/AdminHyvaGrid/README.md). |

## Installation

Require `hyva-themes/magento2-admin-theme` from your configured Composer repository. For the full stack, enable the bundled modules in the Magento project and run the normal deployment steps for your application mode and admin locales.

```sh
bin/magento module:enable Hyva_AdminFoundation Hyva_AdminShell Hyva_AdminCompatibility Hyva_AdminImprovements Hyva_AdminHyvaGrid
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f --area adminhtml en_US
bin/magento hyva:admin:layout:prewarm
bin/magento config:set admin/hyva_admin/enabled 1
bin/magento cache:clean config layout block_html
```

The theme flag defaults to disabled. Verify a supported page after signing in, then compare **Original Magento page** in the footer. Setting `admin/hyva_admin/enabled` to `0` and cleaning the same caches restores the original presentation. Foundation and Shell supply the base experience. Compatibility adds the translators. Improvements and the upstream grid integration are optional. Static-content deployment builds the admin stylesheet for the selected Hyvä admin theme when the theme is enabled. Otherwise the first admin page builds it. No Node is needed. To build a specific child directly, run `bin/magento hyva:admin:build --theme Vendor/theme`. Share `pub/static/_cache/hyva-admin` and the Magento content version between web nodes.

## Developer guides

| Task | Guide |
| --- | --- |
| Understand route selection, translation and fallback | [How the admin stack works](docs/architecture.md) |
| Check coverage on a particular installation | [Supported workflows](docs/supported-workflows.md) |
| Brand the admin and override its templates | [Create a child theme](docs/child-theme.md) |
| Integrate an existing Magento extension | [Build a compatibility module](src/AdminShell/docs/compatibility-modules.md) |
| Add custom form controls, validation or panels | [Extend a native form](docs/form-extensions.md) |
| Add module styles and build the admin stylesheet | [Admin styles](src/AdminShell/view/adminhtml/tailwind/README.md) |
| Extend the search palette or operate the gallery | [Admin Improvements](src/AdminImprovements/README.md) |

## Upgrading an existing installation

Review callback and identity link URLs under **System → Integrations**. Configure HTTPS URLs before activating or reauthorizing an OAuth integration. The callback must accept Magento’s credential POST at the configured URL without redirecting it.

Quick Search migrates recognizable built-in record and action pins when the updated client runs on that browser. Other old pins are cleared. Users can pin their current results again. Recent Pages also clears saved record titles when the account’s effective grants change. Custom providers can supply a stable pin identifier and resolve it against the current admin’s permissions and store scope. [Search provider contract](src/AdminImprovements/README.md#register-a-provider)

## Media Gallery

The standalone gallery supports browsing, uploading and managing assets. Compatibility modules can add saved collections, card actions and alternate views. [Media Gallery](src/AdminImprovements/README.md#media-gallery)
