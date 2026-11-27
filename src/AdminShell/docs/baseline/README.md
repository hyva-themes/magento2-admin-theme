<!--
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */
-->

# Stock catalog baseline

Captured in Chromium on the Mage-OS 4.0.0 instance with the configured `Hyva/commerce` admin theme, Hyvä Commerce 1.4.1, and Koti sample data. The observations include page readiness, request counts, and encoded JavaScript and CSS bytes from a single run with fresh browser contexts. Each screen uses its own readiness marker. [Browser observations](observations.json)

| Workflow | Readiness marker and sample data |
| --- | --- |
| Catalog → Products | Edit links render in `product_listing`. Atlas Pouf is a simple Furniture product with quantity 100 and Default Stock salable quantity 100. The grid includes saved views, column controls, filters, bulk actions, and Commerce extension columns. |
| Stores → Attributes → Attribute Set | The PHP block grid renders attribute set rows. The Accessories row opens the original edit controller. |
| Product edit | The visible product name field renders for Atlas Pouf, ID 1, Furniture attribute set 9, in All Store Views. [Save payload](product-save.json) |
| Category edit | The category tree reaches Living Room, ID 3. The visible category name field renders on that edit route. [Save payload](category-save.json) |

The payloads capture the original multipart POSTs. Fields are stored as ordered name/value pairs to preserve nested keys and repeated entries. The captures omit admin URL keys and redact the form key. The browser intercepted both POSTs before Magento received them.

## Products renderer comparison

Each browser sample loaded the same first 20 Products rows. The median uses three Chrome runs per renderer with the browser cache disabled and the application caches warm. The browser intercepted write requests during the comparison.

| Initial Products load | Hyvä Admin | Original Magento |
| --- | ---: | ---: |
| Time to usable grid controls | 572 ms | 6,496 ms |
| Browser requests | 26 | 249 |
| Encoded JavaScript and CSS | 68,773 bytes | 1,081,253 bytes |
| Database queries during the initial PHP render | 305 | 351 |
| Initial HTML before compression | 848,398 bytes | 178,078 bytes |

Browser measurements include the resources and requests needed for usable controls. The database counts come from three separately profiled initial Products renders in Magento CLI, covering theme selection, controller execution, and response rendering. The HTML figures are raw response sizes.

## Attribute Sets renderer comparison

Both renderers loaded the same nine attribute sets, including Accessories. Each browser run waited for the rows and Add Attribute Set control to become usable. The original grid also waited for its JavaScript controller to initialize. The median uses three Chrome runs per renderer with the browser cache disabled and Magento caches warm. The database and raw HTML figures come from three separate CLI renders per renderer.

| Initial Attribute Sets load | Hyvä Admin | Original Magento |
| --- | ---: | ---: |
| Time to usable grid controls | 538 ms | 3,523 ms |
| Browser requests | 19 | 165 |
| Encoded JavaScript and CSS | 73,597 bytes | 1,081,488 bytes |
| Database queries during the initial PHP render | 65 | 112 |
| Initial HTML before compression | 258,546 bytes | 88,039 bytes |

## Product and Category editor comparison

The paired measurements use Atlas Pouf (ID 1) and Default Category (ID 2) in Default Config on the current Mage-OS installation. Each figure is a median of three Chrome runs per editor with browser cache disabled and Magento caches warm. Readiness requires both the name input and Save control to be visible and enabled after first contentful paint. Request counts cover the initial load until activity settled. The browser intercepted admin writes after login, including one original Category request in each run. Query counts and raw HTML sizes come from separate initial CLI renders.

| Initial editor load | Product Hyvä Admin | Product original | Category Hyvä Admin | Category original |
| --- | ---: | ---: | ---: | ---: |
| Visible and enabled name and Save controls | 670 ms | 3,412 ms | 1,273 ms | 5,356 ms |
| Browser requests | 43 | 399 | 30 | 344 |
| Encoded JavaScript and CSS | 300,077 bytes | 1,585,189 bytes | 99,889 bytes | 1,683,047 bytes |
| Database queries during initial PHP render | 346 | 379 | 132 | 177 |
| Initial HTML before compression | 940,963 bytes | 737,269 bytes | 470,042 bytes | 527,684 bytes |
