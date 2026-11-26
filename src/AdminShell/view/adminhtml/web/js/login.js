(() => {
    'use strict';

    const stage = document.querySelector('.ha-login-stage');
    if (!stage) return;

    // Controls that only make sense with scripting stay hidden until now.
    stage.querySelectorAll('[data-login-reveal], [data-login-show="passkey"], label[data-login-pending]')
        .forEach(element => { element.hidden = false; });

    // Magento prints page messages above the card; the design shows them at the top of the form, with an icon.
    const messages = document.querySelector('.login-content > .messages');
    const form = stage.querySelector('.ha-login-view:not([hidden]) form');
    if (messages && form) {
        form.querySelector('.ha-login-field, .ha-login-otp, [data-login-code]')?.before(messages);
        messages.querySelectorAll('.message').forEach(message => {
            const ok = message.classList.contains('message-success');
            message.insertAdjacentHTML('afterbegin', '<svg class="ha-login-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
                + ' stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/>'
                + (ok ? '<path d="m9 12 2 2 4-4"/>' : '<path d="M12 8v4"/><path d="M12 16h.01"/>') + '</svg>');
        });
        if (messages.querySelector('.message-error')) {
            form.querySelector('input[type="password"]')?.setAttribute('aria-invalid', 'true');
        }
    }

    // Show or hide the password.
    stage.querySelectorAll('[data-login-reveal]').forEach(button => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const labels = { show: button.getAttribute('aria-label'), hide: button.dataset.hideLabel || 'Hide password' };
        button.addEventListener('click', () => {
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            button.setAttribute('aria-pressed', String(!showing));
            button.setAttribute('aria-label', showing ? labels.show : labels.hide);
            input.focus();
        });
    });

    // Views within one screen. The card eases from its old height to the new one.
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    stage.addEventListener('click', event => {
        const trigger = event.target.closest('[data-login-show]');
        if (!trigger) return;
        const next = stage.querySelector(`[data-login-view="${CSS.escape(trigger.dataset.loginShow)}"]`);
        if (!next) return;
        const from = stage.getBoundingClientRect().height;
        stage.querySelectorAll('[data-login-view]').forEach(view => { view.hidden = view !== next; });
        if (!reduced.matches && typeof stage.animate === 'function') {
            const to = stage.getBoundingClientRect().height;
            if (Math.abs(to - from) > 2) {
                stage.animate([{ height: `${from}px` }, { height: `${to}px` }], { duration: 360, easing: 'cubic-bezier(.2,.8,.2,1)' });
            }
        }
        (next.querySelector('input:not([type="hidden"]), button[data-login-show]:not(.ha-login-back)') ?? next.querySelector('h1, h2'))
            ?.focus({ preventScroll: true });
    });

    // Not connected yet: these forms stay on the screen instead of submitting.
    stage.querySelectorAll('form[data-login-pending]').forEach(form => {
        form.addEventListener('submit', event => event.preventDefault());
    });

    // Six boxes for the 6-digit code, kept in step with the real tfa_code field the server reads.
    const code = stage.querySelector('[data-login-code]');
    const otp = stage.querySelector('[data-login-otp]');
    if (!code || !otp) return;
    const boxes = [...otp.querySelectorAll('input')];
    code.hidden = true;
    otp.hidden = false;
    const sync = () => { code.value = boxes.map(box => box.value).join(''); };
    const fill = (digits, start = 0) => {
        digits.replace(/\D/g, '').slice(0, boxes.length - start).split('').forEach((digit, index) => {
            boxes[start + index].value = digit;
        });
        sync();
        const next = boxes.find(box => box.value === '') ?? boxes.at(-1);
        next.focus();
        if (code.value.length === boxes.length) code.form.requestSubmit();
    };
    boxes.forEach((box, index) => {
        box.addEventListener('input', () => {
            otp.removeAttribute('data-invalid');
            const value = box.value;
            box.value = '';
            fill(value, index);
        });
        box.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && box.value === '' && index > 0) {
                boxes[index - 1].value = '';
                boxes[index - 1].focus();
                sync();
                event.preventDefault();
            } else if (event.key === 'ArrowLeft' && index > 0) {
                boxes[index - 1].focus();
            } else if (event.key === 'ArrowRight' && index < boxes.length - 1) {
                boxes[index + 1].focus();
            }
        });
        box.addEventListener('paste', event => {
            event.preventDefault();
            fill(event.clipboardData.getData('text'), index);
        });
    });
    if (code.hasAttribute('autofocus')) boxes[0].focus();

    // authenticator.js marks the code invalid and clears it after a wrong code: show that on the boxes.
    new MutationObserver(() => {
        boxes.forEach(box => { box.readOnly = code.readOnly; });
        if (code.getAttribute('aria-invalid') !== 'true') return;
        code.removeAttribute('aria-invalid');
        boxes.forEach(box => { box.value = ''; });
        otp.removeAttribute('data-invalid');
        void otp.offsetWidth;
        otp.setAttribute('data-invalid', '');
        boxes[0].focus();
    }).observe(code, { attributes: true, attributeFilter: ['aria-invalid', 'readonly'] });
})();
