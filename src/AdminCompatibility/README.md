# Hyvä Admin Compatibility

`Hyva_AdminCompatibility` is the translation layer. It reads Magento's merged layout, UI component XML, `system.xml` and prepared PHP blocks and renders them with the shared native controls. Magento's providers, controllers and ACL checks keep preparing, authorizing and saving the data. Anything it does not understand keeps Magento's original page.

## Where things live

| Path | What lives there |
| --- | --- |
| `Block/` | Blocks of native pages, such as the scope switcher (`Block/Adminhtml/Scope/Switcher.php`) and the form toolbar. |
| `Controller/Adminhtml/` | The module's own admin actions, such as the category selector data and grid views. |
| `Model/Grid/` | Listing and legacy grid discovery, columns, filters, row and bulk actions, exports and grid views. |
| `Model/Form/` | Discovered UI forms and legacy PHP forms: field renderers, validators, value adapters, sections and companions. |
| `Model/Config/` | Configuration translation and its field renderer registry. |
| `Model/Product/`, `Model/Category/` | The Product and Category editors: section translators, collections and placement. |
| `Model/Sales/`, `Model/Report/` | Order, document and report pages. |
| `Model/` (other folders) | Adapters for one area each, such as `Cms`, `Customer`, `Newsletter`, `Rma` or `Store`. `DeclarationCheck.php` reports declaration mistakes. |
| `Plugin/`, `Observer/` | Page discovery, draft recovery after a rejected save, and hooks into Magento's original actions. |
| `Ui/` | Style holder classes (their constants are the default classes of the named styles) and static template helpers. |
| `ViewModel/` | Template view models, such as `GridPresentation`, `CategorySelector` and `ProductCollectionKinds`. |
| `etc/` | `di.xml` with the shipped registrations, `adminhtml/di.xml`, `routes.xml` (`hyva_admin_config`), `acl.xml` and `db_schema.xml`. |
| `view/adminhtml/layout/` | The `hyva_*.xml` layout handles of native pages. |
| `view/adminhtml/templates/` | Page templates by area, and the shared partials in `ui/`. |
| `view/adminhtml/web/js/` | The page scripts. Shared component scripts are `ui-*.js`. |
| `view/adminhtml/tailwind/`, `view/adminhtml/editor/` | The module's stylesheet sources and the sources of the bundled Tiptap editor. |
| `Test/Unit/` | Unit tests. |

## Documentation

- [What the translation layer covers](../../docs/admin-compatibility.md): each area, from Configuration to Categories.
- [Extend a Magento admin form](../../docs/form-extensions.md): custom controls, validators, legacy PHP forms, product sections and Configuration.
- [Extend a Magento admin grid](../../docs/grid-extensions.md): discovery, filters, columns, PHP grids, views and reports.
- [Use and extend the media picker](../../docs/media-picker.md): the shared picker and its extension slots.
- [Compatibility playbook](../../docs/compatibility-playbook.md): how a page is chosen, and the fallback reasons.
- [Developer documentation index](../../docs/README.md): every guide.
