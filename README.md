# Hyvä Admin Theme Next
A next-generation Magento admin experience with theme and module components.

For more information, see https://docs.hyva.io/

## Installation

### With a license key
See:
* https://docs.hyva.io/hyva-commerce/getting-started/
* https://docs.hyva.io/hyva-commerce/features/cms/installation.html

### For Contributions and for Technology Partners
If you have access to the Hyvä Commerce CMS GitLab repository, you can install it in development environments using SSH key authentication.

You can configure the git repositories in your root composer.json and use the repositories directly as git repo's beneath your vendor directory. 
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

1. Require the `hyva-themes/commerce-theme-admin-next` packages using the `dev-main` branch version:
    ```sh
    composer require --prefer-source 'hyva-themes/commerce-theme-admin-next:dev-main'
    ```
1. Run `bin/magento setup:upgrade`

1. Run `bin/magento setup:di:compile`

1. Run tailwind to generate the styles for the Hyvä Admin Theme Next, replacing `vendor/hyva-themes/commerce-theme-admin-next/src/theme-admin-next/web/tailwind/` with the path to your theme's `web/tailwind` folder:
   ```sh
   bin/magento hyva:config:generate
   npm --prefix vendor/hyva-themes/commerce-theme-admin-next/src/theme-admin-next/web/tailwind/ ci
   npm --prefix vendor/hyva-themes/commerce-theme-admin-next/src/theme-admin-next/web/tailwind/ run build-prod
   ```

1. You may need to select the Hyvä Admin Theme Next as the default admin theme in the footer dropdown.

## Documentation
- https://docs.hyva.io/
