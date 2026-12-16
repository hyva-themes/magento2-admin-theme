# Upstream Hyvä Admin grids

This bundled module supports `hyva-themes/module-magento2-admin` 2.x. Authors keep the upstream `HyvaGrid` block, `hyva_admin_grid` layout handle and merged `view/adminhtml/hyva-grid` XML, and a page that only shows such grids renders natively without extra layout. Install the upstream package only on stores that use it.

## Native pages without a replacement layout

A page whose own action layout places upstream grids renders natively without a hand-written `hyva_<full_action_name>.xml`. Hyvä Admin discovers it when the upstream package is 2.x and every declaration of the route's action handle (`<route id>_<controller>_<action>.xml` in any module) contains only:

- `<update handle="hyva_admin_grid"/>`, which at least one declaration must have,
- `HyvaGrid` blocks (`Hyva\Admin\Block\Adminhtml\HyvaGrid` or a subclass) in `<referenceContainer name="content">`, with their arguments, actions and child renderer blocks,
- head `css`, `title`, `meta`, `attribute`, `remove` and stylesheet or icon `link` directives,
- the page directives grid discovery shares: the menu's `setActive`, the title's `setTitleClass`, the form key block and empty `referenceContainer` elements,
- the `admin-1column` page layout or none.

The native page is then the same as a hand-written replacement: `hyva_admin_replacement_content`, `hyva_admin_grid`, the head directives and the grid blocks in `hyva.admin.content`. The original controller still authorises the request, and the controller must declare its `ADMIN_RESOURCE`. A hand-written `hyva_<full_action_name>.xml` that includes `hyva_admin_replacement_content` wins over discovery, so keep one only when the native page needs something else, such as a native dialog in place of a RequireJS script. One that only repeats the grid can be deleted.

Anything else keeps the original page in the compatibility shell. In developer mode the fallback report names what stopped discovery:

| Code | Meaning | Usual fix |
| --- | --- | --- |
| `grid.upstream.block` | A block beside the grid, or in another container such as `before.body.end`, named in `block`, `template`, `class` and `container` for the layout `handle`. Typically a template with a RequireJS or jQuery script | A [replacement layout](../../docs/grid-extensions.md#supply-a-native-page-in-layout-xml) with the grid and a native version of that block in `hyva.admin.content` |
| `grid.upstream.layout` | A layout instruction discovery does not read, named in `node` (`update` of another handle, `move`, a `referenceBlock`, a script `link`) or a page `layout` other than `admin-1column` | A replacement layout |
| `grid.layout.element_name` | A grid block without a valid unique name | Name the block |
| `grid.discovery.controller_acl_missing` | The controller declares no `ADMIN_RESOURCE` | Declare it |

A route whose action layout only embeds an upstream grid elsewhere, such as a tab of the customer editor, is not discovered.

## Presentation

When Hyvä Admin displays the page, the integration styles the standard grid and loads the upstream grid component before the Shell’s Alpine CSP runtime. Grids with an explicit custom Alpine asset keep that runtime. The upstream stylesheet loads in a cascade layer below the Shell’s components and utilities, so its Tailwind 2 resets do not override them. Upstream renders the blocks, including named cell renderers, filters and buttons. Its source processors, row actions, session authorization, paging and exports continue through the upstream code. An embedded grid uses the same presentation as a standalone grid.

When the original admin theme displays the page, the upstream module supplies its own assets and presentation. Pages declaring the upstream grid handle on 1.x use the original admin renderer and Alpine runtime. Installations without a recognized Composer version use that same path. The integration also works with the upstream module absent or disabled.

For a standard Magento listing or PHP grid block, the theme discovers its existing admin layout automatically. [Magento grid translation](../AdminCompatibility/README.md)

[Upstream grid configuration](https://hyva-themes.github.io/magento2-hyva-admin/api-reference/grid-xml-reference/index.html) · [Upstream 2.0 upgrade guide](https://hyva-themes.github.io/magento2-hyva-admin/guides/upgrading-to-2.0.html)
