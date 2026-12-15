/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/**
 * Theme editor tabs no adapter translates show Magento's own editor in a frame, limited to that tab
 * (design/theme-legacy-tab.phtml). The frame grows to its tab, and the native save posts the fields of the tab's panel
 * with its own, so one save covers every tab.
 */
(() => {
    /** @type {HTMLIFrameElement[]} */
    const frames = [...document.querySelectorAll('iframe[data-theme-legacy-tab]')];
    if (!frames.length) return;

    /** @type {HTMLFormElement|null} */
    const form = document.querySelector('[data-virtual-theme] form[data-legacy-form]');
    /** @type {WeakSet<HTMLIFrameElement>} */
    const loaded = new WeakSet();

    /**
     * The tab panel in a frame, once the frame shows Magento's editor.
     *
     * @param {HTMLIFrameElement} frame
     * @returns {HTMLElement|null}
     */
    function panelOf(frame) {
        const embedded = frame.contentDocument;
        if (!embedded?.body?.classList.contains('ha-theme-tab-frame')) return null;
        return embedded.getElementById(frame.dataset.panel);
    }

    /**
     * Grows a frame to its document, so the page scrolls once instead of the frame scrolling inside it.
     *
     * @param {HTMLIFrameElement} frame
     */
    function fit(frame) {
        const wrapper = frame.contentDocument?.querySelector('.page-wrapper');
        if (!wrapper) return;
        const height = Math.ceil(wrapper.getBoundingClientRect().bottom + frame.contentWindow.scrollY);
        if (height > 0) frame.style.blockSize = height + 'px';
    }

    /**
     * Connects a frame that finished loading: its size, its edits and its own submit.
     *
     * @param {HTMLIFrameElement} frame
     */
    function connect(frame) {
        loaded.add(frame);
        const embedded = frame.contentDocument;
        if (embedded?.getElementById('login-form')) {
            window.location.reload();
            return;
        }
        const panel = panelOf(frame);
        if (!panel) return;

        const view = embedded.defaultView;
        new view.ResizeObserver(() => fit(frame)).observe(embedded.body);
        fit(frame);
        // The editor's unsaved state follows edits in the frame.
        const report = event => {
            if (event.isTrusted) frame.dispatchEvent(new Event('change', { bubbles: true }));
        };
        panel.addEventListener('input', report);
        panel.addEventListener('change', report);
        // Enter in a framed field saves the whole editor, not Magento's page inside the frame.
        embedded.addEventListener('submit', event => {
            event.preventDefault();
            event.stopImmediatePropagation();
            form?.requestSubmit();
        }, true);
    }

    /**
     * Adds a framed control to the save the way the browser would have posted it from its own form.
     *
     * @param {FormData} data
     * @param {HTMLInputElement|HTMLSelectElement|HTMLTextAreaElement} control
     */
    function append(data, control) {
        const type = control.type;
        if (!control.name || control.name === 'form_key' || control.disabled || control.matches('fieldset:disabled *')
            || ['button', 'submit', 'reset', 'image'].includes(type)
            || (['checkbox', 'radio'].includes(type) && !control.checked)
        ) {
            return;
        }
        if (type === 'file') {
            const files = [...control.files];
            if (!files.length) data.append(control.name, new File([], '', { type: 'application/octet-stream' }));
            files.forEach(file => data.append(control.name, file));
            return;
        }
        if (type === 'select-multiple') {
            [...control.selectedOptions].forEach(option => data.append(control.name, option.value));
            return;
        }
        data.append(control.name, control.value);
    }

    /**
     * Runs Magento's validation of a framed form, when the page set it up.
     *
     * @param {HTMLIFrameElement} frame
     * @returns {boolean}
     */
    function isValid(frame) {
        const panel = panelOf(frame);
        const jQuery = frame.contentWindow?.jQuery;
        const source = panel?.closest('form');
        if (!source || typeof jQuery?.fn?.validation !== 'function' || !jQuery(source).data('validator')) return true;
        try {
            return jQuery(source).validation('isValid') !== false;
        } catch {
            return true;
        }
    }

    frames.forEach(frame => {
        frame.addEventListener('load', () => connect(frame));
        if (frame.contentDocument?.readyState === 'complete' && frame.contentDocument.URL !== 'about:blank') connect(frame);
    });
    if (!form) return;

    form.addEventListener('submit', event => {
        const pending = frames.filter(frame => !loaded.has(frame));
        if (pending.length) {
            // A frame still loading has not given its fields yet; save once it has.
            event.preventDefault();
            const submitter = event.submitter;
            Promise.all(pending.map(frame => new Promise(resolve => frame.addEventListener('load', resolve, { once: true }))))
                .then(() => form.requestSubmit(submitter));
            return;
        }
        const invalid = frames.find(frame => !isValid(frame));
        if (invalid) {
            event.preventDefault();
            invalid.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });

    form.addEventListener('formdata', ({ formData }) => {
        for (const frame of frames) {
            panelOf(frame)?.querySelectorAll('input, select, textarea').forEach(control => append(formData, control));
        }
    });
})();
