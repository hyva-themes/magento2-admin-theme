/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    function bindDaemon(widget) {
        const { urls, labels } = JSON.parse(widget.dataset.configDaemon);
        const button = widget.querySelector('[data-daemon-action]');
        const feedback = widget.querySelector('[data-daemon-status]');
        const permissions = widget.querySelector('[data-daemon-permissions]');
        const formKey = button.form?.elements.namedItem('form_key');
        const values = new Map([...widget.querySelectorAll('[data-daemon-value]')]
            .map(element => [element.dataset.daemonValue, element]));
        let action;

        // Resolves with { ok, data }: a refused action still answers with its message.
        function request(endpoint, body) {
            const { get, post } = window.hyvaAdminUtils;
            const url = new URL(urls[endpoint], document.baseURI);
            return (body ? post(url, body, { timeout: 0 }) : get(url)).then(data => ({ ok: true, data }), failure => {
                if (!failure.response) throw failure;
                return { ok: false, data: failure.body };
            });
        }

        async function refresh() {
            feedback.textContent = '';
            try {
                const { ok, data } = await request('status');
                if (!ok || typeof data.is_healthy !== 'boolean') {
                    throw new Error(labels.failed);
                }
                const log = data.formatted_log_size ? data.log_path + ' (' + data.formatted_log_size + ')'
                    : data.log_path + ' (' + labels.noLog + ')';
                const state = {
                    host: data.host,
                    status: data.is_healthy ? labels.running : labels.stopped,
                    pid: data.is_healthy ? data.daemon_state?.pid ?? labels.unknown : labels.none,
                    started: data.daemon_state?.started_at,
                    log,
                    lastLog: data.last_log_line,
                    cron: data.is_cron_manager_enabled ? labels.enabled : labels.disabled,
                    signal: data.restart_pending ? labels.pending : labels.none,
                };
                for (const [key, value] of Object.entries(state)) {
                    values.get(key).textContent = value || '—';
                }
                const issues = Array.isArray(data.non_writable_files) ? data.non_writable_files : [];
                permissions.querySelector('[data-daemon-files]').textContent = issues.join(', ');
                permissions.hidden = !issues.length;
                action = !data.is_healthy ? 'start' : (data.is_cron_manager_enabled ? 'restart' : 'stop');
                button.textContent = labels[action];
                button.hidden = !formKey;
            } catch {
                feedback.textContent = labels.failed;
                button.hidden = true;
            }
        }

        button.addEventListener('click', async () => {
            if (!action || button.disabled || (action !== 'start' && !window.confirm(labels[action + 'Prompt']))) {
                return;
            }
            button.disabled = true;
            button.textContent = labels.wait;
            feedback.textContent = '';
            try {
                const body = new URLSearchParams({ form_key: formKey.value });
                const { ok, data: result } = await request(action === 'start' ? 'start' : 'restart', body);
                if (!ok || !result.success) {
                    feedback.textContent = result.message || labels.actionFailed;
                    return;
                }
                if (action !== 'start') {
                    values.get('signal').textContent = labels.pending;
                }
                await new Promise(resolve => setTimeout(resolve, 5000));
                await refresh();
            } catch {
                feedback.textContent = labels.actionFailed;
            } finally {
                button.disabled = false;
                button.textContent = labels[action];
            }
        });
        refresh();
    }

    document.querySelectorAll('[data-config-daemon]').forEach(bindDaemon);
})();
