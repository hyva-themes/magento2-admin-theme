# Use and extend the media picker

The shared media picker opens from the visual editors, Page Builder, the Category Image field, image file fields and the product gallery. This page says how it behaves and how a module adds views, sections and actions to it. The standalone Media Gallery page is described in [Media Gallery in Admin Improvements](../src/AdminImprovements/README.md#media-gallery).

## How the picker behaves

The Enhanced Media Gallery picker browses Magento’s allowed folders on demand and keeps the selected folder while searching and paging. It shares the asset details editor with Media Gallery so authorized users can save the title, description, and tags through Magento’s signed action. It shows usage before confirming deletion. The picker keeps the current search and the editor keeps its draft. The picker and standalone Gallery share the batch uploader. It reports rejected files individually and refreshes the selected folder after the batch. The picker inserts an image only when the editor selects it.

The shared picker is a large dialog: about 80% of the viewport on desktop (at most 84rem wide and 60rem tall), never shorter than 34rem unless the window is, and a full-height drawer below 640px. Its size doesn't change while it loads, searches, changes folder or shows details. The sidebar lists the library views and the folder tree; the toolbar has breadcrumbs, search, sort (newest, oldest, name A–Z or Z–A), grid or list layout, **Upload** and **New folder**; the details pane shows a preview, dimensions, file size, type, date, title and description; the footer shows the selection with **Cancel** and **Use image**. Click an image to select it, double-click or press Enter to use it. Arrow keys move through the images, Space selects, Home and End jump to the ends, and Escape closes the dialog. Callers that pass `multiple: true` to `createMediaPicker` (the product gallery does) let the user choose several images; the picker calls `selectImage` once per image. The picker remembers the last folder, layout and sort per browser for Enhanced Media Gallery and Media Storage separately; a caller's own starting folder wins.

Drop files anywhere on the grid or choose **Upload** to send them to the open folder. Both Enhanced Media Gallery and Media Storage accept several files; the picker then shows the folder newest first with the uploaded images selected. Upload and New folder need an open folder, not the library root.

Authorized users can delete a folder and its contents from the editor picker. Confirmation checks the folder for changes before using Magento’s signed action, protects configured roots and similarly named folders, and returns to the parent folder.

Child themes can customize the shared picker through `gallery/image-picker.phtml` and layout XML. See [Media Gallery in Admin Improvements](../src/AdminImprovements/README.md#media-gallery) for the standalone page.

Media Gallery Asset Details opens Categories, Pages, Blocks, and Products with the current asset selected. The grids use Magento’s prepared listings and signed Asset search. Product, Page, and Block bulk actions keep the active asset filter, and saved views preserve Magento’s asset selections. Listing and edit permissions come from Magento. Asset search requires Media Gallery access.

When Enhanced Media Gallery is disabled, the visual editor’s image picker browses Magento’s filesystem Media Storage and searches within the current folder. With the relevant permissions, it uploads images, creates subfolders, and confirms deletion of an image or a folder and its contents. Folder deletion protects configured roots and checks for changes before submitting. The picker keeps the editor draft and returns to the parent after deleting a folder. Upload, folder creation, deletion, and insertion use Magento’s original signed actions. Catalog editors insert the image for the selected store view.

## Media picker extensions

Pages with the shared picker include the `hyva_admin_media_picker` layout handle. Add a block to `hyva.admin.media-picker.extensions` in your module's `hyva_admin_media_picker.xml` and every picker on every page renders it; no per-page layout is needed:

```xml
<referenceBlock name="hyva.admin.media-picker.extensions">
    <block name="vendor.media-picker.example" template="Vendor_Module::picker-extension.phtml"/>
</referenceBlock>
```

The picker renders the block once per slot, with `media_picker_slot` set to the slot name. Return nothing for slots you don't use:

| Slot | Where it renders |
| --- | --- |
| `views` | `<li>` entries in the sidebar list under the library root. A `<button data-media-picker-view="name">` there opens the view registered with that name. |
| `sidebar` | Sections after the folder tree. |
| `toolbar` | Controls before Upload and New folder. The toolbar row is positioned, so a panel with `absolute top-full` opens below it without resizing the dialog. |
| `details` | Sections at the end of the details pane, below the image's actions. |
| `templates` | Hidden markup inside the dialog: `<template>` elements and the element that loads your script. |

The block also receives `media_config` (the picker configuration: `filesystem` is true for Media Storage, which has no asset IDs), `dialog_id`, and the class strings `nav_item_class` and `section_title_class` so sidebar entries match the built-in ones.

An element with `data-media-picker-extension="<script URL>"` loads that ES module from the admin's own origin before the first listing and calls its exported `register(picker)`. `picker.element` is that element. The picker object offers:

- `addView(name, { label, empty, load, searchable = true, sortable = false, selectable = true })`: a library view. `load({ page, pageSize, query, sort, signal, folder, root })` resolves to `{ items, totalRecords }` or `{ items, hasMore }`. Items use the `media_gallery_listing` shape (`id`, `path`, `title`, `encoded_id`, `thumbnail_url`, `width`, `height`, `size`, `content_type`, `created_at`, and optionally `meta`, a line that replaces dimensions and size on the card); a view with `selectable: false` lists items that cannot be chosen, such as trash.
- `setBrowseFilter({ load, empty } | null)`: narrow the folder listing, for example by file type. `load` takes the same arguments as a view's and replaces the built-in listing until you pass `null`; the folder, search and sort stay in place. It reloads the listing and resolves when it is drawn.
- `updateItem(item, changes)`: apply saved changes, such as a new `title` or `description`, to an item and redraw its card and the details pane.
- `replaceAction('delete')`: hide the built-in permanent delete on images (for a recoverable delete of your own).
- `showView(name)`, `selectFolder(id, label)`, `refresh()`, `notify(text, isError)`, `forgetItem(item)`, `itemLabel(item)`, and the read-only `view`, `folder` and `selection`.

The dialog dispatches these events; `event.detail.picker` is the same object:

| Event | Detail |
| --- | --- |
| `hyva:media-picker:open` | `initial` folder, if any |
| `hyva:media-picker:render-item` | `item`, `card`, `actions` (append per-item buttons here; they join the card's keyboard order), `view`, `label` |
| `hyva:media-picker:folder` | `id`, `label` of the folder opened |
| `hyva:media-picker:view` | `id` of the view opened |
| `hyva:media-picker:selection` | `items` currently selected |
| `hyva:media-picker:preview` | `item` shown in the details pane (`null` when it is empty), `body` (the pane's content element) |
| `hyva:media-picker:choose` | `items` the caller accepted, before the dialog closes |
| `hyva:media-picker:close` | — |

Hyvä Commerce's favourites, recently used images, recent folders and Trash are added this way by `Hyva_AdminMediaGalleryCompatibility`.

Buttons that a module adds to Magento's picker listing and that only an original page offers are declared on `Hyva\AdminCompatibility\ViewModel\MediaPickerOriginalButtons` (`provider`, `route`, `query`, `aclResource`). The picker shows each one in its toolbar when Magento would, as a link that opens the page in a new tab so the edited form stays open. Magento's **Search Adobe Stock** opens the Media Gallery with the Adobe Stock panel open.

Rows that a module adds to Magento's image details response under its own key appear as a section of the asset details dialog when the key is declared on `Hyva\AdminCompatibility\ViewModel\MediaAssetSections`, with its label and the ACL resource Magento's dialog requires. Adobe Stock's ID, status, category and author show this way.
