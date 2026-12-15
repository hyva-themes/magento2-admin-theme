const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('@playwright/test');
const { credentials, signIn, ADMIN_STATE } = require('./fixtures.cjs');

/**
 * One sign-in for the whole run, before any worker starts; every worker's browser contexts start from its cookies.
 * Workers signing in at the same moment as the same user trip Magento's admin CAPTCHA, which counts sign-in attempts
 * per user name: one of them is then refused with "Incorrect CAPTCHA" and its whole worker fails.
 */
module.exports = async config => {
    const { url } = credentials();
    const { channel, ignoreHTTPSErrors } = config.projects[0]?.use ?? {};
    const browser = await chromium.launch({ channel });
    try {
        const context = await browser.newContext({ ignoreHTTPSErrors });
        const page = await context.newPage();
        await page.goto(url, { waitUntil: 'domcontentloaded' });
        await signIn(page);
        fs.mkdirSync(path.dirname(ADMIN_STATE), { recursive: true });
        await context.storageState({ path: ADMIN_STATE });
    } finally {
        await browser.close();
    }
};
