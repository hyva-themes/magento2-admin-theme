const path = require('node:path');
const { defineConfig } = require('@playwright/test');

// Playwright's error context can include the filled sign-in password.
process.env.PLAYWRIGHT_NO_COPY_PROMPT = '1';

const artifacts = path.join(__dirname, 'test-artifacts');

module.exports = defineConfig({
    testDir: './specs',
    // One sign-in for the run, shared by every worker.
    globalSetup: require.resolve('./global-setup.cjs'),
    outputDir: path.join(artifacts, 'results'),
    forbidOnly: !!process.env.CI,
    // The specs change shared records and per-user grid state, so they run one at a time.
    workers: 1,
    fullyParallel: false,
    retries: process.env.CI ? 1 : 0,
    timeout: 120_000,
    expect: { timeout: 20_000 },
    reporter: [
        ['list'],
        ['html', { outputFolder: path.join(artifacts, 'report'), open: 'never' }],
    ],
    use: {
        channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
        ignoreHTTPSErrors: process.env.PLAYWRIGHT_IGNORE_HTTPS_ERRORS === '1',
        viewport: { width: 1440, height: 1000 },
        locale: 'en-US',
        actionTimeout: 30_000,
        navigationTimeout: 60_000,
        screenshot: 'only-on-failure',
        // A trace records the typed sign-in password; turn it on locally with --trace on when needed.
        trace: 'off',
    },
});
