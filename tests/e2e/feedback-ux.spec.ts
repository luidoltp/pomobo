import { expect, test, type APIRequestContext, type Locator, type Page } from '@playwright/test';

const users = {
    admin: { username: 'admin', password: 'Pomobo-Demo-Admin-2026' },
    writer: { username: 'john', password: 'Pomobo-Demo-Write-2026' },
    reader: { username: 'jane', password: 'Pomobo-Demo-Read-2026' },
};

async function seed(request: APIRequestContext): Promise<void> {
    const response = await request.post('/api/_e2e/demo');
    expect(response.status(), await response.text()).toBe(200);
}

async function login(page: Page, user: { username: string; password: string }): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Benutzername').fill(user.username);
    await page.getByLabel('Passwort').fill(user.password);
    await page.getByRole('button', { name: 'Anmelden' }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

async function logout(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Navigation öffnen' }).click();
    await page.getByRole('button', { name: 'Abmelden' }).click();
}
async function contrastRatio(locator: Locator): Promise<number> {
    return locator.evaluate(element => {
        const parse = (value: string): number[] => (value.match(/[\d.]+/g) ?? []).slice(0, 3).map(Number);
        const luminance = (rgb: number[]): number => {
            const channels = rgb.map(value => {
                const normalized = value / 255;

                return normalized <= 0.03928 ? normalized / 12.92 : ((normalized + 0.055) / 1.055) ** 2.4;
            });

            return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
        };
        const style = getComputedStyle(element);
        const foreground = luminance(parse(style.color));
        const background = luminance(parse(style.backgroundColor));

        return (Math.max(foreground, background) + 0.05) / (Math.min(foreground, background) + 0.05);
    });
}


test('covers dedicated booking, compact accounts and dashboard at every viewport', async ({ page, request }, testInfo) => {
    test.setTimeout(120_000);
    await seed(request);
    await login(page, users.writer);

    await expect(page.getByText('EUR', { exact: true })).toHaveCount(0);
    await expect(page.getByText('Hallo', { exact: false })).toContainText('Hallo John');
    await expect(page.getByText('Willkommen', { exact: false })).toHaveCount(0);
    await page.getByRole('button', { name: 'Navigation öffnen' }).click();
    await page.getByRole('link', { name: 'Letzte Buchungen' }).click();
    await expect(page).toHaveURL(/\/transactions\/recent$/);
    await expect(page.getByRole('heading', { name: 'Letzte Buchungen' })).toBeVisible();
    await expect(page.getByTestId('recent-transactions')).toBeVisible();
    await page.goto('/dashboard');
    const john = page.getByTestId('account-card').filter({ hasText: 'John' });
    await expect(john.locator('.amount-negative')).toHaveText('-€ 23,50');
    await expect(john.getByTestId('account-quick-action')).toHaveAttribute('href', /\/transactions\/create$/);
    await expect(john.locator('[data-account-info]')).toHaveCount(0);
    await expect(john).not.toContainText('Johns persönliches Taschengeldkonto');
    const cardTitle = await john.getByRole('heading', { name: 'John' }).boundingBox();
    const cardBalance = await john.locator('.balance').boundingBox();
    expect((cardBalance?.y ?? 100) - ((cardTitle?.y ?? 0) + (cardTitle?.height ?? 0))).toBeLessThanOrEqual(14);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBeTruthy();

    await john.getByTestId('account-quick-action').click();
    await expect(page).toHaveURL(/\/accounts\/\d+\/transactions\/create$/);
    await page.goto('/dashboard');
    await john.getByRole('link', { name: 'John öffnen' }).click();
    const accountUrl = page.url();
    await expect(page.getByTestId('transaction-form')).toHaveCount(0);
    await expect(page.locator('[data-account-info]')).toHaveCount(0);
    await expect(page.getByText('Johns persönliches Taschengeldkonto')).toHaveCount(0);
    const summary = await page.getByTestId('account-summary').boundingBox();
    const journal = await page.getByRole('heading', { name: 'Buchungen', exact: true }).boundingBox();
    expect((journal?.y ?? 100) - ((summary?.y ?? 0) + (summary?.height ?? 0))).toBeLessThanOrEqual(24);

    const bottomAction = page.getByTestId('account-bottom-action');
    await expect(bottomAction).toBeVisible();
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    const bottomBox = await bottomAction.boundingBox();
    expect((bottomBox?.y ?? -1) + (bottomBox?.height ?? 0)).toBeLessThanOrEqual((page.viewportSize()?.height ?? 0) + 1);
    expect(bottomBox?.y ?? -1).toBeGreaterThanOrEqual(0);
    await bottomAction.getByRole('link', { name: 'Neue Buchung' }).click();
    await expect(page).toHaveURL(/\/accounts\/\d+\/transactions\/create$/);

    await page.getByRole('link', { name: '← Zurück zu John' }).click();
    await expect(page).toHaveURL(accountUrl);
    await page.getByTestId('account-bottom-action').getByRole('link', { name: 'Neue Buchung' }).click();

    const form = page.getByTestId('transaction-form');
    await expect(form.getByLabel('Ausgabe')).toBeChecked();
    await expect(form.locator('.transaction-type-picker svg')).toHaveCount(2);
    await expect(form.locator('#note')).toHaveJSProperty('tagName', 'INPUT');
    await expect(form.locator('[data-balance-preview]')).toHaveText('Neuer Kontostand nach Buchung: —');
    const withdrawalLabel = form.getByLabel('Ausgabe').locator('..');
    const depositLabel = form.getByLabel('Einzahlung').locator('..');
    await expect(withdrawalLabel).toHaveCSS('background-color', 'rgb(253, 236, 236)');
    expect(await contrastRatio(withdrawalLabel)).toBeGreaterThanOrEqual(4.5);
    const withdrawal = await withdrawalLabel.boundingBox();
    const deposit = await depositLabel.boundingBox();
    expect(withdrawal).not.toBeNull();
    expect(deposit).not.toBeNull();
    expect(Math.abs((withdrawal?.y ?? 0) - (deposit?.y ?? 0))).toBeLessThanOrEqual(2);
    expect((withdrawal?.x ?? 0) + (withdrawal?.width ?? 0)).toBeLessThanOrEqual(deposit?.x ?? 0);

    const noteBefore = await form.locator('#note').boundingBox();
    await form.getByLabel('Betrag in EUR').fill('2,99');
    const noteAfter = await form.locator('#note').boundingBox();
    expect(Math.abs((noteBefore?.y ?? 0) - (noteAfter?.y ?? 0))).toBeLessThanOrEqual(2);
    await expect(form.locator('[data-balance-preview]')).toHaveText('Neuer Kontostand nach Buchung: -€ 26,49');
    await form.getByLabel('Einzahlung').check();
    await expect(depositLabel).toHaveCSS('background-color', 'rgb(231, 247, 237)');
    expect(await contrastRatio(depositLabel)).toBeGreaterThanOrEqual(4.5);
    await expect(form.locator('[data-balance-preview]')).toHaveText('Neuer Kontostand nach Buchung: -€ 20,51');

    await form.getByLabel('Betrag in EUR').fill('abc');
    await form.getByRole('button', { name: 'Buchen' }).click();
    await expect(page.getByRole('alert')).toContainText('Der Betrag hat ein ungültiges Format.');
    await expect(page.getByRole('alert')).not.toContainText('format is invalid');
    await form.getByLabel('Betrag in EUR').fill('2,99');
    await form.getByLabel('Notiz').fill('E2E Buchung');
    await form.getByRole('button', { name: 'Buchen' }).click();
    await expect(page).toHaveURL(/\/accounts\/\d+$/);
    await expect(page.getByTestId('account-balance')).toHaveText('-€ 20,51');

    const toggle = page.getByRole('button', { name: 'Journalfilter anzeigen' });
    const filters = page.locator('#journal-filters');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(filters).toBeHidden();
    await toggle.click();
    await filters.getByLabel('Notiz').fill('Eis');
    await filters.getByRole('button', { name: 'Filtern' }).click();
    await expect(page).toHaveURL(/note=Eis/);
    await expect(page.locator('.active-filter-dot')).toBeVisible();
    await page.getByRole('button', { name: 'Journalfilter anzeigen' }).click();
    await page.getByRole('link', { name: 'Filter zurücksetzen' }).click();

    const row = page.getByTestId('transaction-row').filter({ hasText: 'Eis' });
    await expect(row).not.toContainText(/\d{2}:\d{2}/);
    await row.click();
    await expect(page.locator('.detail-grid')).toContainText(/\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}/);

    await logout(page);
    await login(page, users.reader);
    const readerJohn = page.getByTestId('account-card').filter({ hasText: 'John' });
    await expect(readerJohn.getByTestId('account-quick-action')).toHaveCount(0);
    await readerJohn.getByRole('link', { name: 'John öffnen' }).click();
    await expect(page.getByTestId('account-bottom-action')).toHaveCount(0);
    const forbidden = await page.goto(page.url() + '/transactions/create');
    expect(forbidden?.status()).toBe(403);

    const expectedWidths: Record<string, number> = { 'mobile-320': 320, 'mobile-360': 360, 'mobile-390': 390 };
    if (testInfo.project.name in expectedWidths) expect(page.viewportSize()?.width).toBe(expectedWidths[testInfo.project.name]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBeTruthy();
});

test('persists personal account ordering and manages color profiles', async ({ page, request }, testInfo) => {
    test.skip(testInfo.project.name !== 'chromium', 'The cross-user management journey runs once on desktop.');
    test.setTimeout(120_000);
    await seed(request);

    await login(page, users.reader);
    await page.goto('/profil');
    await page.getByRole('button', { name: 'John nach oben' }).click();
    await page.getByRole('button', { name: 'Kontoreihenfolge speichern' }).click();
    await page.goto('/dashboard');
    await expect(page.getByTestId('account-card').nth(0)).toContainText('John');
    await logout(page);
    await login(page, users.writer);
    await expect(page.getByTestId('account-card').nth(0)).toContainText('Jane');
    await logout(page);
    await login(page, users.reader);
    await expect(page.getByTestId('account-card').nth(0)).toContainText('John');
    await logout(page);

    await login(page, users.admin);
    await page.goto('/admin/recurring');
    const rule = page.getByTestId('recurring-card').filter({ hasText: 'Wöchentliches Taschengeld' });
    await expect(rule).toContainText('John');
    await rule.click();
    await page.getByLabel('Notiz').fill('Taschengeld am Montag');
    await page.getByRole('button', { name: 'Änderungen speichern' }).click();
    await expect(page.getByTestId('recurring-card')).toContainText('Taschengeld am Montag');
    page.once('dialog', dialog => dialog.accept());
    await page.getByTestId('recurring-card').filter({ hasText: 'Taschengeld am Montag' }).click();
    await page.getByRole('button', { name: 'Endgültig löschen', exact: true }).click();
    await expect(page.getByTestId('recurring-card').filter({ hasText: 'Taschengeld am Montag' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Neue automatische Buchung' })).toBeVisible();

    await page.goto('/admin/settings');
    const blue = page.getByTestId('color-profile').filter({ hasText: 'Blau' });
    await expect(blue).toContainText('Geschütztes Systemprofil');
    await expect(blue.getByRole('link', { name: 'Bearbeiten' })).toHaveCount(0);
    await expect(blue.getByRole('button', { name: /Blau löschen/ })).toHaveCount(0);
    await page.getByRole('link', { name: 'Neues Farbprofil' }).click();
    await page.getByLabel('Name').fill('Meer');
    await page.getByRole('button', { name: 'Farbprofil erstellen' }).click();
    const sea = page.getByTestId('color-profile').filter({ hasText: 'Meer' });
    await sea.getByRole('link', { name: 'Bearbeiten' }).click();
    await page.getByLabel('Name').fill('Meer Neu');
    await page.getByRole('button', { name: 'Farbprofil speichern' }).click();
    await logout(page);

    await login(page, users.writer);
    await page.goto('/profil');
    await page.getByLabel('Meer Neu').check();
    await page.getByRole('button', { name: 'Design speichern' }).click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'meer');
    await expect(page.locator('html')).toHaveAttribute('style', /--color-primary:#075985/i);
    await logout(page);

    await login(page, users.admin);
    await page.goto('/admin/settings');
    await page.getByTestId('color-profile').filter({ hasText: 'Meer Neu' }).getByRole('button', { name: /löschen/ }).click();
    await logout(page);
    await login(page, users.writer);
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'blue');
});
