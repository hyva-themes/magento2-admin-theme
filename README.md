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

1. Add the Hyvä CMS and base Hyvä Commerce module repositories to the Magento `composer.json`
    ```sh
    composer config repositories.hyva-themes/commerce-module-cms git git@gitlab.hyva.io:hyva-commerce/module-cms.git
    composer config repositories.hyva-themes/commerce-module-commerce git git@gitlab.hyva.io:hyva-commerce/module-commerce.git
    ```

1. Require the `hyva-themes/commerce-module-cms` packages using the `dev-main` branch version:
    ```sh
    composer require --prefer-source 'hyva-themes/commerce-module-cms:dev-main'
    ```
1. Run `bin/magento setup:upgrade`

1. Run tailwind to generate the styles for the Hyvä CMS, replacing `vendor/hyva-themes/magento2-default-theme/web/tailwind/` with the path to your theme's `web/tailwind` folder:
   ```sh
   bin/magento hyva:config:generate
   npm --prefix vendor/hyva-themes/magento2-default-theme/web/tailwind/ ci
   npm --prefix vendor/hyva-themes/magento2-default-theme/web/tailwind/ run build-prod
   ```

#### Additional Setup
See https://docs.hyva.io/hyva-commerce/features/cms/installation.html#additional-setup

## Documentation
- https://docs.hyva.io/hyva-commerce/features/hyva-cms.html
