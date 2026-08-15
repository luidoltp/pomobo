import { expect, test, type APIRequestContext, type Page } from '@playwright/test';

const users = {
    admin: { username: 'admin', password: 'Pomobo-Demo-Admin-2026' },
    writer: { username: 'john', password: 'Pomobo-Demo-Write-2026' },
};

async function seed(request: APIRequestContext): Promise<void> {
    const response = await request.post('/api/_e2e/demo');
    expect(response.status(), await response.text()).toBe(200);
}

async function login(page: Page, user: { username: string; password: string }): Promise<void> {
    await page.goto('/login');
    await page.locator('#username').fill(user.username);
    await page.locator('#password').fill(user.password);
    await page.locator('form').getByRole('button').click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

async function logout(page: Page): Promise<void> {
    await page.locator('[data-menu-button]').click();
    await page.locator('.drawer-logout button').click();
    await expect(page).toHaveURL(/\/login$/);
}

test('keeps pagination compact and returns to the real transaction origin', async ({ browser, page, request }) => {
    test.setTimeout(120_000);
    await seed(request);
    await login(page, users.writer);

    const shared = page.getByTestId('account-card').filter({ hasText: 'Shared activities' });
    const sharedUrl = await shared.locator('.account-card-link').getAttribute('href');
    const johnUrl = await page.getByTestId('account-card').filter({ hasText: 'John' }).locator('.account-card-link').getAttribute('href');
    expect(sharedUrl).toBeTruthy();
    expect(johnUrl).toBeTruthy();
    const sharedPath = sharedUrl!;
    const johnPath = johnUrl!;

    await page.goto(sharedPath);
    const pagination = page.getByTestId('pagination');
    await expect(pagination).toBeVisible();
    const next = pagination.locator('[data-testid="pagination-next"]:visible');
    const iconBox = await next.locator('svg').boundingBox();
    const targetBox = await next.boundingBox();
    expect(iconBox?.width ?? 100).toBeLessThanOrEqual(20);
    expect(iconBox?.height ?? 100).toBeLessThanOrEqual(20);
    expect(targetBox?.width ?? 0).toBeGreaterThanOrEqual(44);
    expect(targetBox?.height ?? 0).toBeGreaterThanOrEqual(44);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBeTruthy();

    await next.click();
    await expect(page).toHaveURL(/page=2/);
    await expect(pagination.locator('[aria-current="page"]:visible')).toContainText('2');
    await expect(pagination.locator('[data-testid="pagination-previous"]:visible')).toBeVisible();

    const journalRows = page.getByTestId('transaction-row');
    await journalRows.last().scrollIntoViewIfNeeded();
    const scrollBefore = await page.evaluate(() => window.scrollY);
    expect(scrollBefore).toBeGreaterThan(50);
    await journalRows.last().click();
    const detailUrl = page.url();
    await page.locator('[data-native-back]').click();
    await expect(page).toHaveURL(/page=2/);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(50);

    await page.goto('/transactions/recent');
    const recentNext = page.locator('[data-testid="pagination-next"]:visible');
    const recentIconBox = await recentNext.locator('svg').boundingBox();
    const recentTargetBox = await recentNext.boundingBox();
    expect(recentIconBox?.width ?? 100).toBeLessThanOrEqual(20);
    expect(recentIconBox?.height ?? 100).toBeLessThanOrEqual(20);
    expect(recentTargetBox?.width ?? 0).toBeGreaterThanOrEqual(44);
    expect(recentTargetBox?.height ?? 0).toBeGreaterThanOrEqual(44);
    await recentNext.click();
    await expect(page).toHaveURL(/\/transactions\/recent\?page=2$/);
    await page.locator('[data-testid="recent-transactions"] .transaction-row').last().click();
    await page.locator('[data-native-back]').click();
    await expect(page).toHaveURL(/\/transactions\/recent\?page=2$/);

    const directContext = await browser.newContext({
        storageState: await page.context().storageState(),
    });
    const direct = await directContext.newPage();
    await direct.goto(detailUrl);
    await direct.locator('[data-native-back]').click();
    await expect(direct).toHaveURL(/\/accounts\/\d+$/);
    await directContext.close();

    await page.goto(johnPath + '?note=' + encodeURIComponent('Automatically locked expense'));
    const automatic = page.getByTestId('transaction-row').filter({ hasText: 'Automatically locked expense' });
    await expect(automatic.getByTestId('transaction-lock')).toHaveAttribute('aria-label', 'Gesperrt');
    await automatic.click();
    await expect(page.locator('h1').getByTestId('transaction-lock')).toHaveAttribute('aria-label', 'Gesperrt');

    await page.goto(johnPath + '?note=Eis');
    const open = page.getByTestId('transaction-row').filter({ hasText: 'Eis' });
    await expect(page.getByTestId('transaction-row').filter({ hasText: 'Eis' }).getByTestId('transaction-lock')).toHaveCount(0);
    await open.click();
    await expect(page.getByTestId('transaction-lock')).toHaveCount(0);

    await page.goto(sharedPath + '?note=' + encodeURIComponent('Manual lock example'));
    const manual = page.getByTestId('transaction-row').filter({ hasText: 'Manual lock example' });
    await expect(manual.getByTestId('transaction-lock')).toHaveAttribute('aria-label', 'Gesperrt');

    await page.goto(sharedPath + '?note=' + encodeURIComponent('Corrected demo booking'));
    await expect(page.getByTestId('transaction-row').filter({ hasText: 'Corrected demo booking' }).getByTestId('transaction-lock')).toHaveCount(0);

    await page.goto('/transactions/recent');
    await expect(page.locator('[data-testid="recent-transactions"] .transaction-row').filter({ hasText: 'Manual lock example' }).getByTestId('transaction-lock')).toHaveCount(1);
    await expect(page.locator('[data-testid="recent-transactions"] .transaction-row').filter({ hasText: 'Corrected demo booking' }).getByTestId('transaction-lock')).toHaveCount(0);

    await page.goto('/profil');
    await page.locator('#locale').selectOption('en');
    await page.getByRole('button', { name: 'Sprache speichern' }).click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await page.goto(johnPath + '?note=' + encodeURIComponent('Automatically locked expense'));
    await expect(page.getByTestId('transaction-lock')).toHaveAttribute('aria-label', 'Locked');

    await logout(page);
    await login(page, users.admin);
    await page.goto('/admin/accounts');
    await page.locator('.card').filter({ hasText: 'John' }).getByRole('link', { name: 'Bearbeiten' }).click();
    const adminBack = page.locator('.back-link');
    await expect(adminBack).not.toHaveAttribute('data-native-back', '');
    await expect(adminBack).toHaveAttribute('href', /\/admin\/accounts$/);
    await adminBack.click();
    await expect(page).toHaveURL(/\/admin\/accounts$/);
});
