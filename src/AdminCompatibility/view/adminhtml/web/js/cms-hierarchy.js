/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// Adobe Commerce CMS page hierarchy: keeps the posted values exactly as Magento_VersionsCms's tree script does.
// Checking a node adds an entry for this page under it to `nodes_data` and marks the node as holding the page;
// unchecking removes the page's entries under it. The Website Root entry sets `website_root` and `assign_to_root`.
(() => {
    'use strict';

    for (const tree of document.querySelectorAll('[data-cms-hierarchy]')) {
        const rootId = tree.dataset.rootId;
        const page = JSON.parse(tree.dataset.currentPage || '{}');
        const data = tree.querySelector('[data-cms-hierarchy-data]');
        const websiteRoot = tree.querySelector('[data-cms-hierarchy-website-root]');
        const assignRoot = tree.querySelector('[data-cms-hierarchy-assign-root]');
        let increment = 0;
        const read = () => {
            try {
                const nodes = JSON.parse(data.value || '{}');
                return nodes && typeof nodes === 'object' && !Array.isArray(nodes) ? nodes : {};
            } catch {
                return {};
            }
        };
        const write = nodes => {
            data.value = JSON.stringify(nodes);
            data.dispatchEvent(new Event('change', { bubbles: true }));
        };

        tree.addEventListener('change', ({ target }) => {
            if (!target.matches('[data-cms-hierarchy-node]')) return;
            const id = target.value;
            const isRoot = id === rootId;
            const nodes = read();
            if (target.checked) {
                if (isRoot) {
                    assignRoot.value = 'true';
                    websiteRoot.value = '1';
                }
                const key = '_' + increment++;
                nodes[key] = {
                    node_id: key,
                    page_id: page.id ?? null,
                    parent_node_id: isRoot ? null : id,
                    label: page.label ?? '',
                    sort_order: 0,
                    current_page: true,
                };
                if (!isRoot && nodes[id]) nodes[id].page_exists = true;
                write(nodes);
                return;
            }
            if (isRoot) {
                assignRoot.value = 'false';
                websiteRoot.value = '0';
            }
            const kept = {};
            for (const [key, node] of Object.entries(nodes)) {
                if (node.parent_node_id === id && node.current_page === true) {
                    if (nodes[node.parent_node_id]) nodes[node.parent_node_id].page_exists = false;
                    continue;
                }
                if (node.parent_node_id == null && node.current_page === true) continue;
                kept[key] = node;
            }
            write(kept);
        });
    }
})();
