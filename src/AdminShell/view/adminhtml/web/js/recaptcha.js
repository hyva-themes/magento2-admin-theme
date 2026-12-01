/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const container = document.querySelector('[data-sign-in-recaptcha]');
    const form = container?.closest('form');
    if (!form) return;

    const { invisible, rendering: { hl, ...options } } = JSON.parse(container.dataset.signInRecaptcha);
    const widget = container.querySelector('[data-recaptcha-widget]');
    const message = container.querySelector('[data-recaptcha-message]');
    let widgetId;
    let token = '';
    let pending;
    let submitted;
    let unavailable = false;
    let needsReset = false;

    function report(text) {
        message.textContent = text;
        message.hidden = !text;
    }

    function fail(text) {
        pending = null;
        token = '';
        needsReset = true;
        report(text);
    }

    function markUnavailable() {
        unavailable = true;
        fail(container.dataset.challengeUnavailable);
    }

    function resetWidget() {
        window.grecaptcha.reset(widgetId);
        needsReset = false;
    }

    function complete(value) {
        if (!value || (invisible && !pending)) return;
        token = value;
        needsReset = false;
        report('');
        if (pending) {
            const { submitter } = pending;
            pending = null;
            setTimeout(() => {
                if (token === value) form.requestSubmit(submitter?.form === form ? submitter : undefined);
            }, 0);
        }
    }

    async function execute() {
        const submission = pending;
        try {
            if (needsReset) resetWidget();
            const value = await window.grecaptcha.execute(widgetId);
            if (pending === submission && typeof value === 'string') complete(value);
        } catch {
            if (pending === submission) fail(container.dataset.challengeFailed);
        }
    }

    form.addEventListener('submit', event => {
        if (submitted && !submitted.defaultPrevented) {
            event.preventDefault();
            return;
        }
        if (token) {
            submitted = event;
            return;
        }
        event.preventDefault();
        if (unavailable) {
            report(container.dataset.challengeUnavailable);
        } else if (!invisible) {
            if (needsReset && widgetId !== undefined) resetWidget();
            report(container.dataset.challengeRequired);
        } else if (!pending) {
            report('');
            pending = { submitter: event.submitter };
            if (widgetId !== undefined) execute();
        }
    });

    form.addEventListener('formdata', event => {
        if (token) event.formData.set('g-recaptcha-response', token);
    });

    const ready = 'hyvaAdminRecaptchaReady';
    window[ready] = () => {
        clearTimeout(timeout);
        delete window[ready];
        unavailable = false;
        try {
            widgetId = window.grecaptcha.render(widget, {
                ...options,
                callback: complete,
                'expired-callback': () => fail(container.dataset.challengeFailed),
                'error-callback': () => fail(container.dataset.challengeFailed),
            });
            report('');
            if (pending) execute();
        } catch {
            markUnavailable();
        }
    };

    window.addEventListener('pageshow', event => {
        if (!event.persisted || widgetId === undefined) return;
        submitted = null;
        fail('');
        resetWidget();
    });

    const api = new URL('https://www.google.com/recaptcha/api.js');
    api.searchParams.set('onload', ready);
    api.searchParams.set('render', 'explicit');
    if (hl) api.searchParams.set('hl', hl);
    const script = document.createElement('script');
    script.async = true;
    script.src = api.href;
    const timeout = setTimeout(markUnavailable, 15000);
    script.addEventListener('error', () => {
        clearTimeout(timeout);
        markUnavailable();
    }, { once: true });
    document.head.append(script);
})();
