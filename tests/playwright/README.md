# Hyvä Admin browser tests

A Playwright suite for the workflows the theme must not break: grids and their row menus, the product page and every product type (the configurations wizard included), the category page, the customer editor, orders and their documents, Stores > Configuration, the shared fields and dialogs, named theme styles, an accessibility smoke check, and one page and one configuration section that deliberately keep Magento's original screen. It drives a running Magento installation through the real menu, controllers and database.

## Prerequisites

- Node.js 20 or newer.
- A disposable Magento Open Source or Adobe Commerce 2.4.6+ installation in **developer mode** with this theme enabled, an English (en_US) admin locale and sample data. Developer mode matters: the theme prints its fallback report (`data-hyva-admin-fallback`) only there, and the specs use it to tell native pages from fallbacks.
- A dedicated administrator with full access who signs in with a username and password (no two-factor prompt). Use an account nobody else is signed in with: the specs change and restore its grid state, and parallel sessions of one account can make Magento answer with errors.
- Data the specs read: more than one page of products including at least one simple product, a category with subcategories, a customer with a default billing address listed first in Customers, and orders with an invoice, a shipment and a credit memo. The configurable product tests need an attribute set with at least two dropdown attributes usable for configurable products (they look for one and skip without it).
- Optionally, for the two fallback specs, a page and a configuration section that fall back on their own (see [Why these fallbacks](#why-these-fallbacks)). Without them the specs force Magento's original screen on stock pages.

## Run

```sh
cd tests/playwright
npm ci
npx playwright install chromium

export HYVA_ADMIN_URL=https://example.test/admin   # the admin sign-in URL
export HYVA_ADMIN_USER=playwright
export HYVA_ADMIN_PASSWORD=...                     # from your shell or CI secrets
npm test
```

| Variable | Purpose |
| --- | --- |
| `HYVA_ADMIN_URL` | Admin sign-in URL, including the backend front name |
| `HYVA_ADMIN_USER`, `HYVA_ADMIN_PASSWORD` | The dedicated test administrator |
| `PLAYWRIGHT_IGNORE_HTTPS_ERRORS` | Optional. `1` for a local certificate the browser does not trust |
| `PLAYWRIGHT_CHANNEL` | Optional. `chrome` uses an installed Google Chrome instead of Playwright's Chromium |
| `HYVA_FALLBACK_PAGE` | Optional. Admin path of a Magento UI listing that falls back to the compatibility shell on its own, as the menu links it (for example `vendor_module/records/`). Replaces the default, Content > Pages opened in the compatibility shell |
| `HYVA_FALLBACK_PAGE_SEARCH_COLUMN` | Optional. Header of a column in the listing that its keyword search matches (`Title` for the default page); without it an override page is checked without the search |
| `HYVA_FALLBACK_CONFIG_SECTION`, `HYVA_FALLBACK_CONFIG_FIELD` | Optional. Id of a Stores > Configuration section that is embedded as Magento's original form, and the posted name of a text field in it (for example `groups[general][fields][label][value]`). Replaces the default, General opened in the compatibility shell, and checks the `embedded` fallback |

Run one spec with `npm test -- grid` (any part of the file name: `npm test -- product-types`), one test with `npm test -- -g "Move to"`, and list the tests with `npm run test:list`. The suite takes about five and a half minutes; tests run one at a time and each takes under a minute. The admin signs in once per worker and the session is reused. A test fails on any uncaught script error on the pages it visits. Failure screenshots and the HTML report go to `test-artifacts/` (ignored by git); open the report with `npx playwright show-report test-artifacts/report`. Screenshots show admin data. Traces are off because they would record the typed password; add `--trace on` when you need one on a private machine.

## What the specs check

| Spec | Checks |
| --- | --- |
| `accessibility.spec.cjs` | Plain DOM checks (no extra dependency) on the products grid, a simple product, the category page, the orders grid and an order: no duplicate ids, every visible control and every dialog has a name. The configurable product page is checked in `product-types.spec.cjs`. |
| `grid.spec.cjs` | Catalog > Products renders natively; keyword search narrows the records and Clear all restores them with one unfiltered request and an empty search box, even with more text typed but not yet sent; sorting by ID twice reverses the order; Next and Previous page; a row opens its product. Sales > Orders: the menu of a cancellable order, Resend confirmation and Cancel order… ask first and are dismissed (nothing is sent). Puts the grid's search, sort and page back afterwards. |
| `grid-row-menus.spec.cjs` | Row "⋯" menus: shown on hover and focus, reached with Tab, opened with Enter, End and wrapping arrows, closed with Escape (focus returns) or Tab; every row action inside the menu on CMS pages and blocks, Delete last; Customers' Delete asks first and sends nothing when dismissed with Cancel or Escape; product Type and Visibility icons with their tooltip. |
| `product-page.spec.cjs` | On a throwaway product: Visibility toggles posting `product[visibility]`; the inline Categories tree (search, keyboard, chips, posted ids); Related products and up-sells posted as `links[…]`; tier prices; the Hyvä CMS description row (skips without Hyvä CMS). |
| `product-types.spec.cjs` | Bundle (option dialog, Manage products, an option without items blocking the save, keyboard reorder of options and items, quantities), grouped (Manage products, Cancel, quantities, reorder) and downloadable (file and preview by link, access, edit) products, each compared with what Magento's form posts. Configurable: Create configurations through all four steps and saved variants, the posted variation matrix with one image for every variant (the upload is answered by the test), a repeated SKU stopped in Review with nothing saved, Edit configurations adding a value to a saved product, and New option and Add value. |
| `category-page.spec.cjs` | The category tree by keyboard with the open category current; the Add menu's subcategory and new catalogue; Move to… by keyboard, posting Magento's move request (intercepted); a save without changes posting the loaded values. |
| `orders.spec.cjs` | Read-only. Shipment and credit memo pages show their order's tab row with their own tab current; an order's Comments tab is a panel of the same document and opens from a link; the orders grid row menus match each order's state (no Cancel on complete, closed or cancelled orders, no Resend on cancelled ones, the packing slip exactly when the order has a shipment). New Shipment either prints other modules' blocks beside Submit as plain markup, with self-contained scripts allowed without a policy violation (Mollie's partial shipment warning shows when a quantity changes), or reports the block that needs scripts (`needs`). Create Order offers a payment method without a form of its own (Hyvä POS's, for one) natively and posts only `payment[method]` for it, then reaches Review; the submit is intercepted and the draft emptied again (skips without such a method). |
| `customer.spec.cjs` | On throwaway customers: a changed Tax/VAT Number saves and survives a reload, the email is unchanged. A save Magento rejects (another customer's email) comes back natively with the error, the entered first name, Tax/VAT Number and email, "Unsaved changes" and the stored name in the heading, then saves once the email is put back; a new customer with a taken email comes back as the native new-customer form with its values. Deletes the customers afterwards. |
| `customer-order.spec.cjs` | An order opened from Sales > Orders shows its number, items, totals and customer natively. Create Order on a customer's Orders tab reaches the native create-order screen (choosing a store view when asked), adds a product and shows the customer's name in the billing address step; then removes the product again. It does not place the order: an order, its documents and stock reservations cannot be removed afterwards, so placing one is not repeatable on shared data. The order's document tabs: one document is a link to its page, several a list. |
| `product-form.spec.cjs` | The first product opens natively, a change shows "Unsaved changes" and enables Save, a changed Meta Keywords value saves and survives a reload, and the name, SKU and price posted with it are unchanged. Restores the original value. |
| `post-parity.spec.cjs` | Read-only. The first product on the first store view posts, like Magento's form, each field on "Use Default Value" with its value and `use_default[…]=1`, the flag of every other field with the box, and each name once. The save is intercepted. |
| `rejected-save.spec.cjs` | A throwaway simple product, saved with another product's URL key, comes back from Magento's rejection natively with the error, its edited name, price and URL key, and "Unsaved changes"; with its own URL key back, the same edits save and survive a reload. Deletes the product afterwards. |
| `configuration.spec.cjs` | Stores > Configuration > General renders natively; a changed Store Hours of Operation saves and survives a reload (restored afterwards). The scope switcher opens the section for a website, where the field is inherited and read-only, and switches back to the default scope. Leaving with unsaved changes asks in the shared dialog: Stay, Discard, and Save, which goes on only once the save came back without an error (the save is answered by the test). |
| `leave-dialog.spec.cjs` | Read-only. The shared "Leave with unsaved changes?" dialog: a clean product page leaves without it; an edited product asks on a menu link (Stay and Escape keep the page and the edit, a Ctrl or ⌘ click opens a new tab without asking, Discard goes and the next page says "Changes discarded"), saves first and goes on only when the save comes back clean, and stays where a refused save lands; the product's store view switch and a Quick Search result ask too. A new CMS page with a typed title, a category, a customer (Save, then on) and a customer group (a PHP form) ask. Every save is answered by the test, nothing is stored. |
| `shared-components.spec.cjs` | The colour field (typed hex code, picker by keyboard, Escape, the posted swatch value), the date picker (a range chosen by keyboard and posted, a typed impossible date explained), the file field (row with name, type and size; Remove), dialog focus (starts inside, stays inside on Tab and Shift+Tab, returns to the opener), sortable lists (Space, arrows, Escape, the posted order) and the width list box of Hyvä Checkout's address fields (skips without Hyvä Checkout). Every save is intercepted. |
| `layout-stability.spec.cjs` | Read-only. The first product, the category page and Stores > Configuration load without a layout shift (CLS under 0.01, shifts after input excluded), and the product's scope switcher menu shows under its trigger in every painted frame from the first. |
| `theme-styles.spec.cjs` | `window.hyvaAdminStyles` resolves every named style the page prints, an element carries one, and an unknown name falls back and warns once. |
| `fallback-page.spec.cjs` | Content > Pages opened with `hyva_admin_compatibility=1` (or the `HYVA_FALLBACK_PAGE` listing) reports the `compatibility-shell` fallback, keeps the Hyvä navigation around it, and Magento's own listing loads its rows and answers a keyword search (cleared afterwards). |
| `fallback-configuration.spec.cjs` | Stores > Configuration > General opened with `hyva_admin_compatibility=1` reports the `compatibility-shell` fallback and posts a changed Store Name through Magento's original form and save; with `HYVA_FALLBACK_CONFIG_SECTION`, that section reports the `embedded` fallback, shows Magento's original section form in a frame, and posts a changed `HYVA_FALLBACK_CONFIG_FIELD` value. The save is intercepted, nothing is stored. |
| `category-merchandiser.spec.cjs` | Adobe Commerce Visual Merchandiser: a category save posts the merchandiser fields only once the merchandiser was worked in (skips without it). |

## What the specs may change

A test never saves sample records or orders. It either intercepts the save (`capturePost()` and `captureProductSave()` in `fixtures.cjs` capture the request with `page.route` and abort it, then compare named fields: other fields may be added by modules) or works on records it creates itself. Those are throwaway records whose name, SKU or code starts with `claude-tmp-` (`throwawayName()`), created by the spec and deleted in its `afterAll` (`deleteProducts()`, and the product attribute the configurable "New option" test creates). A run that is interrupted can leave some behind: search Catalog > Products for `claude-tmp-` and delete them.

A write guard in `fixtures.cjs` enforces this. Every test's browser context aborts each request to the installation that could change stored data (any method but GET, HEAD and OPTIONS), except sign-in and read-only admin requests such as grid data, grid views, validation and order-creation blocks. A test lets writes through only for records it created, with `allowWrites(page, matcher)`, for example `throwawayPost()` for a save whose SKU or email starts with `claude-tmp-`. A blocked write fails the test. After an intercepted save the browser is left on the aborted request, so open the page again with a new navigation: `page.reload()` would send the save again.

Magento removes a deleted product's source items (`inventory_source_item`) asynchronously, through the `inventory.source.items.cleanup` queue. Where no consumer runs, run it once after the suite: `bin/magento queue:consumers:start inventory.source.items.cleanup --max-messages=1000`.

## Editions and optional modules

The suite runs on Magento Open Source and Adobe Commerce. A test skips itself, with the reason in the report, when the page it needs is not there, decided from the page and never from an edition flag: an optional module missing from the menu (`openFromMenuIfPresent()`), Hyvä CMS or Hyvä Checkout not installed, a Commerce variant of a page (Visual Merchandiser instead of the products summary, content staging instead of Scheduled design update or the product's date pairs, where the typed-date check uses a new customer's date of birth instead), or no record in the state the test needs (no attribute set for configurable products, no shipment, no cancellable order). Pages are opened through their menu link (also where it addresses the controller through Magento's admin route, as Adobe Commerce's `admin/cms_page/` does for `cms/page/`), or any link to them on the page, so the secret key stays valid where a page sits under another menu group.

Restoring an empty configuration value leaves an empty row in `core_config_data`, and the create-order check leaves an empty, inactive admin quote that Magento's quote cleanup removes; neither changes behaviour.

## Why these fallbacks

Both specs guard what a merchant gets when the translation layer does not render a screen: Magento's original page, working inside the Hyvä shell. Magento's own menu pages and configuration sections render natively, so by default the specs force the original screen with `hyva_admin_compatibility=1`. A native page uses that same address to hand a workflow over to Magento's page (`OriginalPage::getCompatibilityUrl()`): the theme then selects Magento's page inside the compatibility shell and reports `compatibility-page-requested` or the reason the page would not render. That runs on every installation, but it does not exercise the automatic decision to fall back.

The theme has no address that embeds a configuration section it can render, so the `embedded` fallback (Magento's section form in a frame inside the Hyvä configuration page) is checked only with an override. For an automatic fallback, set the environment variables to targets from other modules installed on the test installation:

- A page: a Magento UI listing with something the layer does not read and no adapter declares, such as a toolbar button that posts through its own button configuration. It stays in the compatibility shell.
- A section: one with a custom field renderer that has its own markup and posted rows. A renderer like that needs a declared adapter, so the section stays embedded.

Open the candidate in developer mode and read the `data-hyva-admin-fallback` report on the page's fallback diagnostics script: `mode` must be `compatibility-shell` for the page and `embedded` for the section. If a target becomes native (a compatibility adapter is added), pick another one.
