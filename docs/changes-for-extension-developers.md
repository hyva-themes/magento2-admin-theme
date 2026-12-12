# What changed in this release for extension developers

This page lists what a module, child theme or compatibility module can use that is new since the `v4` release, and what was renamed, deprecated or removed. Each entry links to the section that describes it. Hyvä Admin is in alpha, so [extension points can still change](../README.md#alpha-status).

## Declaration mistakes now stop the page in developer mode

Arguments a module declares are now checked by the new `Model\DeclarationCheck`. A misnamed option, an unknown key or a value in the wrong shape throws an `InvalidArgumentException` in developer mode, with the nearest valid name where there is one. In production the same message is logged as a warning once per request.

The checks cover grid presentation options, the category and product placement maps, order action icons, product collection kinds, field presentations and renderers, category selector options, card summaries and style holders. [Report declaration mistakes](start-maintainers.md#report-declaration-mistakes) lists each one and what it reports. Open every page your module touches in developer mode after upgrading.

A style holder class registered under two prefixes now always throws, in production too.

## New extension points

### Grids

- **`row_menu` presentation option.** Adds, renames or promotes items in a grid row's "⋯" menu. [`row_menu`](grid-extensions.md#row_menu)
- **`record_noun` presentation option.** What the pager calls the records ("1–20 of 207 products"). [Grid presentation options](grid-extensions.md#grid-presentation-options)
- **`Model\Grid\RowMenu\RowGuardInterface`.** Decides whether a row menu item, or a declared row Delete, applies to a row. `allows(array $row, array $rows): bool` gets every row on the page, so it can look them up in one query. [Grid row menu](grid-extensions.md#grid-row-menu)
- **`rowDeletes` argument of `Model\Grid\LegacyGrid`.** Offers Delete in the row menu of a legacy grid whose rows only link to an edit page with a Delete. [Grid row menu](grid-extensions.md#grid-row-menu)
- **`ViewModel\GridPresentation`.** Reads and checks the grid presentation options. `GridPresentation::OPTIONS` lists every option. [Grid presentation options](grid-extensions.md#grid-presentation-options)

### Product, category and order pages

- **`groups` argument of `Model\Category\Placement`.** Says which section takes the fields of a fieldset the placement map does not map. [Category placement](ui-components.md#category-placement)
- **Category placement hints `dateRangeLabel`, `dateRangeHint`, `emptyChoice` and `showOptional`.** Word a date pair, show an empty option as a chip, and mark a field as optional. [Date range](ui-components.md#date-range) · [Choice chips with an empty option](ui-components.md#choice-chips-with-an-empty-option) · [Field labels](ui-components.md#field-labels)
- **`icons` argument of `Model\Sales\ActionIcons`.** Names the icon beside a sales page action in its "⋯" menu, by the toolbar button's key. [Order actions menu icons](ui-components.md#order-actions-menu-icons)
- **Order tabs from `sales_order_tabs`.** A tab another module adds to Magento's `sales_order_tabs` block now appears on the native order page. The new layout blocks are `hyva.admin.order.tabs`, `hyva.admin.order.tab.documents` and `hyva.admin.order.tab.module` in `hyva_admin_order_view.xml`, and `hyva.admin.document.order.tabs` in `hyva_admin_sales_document_view.xml`. [Order tabs](ui-components.md#order-tabs)
- **`hosts` argument of `Model\Staging\RecordSchedule`.** Layout names of the native editors that show Adobe Commerce's scheduled changes in their own header and Schedule section. The shipped hosts are `hyva.admin.product.editor` and `hyva.admin.category.editor`.

### Components and templates

- **`Ui\CardSummary`.** Folds a card's fields behind one line that says what they hold. `CardSummary::render()` prints it. [Card summary](ui-components.md#card-summary)
- **`Ui\Partial::render()`.** Renders a shared partial from a holder's static `render()`. [Add a component](start-maintainers.md#add-a-component)

### Scripts

- **`window.hyvaAdminUtils`.** Shared helpers for JSON, posting with the form key, announcements, positioning, debouncing and formatting. The shell layout loads `utils.js` without `defer`, so deferred scripts can use it at once. [Shared helpers](scripts.md#shared-helpers)

No new custom events were added in this release. [Events](scripts.md#events) lists them all.

### Named styles

Find each with `bin/magento hyva:admin:styles:list "<name>"`. [Change the admin's look with layout XML](theme-styles.md)

- `card-summary.root`, `card-summary.text`, `card-summary.action`, `card-summary.body`. [Card summary](ui-components.md#card-summary)
- `record-header.tabs`, `record-header.tab`, `record-header.tab-count`. [Order tabs](ui-components.md#order-tabs)
- `tree.new-row`, `tree.new-badge`. [Category page header](ui-components.md#category-page-header)
- `data-table.badge-neutral`. [Data table in a card](ui-components.md#data-table-in-a-card)
- `product-list.badge-neutral`.
- `control.small-input`.

### Icons

New shared icons under `Hyva_AdminFoundation/web/svg/`: `catalog/gift`, `menu/log-in`, `menu/mail`, `menu/printer` and `tree/folder-input`.

## Deprecated

| Deprecated | Use instead |
| --- | --- |
| Calling `FileField::attribute()`, `FileField::current()`, `PickerConfig::classes()`, `ImageRow::removeButton()`, `ImageRow::replaceButton()`, `DatePicker::config()` or `ColourField::config()` without `$styles` | Pass `$viewModels->require(\Hyva\AdminShell\Ui\Styles::class)` as the last argument. Without it the helper prints the default classes, which a theme's `hyva_admin_styles.xml` cannot reach. [What you can rely on](start-third-party.md#what-you-can-rely-on) |

## Removed

| Removed | Replacement |
| --- | --- |
| Template `Hyva_AdminCompatibility::activity/dialog.phtml` | None. No layout used it. A child theme that overrides it can delete its copy. |

No PHP class, interface, layout handle or script API was removed or renamed.
