# Hyvä Admin Improvements

Open Quick Search from the admin menu or with **Ctrl+K** / **⌘K**. **Everything** shows matching menu destinations and settings first, with a small set of matches from each record and action provider. Select a category to search more fields and see more matches. **Content** combines CMS pages and blocks. Use the store-view selector to scope records and Configuration links.

**Orders to ship** opens a filtered Orders grid. **Actions** includes shortcuts to Magento workflows such as creating records or managing indexers. **Flush Magento Cache** requires confirmation and applies to all store views.

[Quick Search](../../docs/quick-search.md) describes how to add a provider (with or without PHP) and an action, ordering, the rules providers follow and the JSON endpoints. [Orders to ship](Model/QuickSearch/Provider/OrdersToShip.php) is an example shortcut and [Order search](Model/QuickSearch/Provider/OrderSearch.php) an example record provider. The Configuration sidebar uses the same setting search model and keeps its own scope and payment-country handling.

## Media Gallery

Open **Content → Media Gallery** when Magento's Enhanced Media Gallery is enabled. The gallery supports image upload, metadata editing, selection and folder management. Compatibility modules can add saved collections through the gallery's `libraries` argument and supply blocks for card actions, folder navigation, header controls and alternate views.

Drop images onto the gallery or into **Upload Images** to review the filenames and destination before uploading. Select images using checkboxes, Shift-click, or a selection box drawn between cards. Arrow keys move focus, Shift+arrow selects a range, and Ctrl+A or Cmd+A selects the current page when an image has focus. Selections carry across pages.

**Filters**, after **Sort by**, opens the same Filters dialog as the grids. Active filters show as chips with **Clear all**, and removing a chip keeps the open folder. Asset details open at full size: the dialog keeps the image's proportions and shows the card's thumbnail until the full image has loaded, so nothing moves. The media picker keeps its own, simpler Filters panel with a count and **Clear filters**.

Folder deletion checks for changes before submitting to Magento, protects configured roots and similarly named folders, and returns to the parent folder. The gallery uses Magento's signed actions and permissions.

The gallery is built from Magento's `standalone_media_gallery_listing`, so filters that modules add to it, such as Adobe Stock's **License Status**, appear without extra code. `Hyva\AdminImprovements\Model\MediaGallery\ListingControls` decides what else the native gallery accepts; anything it doesn't know keeps Magento's original page and is reported in the fallback reasons:

- **Buttons** other than Magento's own are ignored when Magento would not show them (the provider returns no data, or its ACL resource is denied). A button whose panel only the original page has is declared in the `originalButtons` argument with the UI components it needs (`ready`). The native gallery shows it as a link to the original page in the compatibility shell, which presses the button once those components are registered. **Search Adobe Stock** works this way.
- **Overlay columns** (`Magento_Ui/js/grid/columns/overlay`) show their label, such as "Unlicensed", on the image card.
- **Image column components** must be declared in `imageComponents`. A component that adds an action the native gallery doesn't offer names the item field that enables it in `originalActionField`. A page listing such an item opens the original page instead. For example, Adobe Stock's **License** action keeps the original page while an unlicensed Adobe Stock image is listed.
