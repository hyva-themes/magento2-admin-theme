/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    function mountChart(summary) {
        const chart = summary.querySelector('[data-dashboard-chart]');
        const canvas = chart?.querySelector('[data-chart-canvas]');
        const context = canvas?.getContext('2d');
        if (!context) return;

        const points = [...chart.querySelectorAll('[data-chart-point]')].map(point => ({
            value: Number(point.dataset.chartPoint),
            period: point.firstElementChild.textContent.trim(),
            amount: point.lastElementChild.textContent.trim(),
        }));
        if (!points.length || points.some(point => !Number.isFinite(point.value))) return;

        const range = chart.querySelector('[data-chart-range]');
        const selectedPeriod = chart.querySelector('[data-chart-selected-period]');
        const selectedValue = chart.querySelector('[data-chart-selected-value]');
        const values = points.map(point => point.value);
        const minimum = Math.min(0, ...values);
        const maximum = Math.max(0, ...values);
        const axisValues = [...new Set([minimum, 0, maximum])];
        let active = points.length - 1;
        let plot = { left: 0, step: 0 };

        function draw() {
            const { width, height } = canvas.getBoundingClientRect();
            if (!width || !height) return;
            const ratio = window.devicePixelRatio || 1;
            const pixelWidth = Math.round(width * ratio);
            const pixelHeight = Math.round(height * ratio);
            if (canvas.width !== pixelWidth || canvas.height !== pixelHeight) {
                canvas.width = pixelWidth;
                canvas.height = pixelHeight;
            }
            context.setTransform(ratio, 0, 0, ratio, 0, 0);
            context.clearRect(0, 0, width, height);

            const style = getComputedStyle(chart);
            const color = name => style.getPropertyValue('--color-' + name).trim();
            context.font = '12px ' + style.fontFamily;
            const tick = value => value === 0 ? '0' : points.find(point => point.value === value).amount;
            const left = Math.max(...axisValues.map(value => context.measureText(tick(value)).width)) + 12;
            const step = (width - left - 4) / points.length;
            if (step <= 0) return;
            plot = { left, step };

            const top = 12;
            const bottom = height - 23;
            const span = maximum - minimum || 1;
            const y = value => bottom - (value - minimum) / span * (bottom - top);
            const zero = y(0);
            context.textBaseline = 'middle';
            context.textAlign = 'right';
            for (const value of axisValues) {
                const line = Math.round(y(value)) + 0.5;
                context.strokeStyle = color(value === 0 ? 'muted' : 'line');
                context.beginPath();
                context.moveTo(left, line);
                context.lineTo(width - 4, line);
                context.stroke();
                context.fillStyle = color('muted');
                context.fillText(tick(value), left - 8, line);
            }

            const padding = Math.min(4, step * 0.18);
            const barWidth = step - padding * 2;
            const bar = color('line-strong');
            const highlight = color('action');
            points.forEach(({ value }, index) => {
                if (value === 0 && index !== active) return;
                const x = left + index * step + padding;
                const top = Math.min(zero, y(value));
                context.fillStyle = index === active ? highlight : bar;
                context.fillRect(x, value === 0 ? zero - 1 : top, barWidth, Math.max(1, Math.abs(y(value) - zero)));
            });
            context.fillStyle = color('muted');
            context.textAlign = 'left';
            const first = points[0].period;
            const last = points.at(-1).period;
            context.fillText(first, left, height - 6);
            if (points.length > 1 && context.measureText(first + last).width + 12 < width - left - 4) {
                context.textAlign = 'right';
                context.fillText(last, width - 4, height - 6);
            }
        }

        function select(index) {
            if (!points[index]) return;
            active = index;
            const { period, amount } = points[index];
            selectedPeriod.textContent = period;
            selectedValue.textContent = amount;
            if (range) {
                range.value = index;
                range.setAttribute('aria-valuetext', period + ', ' + amount);
            }
            draw();
        }

        function selectFromPointer(event) {
            const x = event.clientX - canvas.getBoundingClientRect().left;
            if (!plot.step || x < plot.left) return;
            const index = Math.min(points.length - 1, Math.floor((x - plot.left) / plot.step));
            if (index !== active) select(index);
        }

        canvas.addEventListener('pointermove', event => {
            if (event.pointerType !== 'touch') selectFromPointer(event);
        });
        canvas.addEventListener('pointerup', selectFromPointer);
        range?.addEventListener('input', () => select(range.valueAsNumber));
        window.addEventListener('hyva-admin-appearance-change', draw);
        const resize = new ResizeObserver(draw);
        resize.observe(canvas);
        chart.querySelector('[data-chart-visual]').hidden = false;
        select(active);
        return () => {
            resize.disconnect();
            window.removeEventListener('hyva-admin-appearance-change', draw);
        };
    }

    const dashboard = document.querySelector('[data-admin-dashboard]');
    let summary = dashboard?.querySelector('[data-dashboard-summary]');
    const periods = dashboard?.querySelector('[data-dashboard-period]');
    const metricLink = summary?.querySelector('[data-dashboard-metric]');
    if (!periods || !metricLink) return;

    const route = new URL(metricLink.href);
    const status = dashboard.querySelector('[data-dashboard-update]');
    const original = document.querySelector('[data-admin-original-page]');
    const header = 'X-Hyva-Admin-Dashboard';
    let dispose = mountChart(summary);
    let pending;

    function parse(html) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        const fragment = template.content.firstElementChild;
        if (template.content.childNodes.length !== 1 || !fragment?.matches('[data-dashboard-summary]')
            || !fragment.querySelector('[data-dashboard-metric]') || fragment.querySelector('script, iframe, object, embed')
        ) {
            throw new Error('Unexpected dashboard summary');
        }
        return fragment;
    }

    function retarget(url, except) {
        const target = new URL(url, location.href);
        if (target.origin === route.origin) {
            if (except !== 'period') target.searchParams.set('period', summary.dataset.period);
            target.searchParams.set('dashboard_chart', summary.dataset.metric);
        }
        return target.href;
    }

    function updateNavigation() {
        for (const option of periods.options) {
            option.value = retarget(option.value, 'period');
            option.selected = new URL(option.value).searchParams.get('period') === summary.dataset.period;
        }
        // Update the shared picker without navigating again.
        periods.dispatchEvent(new Event('change'));
        for (const option of dashboard.querySelectorAll('[data-dashboard-scope] option')) {
            option.value = retarget(option.value);
        }
        for (const link of dashboard.querySelectorAll('[data-dashboard-view]')) link.href = retarget(link.href);
        if (original) original.href = retarget(original.href);
    }

    async function load(destination, followHistory = false) {
        if (pending?.destination.href === destination.href) return;
        pending?.controller.abort();
        const controller = new AbortController();
        const request = { controller, destination };
        pending = request;
        status.textContent = status.dataset.loading;
        summary.setAttribute('aria-busy', 'true');
        try {
            const result = await fetch(destination, {
                headers: { [header]: 'fragment' }, cache: 'no-store', mode: 'same-origin', redirect: 'error',
                signal: AbortSignal.any([controller.signal, AbortSignal.timeout(15000)]),
            });
            if (!result.ok || result.headers.get(header) !== 'fragment') throw new Error('Dashboard summary unavailable');
            const next = parse(await result.text());
            if (controller.signal.aborted) return;

            const focused = document.activeElement;
            const focusedMetric = summary.contains(focused) ? focused.dataset.dashboardMetric : null;
            const focusedRange = summary.contains(focused) && focused.matches('[data-chart-range]');
            const nextData = next.querySelector('[data-chart-data]');
            if (nextData) nextData.open = summary.querySelector('[data-chart-data]')?.open ?? false;
            if (!followHistory && destination.href !== location.href) {
                history.pushState({ ...history.state, hyvaAdminDashboard: route.pathname }, '', destination);
            }
            dispose?.();
            summary.replaceWith(next);
            summary = next;
            dispose = mountChart(summary);
            updateNavigation();
            if (focusedMetric) {
                [...summary.querySelectorAll('[data-dashboard-metric]')]
                    .find(link => link.dataset.dashboardMetric === focusedMetric)?.focus({ preventScroll: true });
            } else if (focusedRange) {
                summary.querySelector('[data-chart-range]')?.focus({ preventScroll: true });
            }
            status.textContent = status.dataset.updated;
        } catch {
            if (!controller.signal.aborted) {
                if (followHistory) location.reload();
                else location.assign(destination.href);
            }
        } finally {
            if (pending === request) {
                pending = null;
                summary.removeAttribute('aria-busy');
            }
        }
    }

    function navigate(event, href, preserve, current) {
        const destination = new URL(href, location.href);
        if (destination.origin !== route.origin || destination.pathname !== route.pathname) return;
        event.preventDefault();
        destination.searchParams.set(preserve, pending?.destination.searchParams.get(preserve) ?? current);
        if (!pending && destination.searchParams.get('period') === summary.dataset.period
            && destination.searchParams.get('dashboard_chart') === summary.dataset.metric) return;
        load(destination);
    }

    dashboard.addEventListener('hyva:admin-dashboard:navigate', event => {
        if (event.detail.control === periods) {
            navigate(event, event.detail.destination, 'dashboard_chart', summary.dataset.metric);
        }
    });
    dashboard.addEventListener('click', event => {
        const link = event.target.closest('a[data-dashboard-metric]');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        navigate(event, link.href, 'period', summary.dataset.period);
    });
    history.replaceState({ ...history.state, hyvaAdminDashboard: route.pathname }, '');
    window.addEventListener('popstate', event => {
        if (event.state?.hyvaAdminDashboard === route.pathname) load(new URL(location.href), true);
    });
})();
