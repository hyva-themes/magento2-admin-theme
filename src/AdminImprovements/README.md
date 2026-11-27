<!--
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */
-->

# Hyvä Admin Improvements

Open Quick Search from the admin menu or with **Ctrl+K** / **⌘K**. **Everything** shows matching menu destinations and settings first, with a small set of matches from each record and action provider. Select a category to search more fields and see more matches. **Content** combines CMS pages and blocks. Use the store-view selector to scope records and Configuration links.

**Orders to ship** opens a filtered Orders grid. **Actions** includes shortcuts to Magento workflows such as creating records or managing indexers. **Flush Magento Cache** requires confirmation and applies to all store views.

## Register a provider

Implement `Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface` and register the model in your module's `etc/adminhtml/di.xml`. Add `Hyva_AdminImprovements` to your module's sequence.

```xml
<type name="Hyva\AdminImprovements\Model\QuickSearch\Search">
    <arguments>
        <argument name="providers" xsi:type="array">
            <item name="vendor_returns" xsi:type="object">Vendor\Returns\Model\QuickSearch\Returns</item>
        </argument>
    </arguments>
</type>
```

- `getCategory()` supplies a lowercase ID such as `returns`. To add results to an existing category, use its ID and label. Use `content` and **Content** for other content providers. `all` is reserved for **Everything**.
- `getLabel()` returns the translated category label as a string. `isAllowed()` checks the current admin's permissions.
- `search(SearchContext $context)` returns an array of `SearchResult` objects. Use `SearchResult::link($title, $signedAdminUrl, $contextLabels, $typeLabel)` for a destination.
- An empty query requests suggestions. Use narrow, indexed record matches in **Everything** and reserve broader queries for `$context->deep`. Apply `$context->limit` to the query and honor `$context->storeId` and `$context->websiteId` wherever the data is scoped. A null store ID requests all records the current admin can access.

To omit a tab while keeping its results in **Everything**, register the category ID in the `hiddenCategories` array on `Search`. The Navigation and Settings providers use this configuration.

See [Orders to ship](Model/QuickSearch/Provider/OrdersToShip.php) for a shortcut and [Order search](Model/QuickSearch/Provider/OrderSearch.php) for a record provider.

## Register an action

Implement `Hyva\AdminImprovements\Api\QuickSearch\SearchActionInterface`. Register the model with a unique ID in the `actions` array on `Hyva\AdminImprovements\Model\QuickSearch\Actions`, then return `SearchResult::action($title, $actionId, $contextLabels, $typeLabel)` from a provider. The [built-in registrations](etc/adminhtml/di.xml) wire up both parts.

`getConfirmation()` supplies the review text. `execute(SearchContext $context)` receives the selected store scope and returns the translated success message. Use `global: true` on `SearchResult::action()` for operations that affect all store views. Quick Search runs actions through an authenticated POST with Magento's form key and checks `isAllowed()` again before execution. Check any additional permissions required for the selected scope before making changes.

The Configuration sidebar uses the same setting search model and retains its existing scope and payment-country handling.

## Media Gallery

Open **Content → Media Gallery** when Magento's Enhanced Media Gallery is enabled. Favourites and recent images and folders are saved per admin. Move images to Trash to restore them within seven days. Magento's cron purges expired archives.

Drop images onto the gallery or into **Upload Images** to review the filenames and destination before uploading. Select images using checkboxes, Shift-click, or a selection box drawn between cards. Arrow keys move focus, Shift+arrow selects a range, and Ctrl+A or Cmd+A selects the current page when an image has focus. Selections carry across pages.

Folder deletion checks for changes before submitting to Magento, protects configured roots and similarly named folders, and returns to the parent folder. The gallery uses Magento's signed actions and permissions.
