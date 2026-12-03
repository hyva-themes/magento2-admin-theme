# Admin styles

Hyvä Admin compiles one stylesheet per admin theme from the Shell host and every enabled module that takes part. The compiler is [tw-php](../../../../TwPhp/README.md), a PHP port of Tailwind CSS 4.3 bundled with the theme. Node is not needed on the server or by module authors.

## For module authors

A module takes part when it is enabled and has either of these:

- `view/adminhtml/tailwind/module.css`
- a layout file `view/adminhtml/layout/hyva_*.xml`

Its templates, layout XML, UI components, JavaScript and view PHP (`view/adminhtml/{layout,page_layout,templates,ui_component,web/js}`, `view/base/{templates,web/js}`, `Block`, `Ui` and `ViewModel`) are scanned for Tailwind classes. Write complete class names: a class assembled from string fragments is not found. Magento core and other modules are not scanned, because their class names (`grid`, `hidden`, `container`) are also Tailwind utilities.

`module.css` is optional. Use it for rules that utilities cannot express. It can use `@apply`, `@utility`, `@layer` and the admin tokens from `theme.css`, and can `@import` other files from the same folder. Put rules under `@layer components` with module-specific class names.

```css
@layer components {
    .vendor-items-reference {
        @apply text-ink tabular-nums;
    }
}
```

Nothing else is needed: no manifest, no compiled file and no command. After the module is enabled, the next admin page builds a new stylesheet. In developer mode, an edited template or `module.css` is picked up on the next page load.

A module that still ships a `view/adminhtml/tailwind/hyva-admin.json` manifest keeps working: its `source` and `scan` paths are still read, and its compiled `asset` is ignored. Delete the manifest and the compiled file when convenient.

## When the stylesheet is built

- **Static-content deployment** builds it for the enabled admin theme. A failed build is logged and does not fail the deployment. For a database-free deployment, list admin theme codes in `hyva_admin/styles/deploy_themes` in `app/etc/env.php`; an empty array turns the hook off.
- **`bin/magento hyva:admin:build [--theme Vendor/theme]`** builds it on demand and prints the compile error in full. `hyva:admin:styles:build` is an alias.
- **The first admin page without a stylesheet** shows a "Building the admin theme" screen and asks the server to build. When the stylesheet has loaded, the screen fades out. Only signed-in admin users can start a build (`hyva_admin_styles/build/index`, any admin role), and only for `Hyva/admin` or one of its child themes.
- **An outdated stylesheet** (developer mode: a scanned file or module changed; production: a new deployed version) is used straight away while the page asks for a rebuild in the background, then the new stylesheet replaces it.

If a build fails, the error appears under **Needs attention** and pages keep the last stylesheet that built. With no earlier build they use the host stylesheet shipped in `web/css/admin.css`. The same inputs are not built again for a minute.

The sign-in, password reset and two-step verification pages never build anything. They use `web/css/sign-in.css` and `web/css/verification.css`, which ship with the package, so a request from someone who is not signed in cannot start the compiler. The build screen uses `web/css/building.css`, which is written by hand for the same reason.

## What a build produces

One compile produces two files under `pub/static/_cache/hyva-admin/<fingerprint>/`:

- `native-<sha256>.css` for native pages;
- `compat-<sha256>.css` for pages in the compatibility shell, with `rem` lengths in declarations divided by 0.625 for Magento's 62.5% root size. Media and container queries keep their values.

Three small JSON files point to them: `<fingerprint>/manifest.json`, the production release pointer `releases/<key>.json` (keyed by theme, deployed static version and module list) and the theme's last good build `last/<theme hash>.json`. Builds that nothing points to are removed after a day. Failures are recorded in `var/hyva-admin/styles`, next to tw-php's scan cache.

The fingerprint is a hash of every input path with its size and modification time. Production does not compute it on page requests.

## Deployment notes

- `pub/static/_cache/hyva-admin` must be writable for builds on first use. With several application nodes, share it between them (as `pub/static` usually is) or build during deployment.
- A read-only `pub/static` still works when the deployment built the stylesheet. Otherwise pages use the shipped host stylesheet and show the error.

## Rebuilding the shipped stylesheets

The host, compatibility host, sign-in and verification stylesheets in `web/css` are compiled from this folder. After changing `host.css`, `theme.css`, `sign-in.css`, `verification.css` or the Shell templates, rebuild them with PHP:

```sh
php src/AdminShell/view/adminhtml/tailwind/build.php
```

`web/js/alpine-csp.min.js` is a copy of `@alpinejs/csp` 3.17.5 (`dist/cdn.min.js`). Replace it by hand to update Alpine.

[Registry](../../../../AdminFoundation/Model/Style/Registry.php) · [Builder](../../../../AdminFoundation/Model/Style/Builder.php) · [Styles view model](../../../../AdminFoundation/ViewModel/Styles.php)
