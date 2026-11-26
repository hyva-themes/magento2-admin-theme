(() => {
    for (const scope of document.querySelectorAll('[data-permission-scope]')) {
        const select = scope.querySelector('[data-permission-scope-mode]');
        select.addEventListener('change', () => {
            for (const panel of scope.querySelectorAll('[data-permission-scope-panel]')) {
                panel.hidden = panel.dataset.permissionScopePanel !== select.value;
            }
        });
    }
})();
