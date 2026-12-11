# Hyvä Admin Improvements

Open Quick Search from the admin menu or with **Ctrl+K** / **⌘K**. **Everything** shows matching menu destinations and settings first, with a small set of matches from each record and action provider. Select a category to search more fields and see more matches. **Content** combines CMS pages and blocks. Use the store-view selector to scope records and Configuration links.

**Orders to ship** opens a filtered Orders grid. **Actions** includes shortcuts to Magento workflows such as creating records or managing indexers. **Flush Magento Cache** requires confirmation and applies to all store views.

[Quick Search](../../docs/quick-search.md) describes providers that need no PHP, self-describing actions, ordering, the rules providers follow and the JSON endpoints.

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
- To support favourites, pass a stable, non-sensitive `pinId` to `SearchResult::link()`. Use an entity ID or a configuration identifier. The browser stores only that identifier and the provider code. On a request with `$context->pinIds`, return matching records with current display data, permissions and store restrictions. Action results use their registered action ID. Providers without pin identifiers continue to supply search results.
- Use `$context->allowedStoreIds` and `$context->allowedWebsiteIds` to filter store-owned data for restricted roles, including **All Store Views**. A null list means unrestricted access. An empty list means no permitted stores.
- An empty query without pin IDs requests suggestions. Use narrow, indexed record matches in **Everything** and reserve broader queries for `$context->deep`. Apply `$context->limit` to the query and honor `$context->storeId` and `$context->websiteId` wherever the data is scoped. A null store ID requests all records the current admin can access.

To omit a tab while keeping its results in **Everything**, register the category ID in the `hiddenCategories` array on `Search`. The Navigation and Settings providers use this configuration.

See [Orders to ship](Model/QuickSearch/Provider/OrdersToShip.php) for a shortcut and [Order search](Model/QuickSearch/Provider/OrderSearch.php) for a record provider.

## Register an action

Implement `Hyva\AdminImprovements\Api\QuickSearch\DescribedSearchActionInterface` and register the model with a unique ID in the `actions` array on `Hyva\AdminImprovements\Model\QuickSearch\Actions`; Quick Search then lists it by its title and keywords. An action that implements only `SearchActionInterface` is registered the same way and needs a provider that returns `SearchResult::action($title, $actionId, $contextLabels, $typeLabel)`. The [built-in registrations](etc/adminhtml/di.xml) wire up both parts.

`getConfirmation()` supplies the review text. `execute(SearchContext $context)` receives the selected store scope and returns the translated success message. Use `global: true` on `SearchResult::action()` for operations that affect all store views. Quick Search runs actions through an authenticated POST with Magento's form key and checks `isAllowed()` again before execution. Check any additional permissions required for the selected scope before making changes.

The Configuration sidebar uses the same setting search model and retains its existing scope and payment-country handling.

## Media Gallery

Open **Content → Media Gallery** when Magento's Enhanced Media Gallery is enabled. The gallery supports image upload, metadata editing, selection and folder management. Compatibility modules can add saved collections through the gallery's `libraries` argument and supply blocks for card actions, folder navigation, header controls and alternate views.

Drop images onto the gallery or into **Upload Images** to review the filenames and destination before uploading. Select images using checkboxes, Shift-click, or a selection box drawn between cards. Arrow keys move focus, Shift+arrow selects a range, and Ctrl+A or Cmd+A selects the current page when an image has focus. Selections carry across pages.

**Filters**, after **Sort by**, opens the same Filters dialog as the grids. Active filters show as chips with **Clear all**, and removing a chip keeps the open folder. Asset details open at full size: the dialog keeps the image's proportions and shows the card's thumbnail until the full image has loaded, so nothing moves. The media picker keeps its own, simpler Filters panel with a count and **Clear filters**.

Folder deletion checks for changes before submitting to Magento, protects configured roots and similarly named folders, and returns to the parent folder. The gallery uses Magento's signed actions and permissions.

The gallery is built from Magento's `standalone_media_gallery_listing`, so filters that modules add to it, such as Adobe Stock's **License Status**, appear without extra code. `Hyva\AdminImprovements\Model\MediaGallery\ListingControls` decides what else the native gallery accepts; anything it doesn't know keeps Magento's original page and is reported in the fallback reasons:

- **Buttons** other than Magento's own are ignored when Magento would not show them (the provider returns no data, or its ACL resource is denied). A button whose panel only the original page has is declared in the `originalButtons` argument with the UI components it needs (`ready`). The native gallery shows it as a link to the original page in the compatibility shell, which presses the button once those components are registered. **Search Adobe Stock** works this way.
- **Overlay columns** (`Magento_Ui/js/grid/columns/overlay`) show their label, such as "Unlicensed", on the image card.
- **Image column components** must be declared in `imageComponents`. A component that adds an action the native gallery doesn't offer names the item field that enables it in `originalActionField`. A page listing such an item opens the original page instead. For example, Adobe Stock's **License** action keeps the original page while an unlicensed Adobe Stock image is listed.
