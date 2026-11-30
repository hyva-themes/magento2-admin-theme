<!--
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */
-->

# Admin styles

When loading separate stylesheets, Admin loads module fragments and any page-specific stylesheets before the main Shell stylesheet. Shell rules take priority over matching fragment rules in the same cascade layer. The `Hyva_AdminDashboardWidgetCompatibility` styles use the same manifest below.

Register a module’s CSS in `view/adminhtml/tailwind/hyva-admin.json`.

```json
{
  "schema": 1,
  "source": "view/adminhtml/tailwind/module.css",
  "asset": "css/module.css",
  "scan": ["view/adminhtml/templates"],
  "inputs": []
}
```

`source`, `scan`, and `inputs` are relative to the module root. Use `scan` for directories or files that contain complete utility class names. Use `inputs` for any additional source CSS imports and other files that affect the build. The asset is relative to `view/adminhtml/web`.

Write custom rules under `@layer components` with module-specific class names. Shared colors, typography, and radii live in `theme.css`. Module sources can use shared tokens and Tailwind utilities. Use the manifest to declare scan paths and keep framework imports in the host.

From this directory, install the locked dependencies and rebuild the host CSS and the local Alpine CSP asset.

```sh
npm ci --ignore-scripts
npm run build
```

Pages that keep Magento’s controls load `admin-compatibility.css` instead of the native host or optional aggregate. The build uses the same Tailwind source and adjusts declaration-level `rem` lengths for Magento’s 62.5% root size. The compatibility host loads after the module fragments so its adjusted utilities win when the same class appears in both stylesheets. Breakpoints keep their normal values. The page imports ordinary Magento static stylesheets into a cascade layer between Tailwind’s base reset and Hyvä components and utilities. The shell rolls back this layer on its navigation, header, footer, and dialogs. Magento retains its stylesheet URLs and media rules. Links with attributes such as `integrity` or `crossorigin` keep their original rendering.

In Dark mode, `compatibility-dark.css` applies the active Appearance palette to standard Magento controls, tables, and popups. The same stylesheet covers controls Magento attaches outside the main content area, such as date pickers and modal dialogs.

Build a module’s fragment with `npm run build -- /path/to/module`. Ship the source, manifest, and compiled fragment.

After deploying static content, run `bin/magento hyva:admin:styles:build --install` from the Magento root to merge the native Admin styles. Omit `--install` when the locked dependencies are already installed. The command compiles the declared sources together, generating the utilities once and preserving component rules. Deploy `pub/static/_cache/hyva-admin` to each application node. When the aggregate is missing or stale, native Admin pages use the shipped styles and show a warning under Needs attention.
