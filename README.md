# Hyvä Admin Theme Next
A next-generation Magento admin experience built with Tailwind CSS v4 and Alpine.js.

For more information, see https://docs.hyva.io/

## Package Structure

This is a single composer package (`hyva-themes/commerce-theme-admin-next`) containing three components:

| Directory | Description |
|---|---|
| `src/theme-admin-next-reset/` | Base reset theme — strips Magento's legacy CSS/JS (RequireJS, ExtJS) |
| `src/theme-admin-next/` | Main admin theme — Tailwind-styled templates and layout overrides |
| `src/admin-theme-next-module/` | `Hyva_AdminThemeNext` module — theme detection, layout handle prefixing, view models |

## Installation

### With a license key
See:
* https://docs.hyva.io/hyva-commerce/getting-started/
* https://docs.hyva.io/hyva-commerce/features/cms/installation.html

### For Contributions and for Technology Partners
If you have access to the Hyvä Commerce Admin Theme Next GitLab repository, you can install it in development environments using SSH key authentication.

You can configure the git repositories in your root composer.json and use the repositories directly as git repos beneath your vendor directory.
You can check out tags and branches, make commits and push contributions.

1. Ensure your public SSH key is added to your account on gitlab.hyva.io.

1. Set minimum-stability to `dev` in the Magento composer.json
   ```sh
   composer config minimum-stability dev
   ```

1. Add the Hyvä Admin Theme Next repository to the Magento `composer.json`
    ```sh
    composer config repositories.hyva-themes/commerce-theme-admin-next git git@gitlab.hyva.io:hyva-internal/hyva-commerce-internal/commerce-theme-admin-next.git
    ```

1. Require the `hyva-themes/commerce-theme-admin-next` package using the `dev-main` branch version:
    ```sh
    composer require --prefer-source 'hyva-themes/commerce-theme-admin-next:dev-main'
    ```

1. Run `bin/magento setup:upgrade`

1. Run `bin/magento setup:di:compile`

1. Build the Tailwind CSS:
   ```sh
   bin/magento hyva:config:generate
   npm --prefix vendor/hyva-themes/commerce-theme-admin-next/src/theme-admin-next/web/tailwind/ ci
   npm --prefix vendor/hyva-themes/commerce-theme-admin-next/src/theme-admin-next/web/tailwind/ run build
   ```

1. Select **Hyvä Admin Default** as the active admin theme in **Stores → Configuration → General → Design**.

## Local Development

To watch for CSS changes during development:
```sh
npm --prefix vendor/hyva-themes/commerce-theme-admin-next/src/theme-admin-next/web/tailwind/ install
npm --prefix vendor/hyva-themes/commerce-theme-admin-next/src/theme-admin-next/web/tailwind/ run watch
```

## Documentation
- https://docs.hyva.io/
