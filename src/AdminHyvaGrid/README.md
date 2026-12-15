# Upstream Hyvä Admin grids

This bundled module supports `hyva-themes/module-magento2-admin` 2.x. Authors keep the upstream `HyvaGrid` block, `hyva_admin_grid` layout handle and merged `view/adminhtml/hyva-grid` XML. Install the upstream package only on stores that use it.

When Hyvä Admin displays the page, the integration styles the standard grid and loads the upstream grid component before the Shell’s Alpine CSP runtime. Grids with an explicit custom Alpine asset keep that runtime. The upstream stylesheet loads in a cascade layer below the Shell’s components and utilities, so its Tailwind 2 resets do not override them. Upstream renders the blocks, including named cell renderers, filters and buttons. Its source processors, row actions, session authorization, paging and exports continue through the upstream code. An embedded grid uses the same presentation as a standalone grid.

When the original admin theme displays the page, the upstream module supplies its own assets and presentation. Pages declaring the upstream grid handle on 1.x use the original admin renderer and Alpine runtime. Installations without a recognized Composer version use that same path. The integration also works with the upstream module absent or disabled.

For a standard Magento listing or PHP grid block, the theme discovers its existing admin layout automatically. [Magento grid translation](../AdminCompatibility/README.md)

[Upstream grid configuration](https://hyva-themes.github.io/magento2-hyva-admin/api-reference/grid-xml-reference/index.html) · [Upstream 2.0 upgrade guide](https://hyva-themes.github.io/magento2-hyva-admin/guides/upgrading-to-2.0.html)
