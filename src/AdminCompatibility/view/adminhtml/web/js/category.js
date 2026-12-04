/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-category-editor]');
    if (!editor) return;

    const navigation = editor.querySelector('[data-category-navigation]');
    const branchStatus = editor.querySelector('[data-category-branch-status]');
    const branchError = navigation?.closest('[data-category-branch-error]')?.dataset.categoryBranchError;
    const tree = navigation?.querySelector('[data-category-tree]');
    const treeActions = navigation?.querySelector('[data-category-tree-actions]');
    const expandButton = treeActions?.querySelector('[data-category-expand-all]');
    const branchLoads = new WeakMap();
    let bulkRequest;
    let collapseCount = 0;

    function setBranchExpanded(toggle, expanded) {
        const branch = document.getElementById(toggle.getAttribute('aria-controls'));
        const url = toggle.dataset.categoryBranchUrl;
        if (expanded && url) {
            if (!branchLoads.has(toggle)) {
                branchLoads.set(toggle, loadBranch(toggle, branch, url));
            }
            return branchLoads.get(toggle);
        }
        branch.hidden = !expanded;
        toggle.setAttribute('aria-expanded', String(expanded));
        return Promise.resolve(true);
    }

    async function loadBranch(toggle, branch, url) {
        const opensAfterLoad = collapseCount;
        toggle.setAttribute('aria-busy', 'true');
        branchStatus.textContent = '';
        try {
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', redirect: 'error'});
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!toggle.isConnected) return true;
            const children = page.querySelector('[data-category-branch-response]');
            const node = toggle.closest('[data-category-node]');
            if (!children || children.dataset.categoryBranchResponse !== node.dataset.categoryNode) throw new Error();
            delete toggle.dataset.categoryBranchUrl;
            if (!children.childElementCount) {
                if (document.activeElement === toggle) node.querySelector(':scope > a')?.focus();
                toggle.remove();
                branch.remove();
                return true;
            }
            branch.replaceChildren(...children.children);
            if (opensAfterLoad === collapseCount) await setBranchExpanded(toggle, true);
            return true;
        } catch {
            if (toggle.isConnected) branchStatus.textContent = branchError;
            return false;
        } finally {
            toggle.removeAttribute('aria-busy');
            branchLoads.delete(toggle);
        }
    }

    async function expandAll() {
        if (!tree || tree.hasAttribute('aria-busy')) return;
        branchStatus.textContent = '';
        if (tree.querySelector('[data-category-branch-url]')) {
            const request = new AbortController();
            bulkRequest = request;
            tree.setAttribute('aria-busy', 'true');
            expandButton.setAttribute('aria-disabled', 'true');
            try {
                const response = await fetch(tree.dataset.categoryTreeUrl, {
                    credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: request.signal,
                });
                if (!response.ok) throw new Error();
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const list = page.querySelector('[data-category-tree-response]');
                if (!list) throw new Error();
                if (request.signal.aborted) return;
                tree.replaceChildren(list);
                tree.setAttribute('data-category-all-loaded', '');
            } catch {
                if (!request.signal.aborted) branchStatus.textContent = branchError;
                return;
            } finally {
                bulkRequest = null;
                tree.removeAttribute('aria-busy');
                expandButton.removeAttribute('aria-disabled');
            }
        }
        for (const toggle of tree.querySelectorAll('[data-category-branch][aria-expanded="false"]')) {
            setBranchExpanded(toggle, true);
        }
    }

    function collapseAll() {
        if (!tree || (tree.hasAttribute('aria-busy') && !bulkRequest)) return;
        bulkRequest?.abort();
        collapseCount++;
        branchStatus.textContent = '';
        for (const toggle of tree.querySelectorAll('[data-category-branch][aria-expanded="true"]')) {
            setBranchExpanded(toggle, false);
        }
    }

    if (treeActions) {
        treeActions.hidden = false;
        expandButton.addEventListener('click', expandAll);
        treeActions.querySelector('[data-category-collapse-all]').addEventListener('click', collapseAll);
    }

    editor.addEventListener('click', event => {
        const toggle = event.target.closest('[data-category-branch]');
        if (toggle && !bulkRequest) setBranchExpanded(toggle, toggle.getAttribute('aria-expanded') !== 'true');
    });
    editor.addEventListener('hyva:category-branch-expand', event => {
        event.detail.waitUntil(setBranchExpanded(event.target, true));
    });

    const form = editor.querySelector('[data-category-form]');
    const save = editor.querySelector('[data-category-save]');
    const scope = editor.querySelector('[data-category-store]');
    const initialScope = scope?.value;
    const error = form.querySelector('[data-category-save-error]');
    const inputLimit = Number(form.dataset.inputLimit);
    const dirtyNotice = editor.querySelector('[data-category-dirty]');
    const dirtyLabel = dirtyNotice.querySelector('[data-category-dirty-label]');
    const enabledBadge = editor.querySelector('[data-category-enabled]');
    const enabledField = form.querySelector('[name="is_active"]:not([type="hidden"])');
    const deleteTrigger = editor.querySelector('[data-category-delete]');
    const deleteDialog = deleteTrigger && document.getElementById(deleteTrigger.getAttribute('aria-controls'));
    const deleteButton = deleteDialog?.querySelector('button[type=submit]');
    let dirty = form.hasAttribute('data-category-draft');
    let submitting = false;
    let preparing = false;
    let prepared = false;
    let switching = false;

    function syncNotice() {
        const saving = preparing || submitting;
        dirtyNotice.hidden = !dirty && !saving;
        dirtyLabel.textContent = saving ? dirtyNotice.dataset.saving : dirtyNotice.dataset.unsaved;
    }

    function setPreparing(value) {
        preparing = value;
        form.inert = value;
        if (value) editor.setAttribute('aria-busy', 'true');
        else editor.removeAttribute('aria-busy');
        if (save) save.disabled = value;
        if (scope) scope.disabled = value;
        if (deleteTrigger) deleteTrigger.disabled = value;
        syncNotice();
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
        error.focus();
    }

    if (deleteDialog) {
        deleteTrigger.addEventListener('click', () => deleteDialog.showModal());
        for (const cancel of deleteDialog.querySelectorAll('[data-category-delete-cancel]')) {
            cancel.addEventListener('click', () => deleteDialog.close());
        }
        deleteDialog.querySelector('form').addEventListener('submit', event => {
            if (submitting || preparing) {
                event.preventDefault();
                return;
            }
            submitting = true;
            deleteButton.disabled = true;
        });
    }

    scope?.addEventListener('change', () => {
        if (!scope.value || scope.value === initialScope) return;
        if (!preparing && (!dirty || window.confirm(editor.dataset.confirmLeave))) {
            switching = true;
            window.location.assign(scope.value);
        } else {
            scope.value = initialScope;
            scope.dispatchEvent(new Event('change'));
        }
    });

    const urlKey = form.querySelector('[data-product-field-code="url_key"] input');
    const initialUrlKey = form.dataset.originalUrlKey ?? urlKey?.value;
    const redirectFields = form.querySelectorAll('[data-category-redirect]');
    const syncRedirect = () => {
        for (const fieldset of redirectFields) {
            fieldset.disabled = !urlKey || urlKey.matches(':disabled') || urlKey.value === initialUrlKey;
        }
    };
    urlKey?.addEventListener('input', syncRedirect);
    syncRedirect();

    const trackChange = () => {
        dirty = true;
        syncNotice();
    };
    enabledField?.addEventListener('change', () => {
        if (!enabledBadge) return;
        const enabled = enabledField.type === 'checkbox' ? enabledField.checked : enabledField.value === '1';
        enabledBadge.textContent = enabled ? enabledBadge.dataset.enabledLabel : enabledBadge.dataset.disabledLabel;
        enabledBadge.dataset.gridTone = enabled ? 'success' : 'neutral';
    });
    const changesCategory = target => !target.closest('[data-category-assignments]')
        || target.matches('[data-category-assignment-payload]');
    const validate = control => {
        if (!control.matches('[data-product-no-marginal-whitespace]')) return;
        control.setCustomValidity(control.value.trim() === control.value ? '' : form.dataset.invalidWhitespace);
    };

    form.querySelectorAll('[data-product-no-marginal-whitespace]').forEach(validate);
    form.addEventListener('input', event => {
        if (changesCategory(event.target)) trackChange();
        validate(event.target);
    });
    form.addEventListener('change', event => {
        if (event.target.matches('[data-category-inherit]')) {
            const fieldset = document.getElementById(event.target.getAttribute('aria-controls'));
            fieldset.disabled = event.target.checked;
            syncRedirect();
        }
        if (changesCategory(event.target)) trackChange();
    });
    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        if (submitting || preparing) {
            event.preventDefault();
            return;
        }
        if (inputLimit > 0 && [...new FormData(form).keys()].length > inputLimit) {
            event.preventDefault();
            showError(form.dataset.inputLimitError);
            return;
        }
        error.hidden = true;
        const work = [];
        if (!prepared) {
            form.dispatchEvent(new CustomEvent('hyva:admin-category:prepare-save', {
                detail: { waitUntil: promise => work.push(promise) },
            }));
        }
        if (work.length) {
            event.preventDefault();
            setPreparing(true);
            try {
                await Promise.all(work);
                if (!preparing) return;
                setPreparing(false);
                prepared = true;
                form.requestSubmit(event.submitter || save || undefined);
            } catch (failure) {
                setPreparing(false);
                showError(failure.message);
            } finally {
                prepared = false;
            }
            return;
        }
        submitting = true;
        if (save) save.disabled = true;
        syncNotice();
    });
    window.addEventListener('beforeunload', event => {
        if (!dirty || submitting || switching) return;
        event.preventDefault();
        event.returnValue = '';
    });
    window.addEventListener('pageshow', () => {
        submitting = false;
        switching = false;
        setPreparing(false);
        if (deleteButton) deleteButton.disabled = false;
    });
})();
