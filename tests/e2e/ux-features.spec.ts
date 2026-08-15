import { expect, test, type APIRequestContext, type Page } from '@playwright/test';

const users = {
    admin: { username: 'admin', password: 'Pomobo-Demo-Admin-2026' },
    writer: { username: 'john', password: 'Pomobo-Demo-Write-2026' },
    reader: { username: 'jane', password: 'Pomobo-Demo-Read-2026' },
};

async function seedDemo(request: APIRequestContext): Promise<void> {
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
    const menu = page.getByRole('button', { name: 'Navigation öffnen' });
    await menu.click();
    await page.getByRole('button', { name: 'Abmelden' }).click();
    await expect(page).toHaveURL(/\/login$/);
}

test('covers responsive navigation, journal revisions, themes, and dynamic PWA metadata', async ({ page, request }) => {
    test.setTimeout(120_000);
    await seedDemo(request);
    await login(page, users.writer);

    await expect(page).toHaveTitle(/Pomobo Demo/);
    await expect(page.locator('.brand')).toContainText('Pomobo Demo');
    await expect(page.getByText('READ', { exact: true })).toHaveCount(0);
    await expect(page.getByText('WRITE', { exact: true })).toHaveCount(0);
    await expect(page.getByText('Konto ansehen', { exact: true })).toHaveCount(0);

    const card = page.getByTestId('account-card').filter({ hasText: 'John' });
    await expect(card.getByRole('link', { name: 'John öffnen' })).toHaveAttribute('href', /\/accounts\/\d+$/);
    await card.getByRole('link', { name: 'John öffnen' }).click();

    await expect(page.getByTestId('transaction-form')).toHaveCount(0);
    await page.getByTestId('account-bottom-action').getByRole('link', { name: 'Neue Buchung' }).click();
    const booking = page.getByTestId('transaction-form');
    await expect(booking.getByLabel('Ausgabe')).toBeChecked();
    await expect(booking.getByLabel('Einzahlung')).not.toBeChecked();
    await page.getByRole('link', { name: '← Zurück zu John' }).click();
    await expect(page.getByTestId('transaction-form')).toHaveCount(0);

    const filters = page.locator('#journal-filters');
    const filterToggle = page.locator('[data-filter-toggle]');
    await expect(filterToggle).toBeVisible();
    await expect(filterToggle).toHaveAttribute('aria-expanded', 'false');
    await expect(filters).toBeHidden();
    await filterToggle.click();
    await expect(filters).toBeVisible();
    await expect(filterToggle).toHaveAttribute('aria-expanded', 'true');

    const birthday = page.getByTestId('transaction-row').filter({ hasText: 'Geburtstagsgeld' });
    const ice = page.getByTestId('transaction-row').filter({ hasText: 'Eis' });
    await expect(birthday.locator('.amount-positive')).toContainText('€');
    await expect(birthday.locator('.amount-positive')).not.toContainText('+');
    await expect(ice.locator('.amount-negative')).toContainText('-€');
    await expect(ice).toHaveAttribute('href', /\/transactions\/\d+$/);

    await ice.click();
    await page.getByLabel('Betrag in EUR').first().fill('4,00');
    await page.getByLabel('Notiz').first().fill('Eis korrigiert');
    await page.getByRole('button', { name: 'Korrektur speichern' }).click();
    await expect(page.getByText('Buchung wurde revisionssicher korrigiert.')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Korrekturhistorie' })).toBeVisible();
    await expect(page.getByText(/-€ 4,50 → -€ 4,00/)).toBeVisible();

    await page.getByRole('link', { name: 'John', exact: true }).click();
    await expect(page.getByTestId('account-balance')).toHaveText('-€ 23,00');
    await expect(page.getByTestId('transaction-row').filter({ hasText: 'Eis korrigiert' }).locator('.badge')).toHaveText('korrigiert');

    await page.getByTestId('transaction-row').filter({ hasText: 'Eis korrigiert' }).click();
    await page.getByRole('button', { name: 'Revisionssicher löschen' }).click();
    await expect(page.getByText('Buchung wurde revisionssicher gelöscht.')).toBeVisible();
    await expect(page.getByText('Vertrauliche Originalnotiz')).toHaveCount(0);
    await page.getByRole('link', { name: 'John', exact: true }).click();
    await expect(page.getByTestId('account-balance')).toHaveText('-€ 19,00');
    const deleted = page.getByTestId('transaction-row').filter({ hasText: 'gelöschte Buchung' });
    await expect(deleted).toBeVisible();
    await expect(deleted).not.toContainText('Eis');

    await logout(page);
    await login(page, users.reader);
    await page.getByTestId('account-card').filter({ hasText: 'John' }).getByRole('link', { name: 'John öffnen' }).click();
    await birthday.click();
    await expect(page.getByRole('button', { name: 'Korrektur speichern' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Revisionssicher löschen' })).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Direkt bearbeiten' })).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Direkt löschen' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Navigation öffnen' }).click();
    await expect(page.getByRole('complementary', { name: 'Hauptnavigation' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('button', { name: 'Navigation öffnen' })).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByRole('button', { name: 'Navigation öffnen' })).toBeFocused();

    await page.goto('/profil');
    await page.getByLabel('Lila').check();
    await page.getByRole('button', { name: 'Design speichern' }).click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'purple');

    await logout(page);
    await login(page, users.admin);
    await page.getByTestId('account-card').filter({ hasText: 'John' }).getByRole('link', { name: 'John öffnen' }).click();
    const allowance = page.getByTestId('transaction-row').filter({ hasText: 'Taschengeld' });
    await allowance.click();
    await page.locator('#admin-amount').fill('6,00');
    await page.locator('#admin-note').fill('Taschengeld direkt');
    await page.getByLabel('Änderungsgrund').fill('Beleg nachgetragen');
    await page.getByRole('button', { name: 'Direkt und auditiert bearbeiten' }).click();
    await expect(page.getByText('Buchung wurde direkt bearbeitet und auditiert.')).toBeVisible();
    await page.getByRole('link', { name: 'John', exact: true }).click();
    const directlyEdited = page.getByTestId('transaction-row').filter({ hasText: 'Taschengeld direkt' });
    await expect(directlyEdited).toBeVisible();
    await expect(directlyEdited).not.toContainText('korrigiert');

    await directlyEdited.click();
    await expect(page.getByRole('heading', { name: 'Direkt löschen' })).toBeVisible();
    await page.getByLabel('Grund für die Direktlöschung').fill('E2E Direktlöschung');
    page.once('dialog', dialog => dialog.accept());
    await page.getByRole('button', { name: 'Direkt und auditiert löschen' }).click();
    await expect(page.getByText('Buchung wurde direkt gelöscht und auditiert.')).toBeVisible();
    await expect(page.getByTestId('transaction-row').filter({ hasText: 'Taschengeld direkt' })).toHaveCount(0);
    await expect(page.getByTestId('account-balance')).toHaveText('-€ 24,00');
    await page.goto('/transactions/recent');
    await expect(page.locator('[data-testid="recent-transactions"]').getByText('Taschengeld direkt')).toHaveCount(0);


    await page.goto('/admin/audit');
    await expect(page.getByText('transaction.direct_updated', { exact: true })).toBeVisible();
    await expect(page.getByText(/Beleg nachgetragen/)).toBeVisible();
    await expect(page.getByText('Buchung direkt gelöscht', { exact: true })).toBeVisible();
    await expect(page.getByText(/E2E Direktlöschung/)).toBeVisible();

    const manifest = await request.get('/manifest.webmanifest');
    expect(manifest.ok()).toBeTruthy();
    expect((await manifest.json()).name).toBe('Pomobo Demo');
    expect((await request.get('/pomobo-assets/icons/icon-192.png')).ok()).toBeTruthy();
    expect((await request.get('/pomobo-assets/icons/icon-512.png')).ok()).toBeTruthy();
});

test('shows automatic locks and supports administrator lock overrides', async ({ page, request }, testInfo) => {
    test.skip(testInfo.project.name !== 'chromium', 'The administrative lock journey runs once on desktop.');
    await seedDemo(request);
    await login(page, users.admin);

    const john = page.getByTestId('account-card').filter({ hasText: 'John' });
    const activity = page.getByTestId('account-card').filter({ hasText: 'Shared activities' });
    const johnUrl = await john.locator('.account-card-link').getAttribute('href');
    const activityUrl = await activity.locator('.account-card-link').getAttribute('href');
    expect(johnUrl).toBeTruthy();
    expect(activityUrl).toBeTruthy();

    await page.goto(johnUrl + '?note=Automatically%20locked%20expense');
    await page.getByTestId('transaction-row').filter({ hasText: 'Automatically locked expense' }).click();
    await expect(page.getByText('Automatisch gesperrt')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Korrektur speichern' })).toHaveCount(0);

    await page.goto(activityUrl + '?note=Recent%20demo%20entry%2026');
    await page.getByTestId('transaction-row').filter({ hasText: 'Recent demo entry 26' }).click();
    const lockForm = page.locator('form[action$="/lock"]');
    await lockForm.getByLabel('Administrativer Grund').fill('E2E Sperrprüfung');
    page.once('dialog', dialog => dialog.accept());
    await lockForm.getByRole('button', { name: 'Buchung sperren' }).click();
    await expect(page.getByText('Die Buchung wurde gesperrt.')).toBeVisible();
    await expect(page.getByText('Administrativ gesperrt')).toBeVisible();
    await expect(page.getByTestId('transaction-lock')).toHaveAttribute('aria-label', 'Gesperrt');

    const unlockForm = page.locator('form[action$="/unlock"]');
    await unlockForm.getByLabel('Administrativer Grund').fill('E2E Ausnahme');
    page.once('dialog', dialog => dialog.accept());
    await unlockForm.getByRole('button', { name: 'Buchung entsperren' }).click();
    await expect(page.getByText('Die Buchung wurde entsperrt.')).toBeVisible();
    await expect(page.getByText(/automatische Sperre ist für diese Buchung deaktiviert/)).toBeVisible();
    await expect(page.getByTestId('transaction-lock')).toHaveCount(0);
});
