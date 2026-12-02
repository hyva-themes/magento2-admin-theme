# Admin styles

When loading separate stylesheets, Admin loads module fragments and any page-specific stylesheets before the main Shell stylesheet. Shell rules take priority over matching fragment rules in the same cascade layer. The `Hyva_AdminDashboardWidgetCompatibility` styles use the same manifest below.

A companion with a `view/adminhtml/layout/hyva_*.xml` file contributes its admin layout XML, UI component XML and template utilities to the native aggregate automatically. To add custom CSS or ship a compiled fallback fragment, register its CSS in `view/adminhtml/tailwind/hyva-admin.json`.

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

Static-content deployment builds native CSS with PHP for the enabled admin theme. Use `bin/magento hyva:admin:styles:build --theme Vendor/theme` for a manual build. A command without a theme builds `Hyva/admin`. Select the locked Node compiler with `--engine=node` and add `--install` to install its dependencies. Existing invocations with `--install` alone select Node. The command compiles the declared sources together, generating the utilities once and preserving component rules. Deploy `pub/static/_cache/hyva-admin` to each application node. When the aggregate is missing or stale, native Admin pages use the shipped styles and show a warning under Needs attention.

## Build a companion stylesheet

For the Items companion, use the manifest above, put your source in `view/adminhtml/tailwind/module.css` and keep the templates using your classes under `view/adminhtml/templates`. For example, add a class to the reference cell and define its rule in the module source.

```css
@layer components {
    .vendor-items-reference {
        color: var(--color-ink);
        font-variant-numeric: tabular-nums;
    }
}
```

From the Magento project root, build the fragment with the host toolchain. Use Node 20 or later. The second command writes the file named in the manifest, in this example `view/adminhtml/web/css/module.css`.

```sh
npm --prefix vendor/hyva-themes/magento2-admin-theme/src/AdminShell/view/adminhtml/tailwind ci --ignore-scripts
npm --prefix vendor/hyva-themes/magento2-admin-theme/src/AdminShell/view/adminhtml/tailwind run build -- "$PWD/app/code/Vendor/ItemsHyva"
```

Ship the compiled file with the source and manifest. Magento can serve the separate stylesheet as soon as static assets are deployed. For utilities, declare complete class names in a scanned template, XML, JS or PHP file. A class assembled from dynamic strings needs an explicit complete candidate in a scanned source. The build scans the selected admin child and its ancestors for utilities in layouts, page layouts, UI components and templates. Custom child stylesheets can load through layout XML. Paths in a module manifest must resolve inside that module.

## What the merge produces

1. The registry discovers companion scan paths and reads manifests from enabled Magento modules in module order and places the Shell host first. It checks the schema and the existence of the compiled fragment. The fingerprint includes each manifest, source, compiled asset, declared extra input and scanned file.
2. `hyva:admin:styles:build` produces a temporary input with the host and module CSS imports and their Tailwind scan paths. Tailwind compiles those inputs together, so shared utilities are generated once. The builder checks that the source fingerprint still matches after compilation.
3. The command publishes `styles-<css-hash>.css` and `manifest.json` under `pub/static/_cache/hyva-admin/<fingerprint>/`. Deploy both files and the matching module sources on each node. Development mode verifies the source and CSS hashes before using the aggregate. Production selects an immutable file by Magento content version, admin theme and enabled module list. It checks the published size. Additional page assets can still load separately.
4. Automatic utility discovery for companions without a shipped fragment takes effect when the aggregate is published. A missing or stale aggregate selects the shipped fragment URLs followed by page-specific styles and the Shell host. The compatibility shell requests its adjusted host stylesheet. New module utilities needed there must have a shipped fragment. Use module-specific selectors and named cascade layers so both forms of delivery produce the intended result.

To check a release, open a native page's Network panel and inspect the requested stylesheet. Verify a module-specific selector in the aggregate, then check a compatibility-shell page for `admin-compatibility.css`. If a fragment is missing, check that the module is enabled, the manifest names the deployed file and Magento's log has no invalid-manifest warning. If a utility is missing, check its complete class name and scan path before rebuilding. [Registry](../../../../AdminFoundation/Model/Style/Registry.php) · [Builder](../../../../AdminFoundation/Model/Style/Builder.php)

## Deployment scope

The post-deployment hook runs once after a successful admin-area CSS deployment. It respects area and theme includes and excludes, and skips dry runs and version-only refreshes. For database-free deployment, declare `hyva_admin/styles/deploy_themes` as an array of admin theme codes in `app/etc/env.php`. An empty array disables the hook. Set `hyva_admin/styles/engine` to `node` to use Node in this hook. Both compilers read the same inputs.

Deploy the whole `pub/static/_cache/hyva-admin` directory, including its `releases` pointers. A frontend-only deployment or version-only refresh with a new global content version deliberately drops the previous production selection. To restore the native aggregate for that release, run the admin CSS build. Until it is published, Magento loads the shipped fragments and the shell styles. A scan-only module then has the utilities shipped by the host and other enabled fragments.
