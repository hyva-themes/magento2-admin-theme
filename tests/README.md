# Tests

The theme has two small suites. Keep them small: add a test when it guards a core workflow or a regression that has happened, not to cover every class.

## PHP unit tests

`src/<Module>/Test/Unit` holds fast unit tests for the core decisions: grid, form and configuration translation, the native-or-fallback route decision, the style build, and the shell's menu and user settings. They use Magento's unit test framework and must run on the PHPUnit versions Magento 2.4.6 to 2.4.8 ship (9.6 to 12), on PHP 8.1 and later: declare data providers with both the `@dataProvider` annotation and the `#[DataProvider]` attribute, and avoid PHPUnit 10+ only helpers such as `createConfiguredStub()`.

From the Magento root, with the theme installed (in a Docker setup, run this inside the PHP container):

```sh
php vendor/bin/phpunit --no-configuration \
    --bootstrap dev/tests/unit/framework/bootstrap.php \
    vendor/hyva-themes/magento2-admin-theme/src/*/Test/Unit
```

Use the package's own path instead of `vendor/hyva-themes/...` when it is installed from a local checkout.

## Browser tests

`tests/playwright` is left out of Composer package archives, so it needs a checkout of this repository. It drives a running developer-mode installation with Playwright: grids and row menus, the product page and product types, the category page, the customer editor, orders and Create Order, Stores > Configuration with its scope switcher, shared fields and dialogs, named styles, an accessibility smoke check, and one page and one configuration section that keep Magento's original screen. See [playwright/README.md](playwright/README.md) for prerequisites, variables and what each spec checks.

```sh
cd tests/playwright
npm ci
npx playwright install chromium
HYVA_ADMIN_URL=https://example.test/admin HYVA_ADMIN_USER=playwright HYVA_ADMIN_PASSWORD=... npm test
```

CI (`.gitlab-ci.yml`) runs the static checks and an admin static-content build, not these suites; run both locally before a release.
