# Hyvä Admin browser tests

A small Playwright suite for the workflows the theme must not break: a native grid, the product and customer editors, orders, Stores > Configuration, and one page and one configuration section that deliberately keep Magento's original screen. It drives a running Magento installation through the real menu, controllers and database.

## Prerequisites

- Node.js 20 or newer.
- A disposable Magento 2.4.6+ or Mage-OS installation in **developer mode** with this theme enabled, an English (en_US) admin locale and sample data. Developer mode matters: the theme prints its fallback report (`data-hyva-admin-fallback`) only there, and the specs use it to tell native pages from fallbacks.
- A dedicated administrator with full access who signs in with a username and password (no two-factor prompt). Use an account nobody else is signed in with: the specs change and restore its grid state, and parallel sessions of one account can make Magento answer with errors.
- Data the specs read: more than one page of products including at least one simple product, a customer with a default billing address listed first in Customers, at least one order, and at least one inventory reservation.
- Optional modules for the two fallback specs, which skip themselves when the module is missing:
  - Mage-OS Inventory Reservations Grid (Catalog > Inventory > Reservations) for `fallback-page.spec.cjs`.
  - Mage-OS AI Base (Stores > Configuration > Mage-OS > AI Configuration) for `fallback-configuration.spec.cjs`.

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

Run one spec with `npm test -- grid`, list the tests with `npm run test:list`. The suite takes about a minute and a half; tests run one at a time. Failure screenshots and the HTML report go to `test-artifacts/` (ignored by git); open the report with `npx playwright show-report test-artifacts/report`. Screenshots show admin data. Traces are off because they would record the typed password; add `--trace on` when you need one on a private machine.

## What the specs check

| Spec | Checks |
| --- | --- |
| `grid.spec.cjs` | Catalog > Products renders natively; keyword search narrows the records and clearing it restores them; sorting by ID twice reverses the order; Next and Previous page; a row opens its product. Puts the grid's search, sort and page back afterwards. |
| `product-form.spec.cjs` | The first product opens natively, a changed Meta Keywords value saves and survives a reload, and the name, SKU and price posted with it are unchanged. Restores the original value. |
| `rejected-save.spec.cjs` | A throwaway simple product, saved with another product's URL key, comes back from Magento's rejection natively with the error, its edited name, price and URL key, and "Unsaved changes"; with its own URL key back, the same edits save and survive a reload. Deletes the product afterwards. |
| `customer.spec.cjs` | The first customer opens natively from the grid, a changed Tax/VAT Number saves and survives a reload, the email is unchanged. Restores the original value. |
| `customer-order.spec.cjs` | An order opened from Sales > Orders shows its number, items, totals and customer natively. Create Order on a customer's Orders tab reaches the native create-order screen (choosing a store view when asked), adds a product and shows the customer's name in the billing address step; then removes the product again. It does not place the order: an order, its documents and stock reservations cannot be removed afterwards, so placing one is not repeatable on shared data. |
| `configuration.spec.cjs` | Stores > Configuration > General renders natively; a changed Store Hours of Operation saves and survives a reload (restored afterwards). The scope switcher opens the section for a website, where the field is inherited and read-only, and switches back to the default scope. |
| `fallback-page.spec.cjs` | Catalog > Inventory > Reservations reports the `compatibility-shell` fallback for its listing, keeps the Hyvä navigation around it, and Magento's own listing answers a keyword search (cleared afterwards). |
| `fallback-configuration.spec.cjs` | Stores > Configuration > AI Configuration reports the `embedded` fallback, shows Magento's original section form in a frame, and saves a changed Raw Usage Retention value through it (restored afterwards). |

Restoring an empty configuration value leaves an empty row in `core_config_data`, and the create-order check leaves an empty, inactive admin quote that Magento's quote cleanup removes; neither changes behaviour.

## Why these fallbacks

Both fallbacks follow from the design rule that the translation layer only renders what it can reproduce, and otherwise keeps Magento's screen:

- Reservations is a stock Magento UI listing whose Clean Reservations toolbar button posts through a button configuration the layer does not read. No adapter declares it, so the page stays in the compatibility shell.
- AI Configuration renders its configured services with a custom field renderer that has its own markup and posted rows. A renderer like that needs a declared adapter, so the section stays embedded.

If either becomes native (a compatibility adapter is added), pick another page or section that still falls back and update the spec.
