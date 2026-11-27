# Hyvä Admin Improvements

Open Quick Search from the admin menu or with **Ctrl+K** / **⌘K**. **All** returns a small set of matches across orders, products, customers, CMS pages and blocks, settings, menu destinations, and actions. Select a category to search more fields and see more matches. Use the store-view selector to scope records and Configuration links. **Orders to ship** opens a filtered Orders grid. **Flush Magento Cache** affects all store views and opens a confirmation dialog.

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

- `getCategory()` supplies a lowercase ID such as `returns`. To add results to an existing category such as `orders`, use its ID and label. `all` is reserved for the combined search.
- `getLabel()` returns the translated category label as a string. `isAllowed()` checks the current admin's permissions.
- `search(SearchContext $context)` returns an array of `SearchResult` objects. Use `SearchResult::link($title, $signedAdminUrl, $contextLabels, $typeLabel)` for a destination.
- An empty query requests suggestions. Use narrow, indexed matches in **All** and reserve broader queries for `$context->deep`. Apply `$context->limit` to the query and honor `$context->storeId` and `$context->websiteId` wherever the data is scoped. A null store ID requests all records the current admin can access.

See [Orders to ship](Model/QuickSearch/Provider/OrdersToShip.php) for a shortcut and [Order search](Model/QuickSearch/Provider/OrderSearch.php) for a record provider.

## Register an action

Implement `Hyva\AdminImprovements\Api\QuickSearch\SearchActionInterface`. Register the model with a unique ID in the `actions` array on `Hyva\AdminImprovements\Model\QuickSearch\Actions`, then return `SearchResult::action($title, $actionId, $contextLabels, $typeLabel)` from a provider. The [built-in registrations](etc/adminhtml/di.xml) wire up both parts.

`getConfirmation()` supplies the dialog text. `execute(SearchContext $context)` receives the selected store scope and returns the translated success message. Quick Search runs actions through an authenticated POST with Magento's form key and checks `isAllowed()` again before execution. Check any additional permissions required for the selected scope before making changes.

The Configuration sidebar uses the same setting search model and retains its existing scope and payment-country handling.
