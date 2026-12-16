# Hyvä Admin

> **Alpha:** Hyvä Admin is currently in alpha. Breaking changes will happen before a stable release. See [Alpha status](#alpha-status).

Hyvä Admin gives Magento a native admin shell and translates Magento's own grids, forms and Configuration sections into it. Magento continues to own permissions, data preparation and saves. When a page needs a control the translator cannot render, the original Magento page remains available.

| Module | Responsibility |
| --- | --- |
| `Hyva_AdminFoundation` | Selects the admin theme for each request, resets stock layouts, holds the route registry, builds the admin stylesheet and reports why a page was not rendered natively. |
| `Hyva_AdminShell` | Registers the `Hyva/admin` theme and renders navigation, the header and footer, the sign-in pages, Appearance, Needs attention and the shared Tailwind and CSP-compatible Alpine controls. |
| `Hyva_AdminCompatibility` | Translates Magento's existing grids, forms and Configuration sections. Calls the original controllers for saves and actions. |
| `Hyva_AdminImprovements` | Adds [Quick Search, Configuration sidebar search and Media Gallery](src/AdminImprovements/README.md). |
| `Hyva_AdminHyvaGrid` | Styles grids built with the optional [upstream Hyvä Admin grid module](src/AdminHyvaGrid/README.md) and renders their pages natively. |

Hyvä Checkout and Commerce license holders should also install the separate compatibility packages, which adapt the Hyvä Checkout and  Commerce admin features:
- `hyva-themes/magento2-admin-theme-checkout-compat`
- `hyva-themes/magento2-admin-theme-commerce-compat`

## Requirements

- PHP 8.1 or newer.
- Magento Open Source or Adobe Commerce 2.4.6-p15 or newer. Development and testing happen on the 2.4.8 line. 2.4.6 is a supported target: the code is checked by static analysis and unit tests on PHP 8.1 against a 2.4.6-p15 code base, but it has not yet been exercised end to end on a 2.4.6 installation.
- No Node.js. The admin stylesheet is compiled in PHP.
- The standalone Media Gallery needs Magento's Enhanced Media Gallery.

## Alpha status

This is an alpha release. Expect the following:

- Coverage is partial. A page the translation layer cannot render completely shows Magento's original page instead of a partly translated one, usually inside the Hyvä shell; an unsupported Configuration section shows Magento's original form inside the native Configuration page. [Supported workflows](docs/supported-workflows.md) describes what renders natively.
- Extension points (DI argument names, interfaces, layout handles and containers) can still change before a stable release.
- Reports of why a page was not rendered natively appear only in developer mode.
- With `Hyva_AdminCompatibility` enabled, Magento integrations must use HTTPS callback and identity link URLs, and the OAuth credential POST to the callback is not redirected. This applies whether or not the Hyvä Admin theme is switched on.

## Installation

Require `hyva-themes/magento2-admin-theme` from your configured Composer repository (the version constraint is published with the alpha tag), enable the modules and run your normal deployment steps for the application mode and admin locales:

```sh
composer require hyva-themes/magento2-admin-theme
bin/magento module:enable Hyva_AdminFoundation Hyva_AdminShell Hyva_AdminCompatibility Hyva_AdminImprovements Hyva_AdminHyvaGrid
bin/magento setup:upgrade
bin/magento config:set admin/hyva_admin/enabled 1
bin/magento setup:di:compile                                       # production mode
bin/magento setup:static-content:deploy -f --area adminhtml en_US
bin/magento hyva:admin:layout:prewarm
bin/magento cache:clean config layout block_html
```

Hyvä Admin is disabled until `admin/hyva_admin/enabled` is `1`. Enable it before static-content deployment: the deployment then also builds the admin stylesheet. Otherwise the first admin page builds it. After signing in, open a supported page and compare it with **Original Magento page** in the footer. To switch Hyvä Admin off, set `admin/hyva_admin/enabled` to `0` and clean the same caches.

`hyva:admin:layout:prewarm` writes the rewritten stock layout files under `var/hyva-admin/layout`, so the first request does not have to. With several web nodes, share `pub/static/_cache/admin` and Magento's deployed static version between them, or build the stylesheet during deployment.

## Settings

The settings are under **Stores → Configuration → Advanced → Admin → Hyvä Admin**, at default scope only.

| Path | Default | Purpose |
| --- | --- | --- |
| `admin/hyva_admin/enabled` | `0` | Switches Hyvä Admin on for signed-in admin users. |
| `admin/hyva_admin/theme` | `Hyva/admin` | The admin theme to use: `Hyva/admin` or a [child theme](docs/child-theme.md). It overrides Mage-OS's **Admin Design** theme, which then applies only to pages Hyvä Admin opens in the original admin and no longer lists Hyvä Admin themes. |
| `admin/hyva_admin/native_handles` | empty | Full action names, one per line or separated by commas, whose plain PHTML pages render in the Hyvä Admin shell. See [Hyvä Admin Shell](src/AdminShell/README.md). |

In `app/etc/env.php`, `hyva_admin/styles/deploy_themes` lists the admin themes static-content deployment builds a stylesheet for, without reading the database. An empty array turns the deployment build off.

## Commands

| Command | Purpose |
| --- | --- |
| `bin/magento hyva:admin:build [--theme Vendor/theme]` | Builds the admin stylesheet for `Hyva/admin` or the given child theme and prints any compile error in full. `hyva:admin:styles:build` is an alias. |
| `bin/magento hyva:admin:layout:prewarm` | Writes the rewritten stock layout files for the `Hyva/admin-reset` theme. |
| `bin/magento hyva:admin:styles:list ["<pattern>"]` | Lists the named styles a theme or module can override, with their classes. [Find a name](docs/theme-styles.md#find-a-name) |

## Troubleshooting

- **Pages are unstyled, or a new Tailwind class has no effect.** Run `bin/magento hyva:admin:build` (add `--theme` for a child theme) to see the compile error. A build failure also appears under **Needs attention**. A class only exists when a file listed in a module's `view/adminhtml/tailwind/hyva-admin.json` manifest uses it as a complete class name. [Admin styles](src/AdminShell/view/adminhtml/tailwind/README.md)
- **An edited JavaScript or CSS file under `view/adminhtml/web` does not change.** The browser or `pub/static` still serves the old copy. In developer mode, remove the module's folder under `pub/static/adminhtml/Hyva/*/*/` and reload. In production, run static-content deployment again, which also publishes a new deployed version.
- **Static files 404 or come from an old checkout after you moved or switched a package checkout.** In developer mode Magento publishes static files as symlinks to the checkout that first served them. Remove `pub/static/adminhtml/*` and reload. The first request after that can render unstyled while Magento publishes the files again; reload once more.
- **Static URLs break after you edit `pub/static/deployed_version.txt` by hand.** Magento uses the file's content as the version in every static URL without trimming it, so it must not end in a newline.
- **A new module, plugin or constructor argument has no effect.** In production mode run `bin/magento setup:di:compile`. In developer mode remove the stale files in `generated/code` and `generated/metadata`. Then clean the `config` cache.
- **A layout or template change does not show.** Clean the `layout`, `block_html` and `full_page` caches. Native layout files must be named `hyva_<handle>.xml`.
- **A page or Configuration section shows Magento's original screen.** In developer mode the fallback report names the route, the presentation and the reasons. [Diagnose a page that falls back](docs/architecture.md#diagnose-a-page-that-falls-back)

## Testing

Unit tests run with Magento's unit test bootstrap; the Playwright suite runs from a checkout against a developer-mode installation. [Tests](docs/start-maintainers.md#tests) has the commands and the rule for what belongs in each suite, and [tests/playwright/README.md](tests/playwright/README.md) what each spec checks.

## Developer guides

[The developer documentation index](docs/README.md) lists every guide, grouped as start here, building on the admin, reference and maintaining, with when to read each. Start with [Start here: third-party developers](docs/start-third-party.md) or [Start here: maintainers](docs/start-maintainers.md). Upgrading from `v4`: [What changed in this release for extension developers](docs/changes-for-extension-developers.md).

## Security

Report vulnerabilities as described in [SECURITY.md](SECURITY.md).
