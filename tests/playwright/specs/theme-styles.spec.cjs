const { test, expect, openFromMenu, expectNative } = require('../fixtures.cjs');

// Looks go through named styles (layout XML, hyva.admin.style.classes) so a child theme can override them; scripts read
// them from window.hyvaAdminStyles. These checks stay on the page's own map, so they hold for any theme.

test('window.hyvaAdminStyles resolves the named styles the page prints, and falls back for an unknown name', async ({ adminPage: page }) => {
    const warnings = [];
    page.on('console', message => { if (message.type() === 'warning') warnings.push(message.text()); });
    await openFromMenu(page, 'catalog/product/');
    await expectNative(page);

    const styles = await page.evaluate(() => {
        const api = window.hyvaAdminStyles;
        if (!api) return null;
        const map = JSON.parse(document.getElementById('hyva-admin-style-classes')?.dataset.styles || '{}');
        const names = Object.keys(map);
        return {
            frozen: Object.isFrozen(api),
            count: names.length,
            sameAsMap: names.every(name => api.has(name) && api.get(name) === map[name]),
            // A named style whose classes an element of the page carries (the page prints what it uses).
            used: names.find(name => map[name].trim() && document.querySelector(
                map[name].trim().split(/\s+/).map(c => '.' + CSS.escape(c)).join(''))) ?? null,
            button: api.button('default', 'primary'),
            buttonName: api.has('button(default,primary)') ? map['button(default,primary)'] : null,
            unknown: api.get('claude-tmp.no-such-style', 'fallback-class'),
            hasUnknown: api.has('claude-tmp.no-such-style'),
            from: api.from(document.createElement('div'), 'data-none'),
        };
    });
    expect(styles, 'window.hyvaAdminStyles is on the page').not.toBeNull();
    expect(styles.frozen).toBe(true);
    expect(styles.count, 'the page prints its named styles').toBeGreaterThan(0);
    expect(styles.sameAsMap, 'every printed name resolves to its classes').toBe(true);
    expect(styles.used, 'an element of the page carries the classes of a named style').not.toBeNull();
    if (styles.buttonName !== null) expect(styles.button).toBe(styles.buttonName);
    expect(styles.unknown).toBe('fallback-class');
    expect(styles.hasUnknown).toBe(false);
    expect(styles.from).toEqual({});
    // An unknown name is reported once, naming the layout handle to add it to.
    await page.evaluate(() => window.hyvaAdminStyles.get('claude-tmp.no-such-style'));
    expect(warnings.filter(text => text.includes('claude-tmp.no-such-style'))).toHaveLength(1);
    expect(warnings.find(text => text.includes('claude-tmp.no-such-style'))).toContain('hyva.admin.style.classes');

});
