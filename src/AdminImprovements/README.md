# Hyvä Admin Improvements

Configuration search uses Magento's prepared section visibility and the current admin's permissions. Both Stores Configuration and Quick Search call the same signed endpoint. Links preserve the current Configuration scope and payment country where applicable. Search results contain labels and field paths.

Add a remote Quick Search group by placing a child block in `hyva.admin.menu.search.sources` through `hyva_admin_shell.xml`. The [Configuration group template](view/adminhtml/templates/config/search-source.phtml) shows the markup. Provide a signed same-origin GET URL that accepts `q` and returns `{"results":[{"title":"…","context":["…"],"url":"…"}]}`. Enforce the provider's permissions on every request, including on the result destination. Quick Search handles loading, cancellation, and failures for each group independently.
