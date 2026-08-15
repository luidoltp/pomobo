import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 2 : 0,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://127.0.0.1:8000',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
        {
            name: 'firefox',
            testMatch: ['**/firefox-login.spec.ts', '**/home.spec.ts', '**/transaction-navigation.spec.ts'],
            use: { ...devices['Desktop Firefox'] },
        },
        { name: 'mobile-chromium', use: { ...devices['Pixel 7'] } },
        {
            name: 'mobile-320',
            testMatch: ['**/feedback-ux.spec.ts', '**/transaction-navigation.spec.ts'],
            use: { ...devices['Pixel 5'], viewport: { width: 320, height: 800 } },
        },
        {
            name: 'mobile-360',
            testMatch: ['**/feedback-ux.spec.ts', '**/transaction-navigation.spec.ts'],
            use: { ...devices['Pixel 5'], viewport: { width: 360, height: 800 } },
        },
        {
            name: 'mobile-390',
            testMatch: ['**/feedback-ux.spec.ts', '**/transaction-navigation.spec.ts'],
            use: { ...devices['Pixel 5'], viewport: { width: 390, height: 844 } },
        },
    ],
});
