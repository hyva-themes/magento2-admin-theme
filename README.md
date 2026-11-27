<!--
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */
-->

# Hyvä Admin

Hyvä Admin gives Magento a native admin shell and translates supported Magento grids, forms, and Configuration sections. Magento continues to own permissions, data preparation, and saves. When a page needs a control the translator cannot render, the original Magento workflow remains available.

| Module | Responsibility |
| --- | --- |
| `Hyva_AdminFoundation` | Selects the admin theme and registers reset layouts, assets, and route capabilities. |
| `Hyva_AdminShell` | Renders navigation, the header and footer, and shared Tailwind and CSP-compatible Alpine controls. |
| `Hyva_AdminCompatibility` | Translates Magento's existing grids and forms. Calls the original controllers for saves and actions. |
| `Hyva_AdminImprovements` | Adds [Quick Search, Configuration sidebar search, and Media Gallery](src/AdminImprovements/README.md). |

Install the Composer package and [activate Hyvä Admin explicitly](src/AdminShell/README.md). The modules are distributed together. Extensions can use the shell and compatibility contracts with Improvements disabled.

For module authors, start with the [compatibility guide](src/AdminShell/docs/compatibility-modules.md) and follow the [standalone Magento Open Source example](examples/vendor-item/README.md). The [native form extension guide](docs/form-extensions.md) covers custom fields, validators, layout slots, styles, and native-only routes.

For fixtures and repeatable browser measurements, see the [benchmark guide](tools/benchmark/README.md).

## Media Gallery

The [Media Gallery in Admin Improvements](src/AdminImprovements/README.md#media-gallery) saves favourites and recent images and folders per admin account. Images moved to that admin’s Trash can be restored for seven days. Run Magento’s cron to purge expired archives.

The archive lives under `var/hyva-admin/media-trash`. Keep that directory persistent across deployments and use shared storage accessible to the admin and cron nodes in clustered installations. Back it up alongside the media and database. The built-in Trash uses local filesystem media storage.
