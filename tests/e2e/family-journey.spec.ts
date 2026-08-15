import { expect, test, type APIRequestContext, type Page } from '@playwright/test';

const admin = { username: 'admin', password: 'Admin-passwort-123' };
const familyPassword = 'Familie-passwort-123';

async function resetApplication(request: APIRequestContext): Promise<void> {
    const response = await request.post('/api/_e2e/reset');
    expect(response.status(), await response.text()).toBe(200);
}

async function login(page: Page, username: string, password: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Benutzername').fill(username);
    await page.getByLabel('Passwort').fill(password);
    await page.getByRole('button', { name: 'Anmelden' }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

async function logout(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Navigation öffnen' }).click();
    await page.getByRole('button', { name: 'Abmelden' }).click();
    await expect(page).toHaveURL(/\/login$/);
}

async function createUser(page: Page, username: string, displayName: string): Promise<void> {
    await page.goto('/admin/users/create');
    await page.getByLabel('Benutzername').fill(username);
    await page.getByLabel('Anzeigename').fill(displayName);
    await page.getByLabel('Passwort', { exact: true }).fill(familyPassword);
    await page.getByLabel('Passwort bestätigen').fill(familyPassword);
    await page.getByRole('button', { name: 'Benutzer erstellen' }).click();
    await expect(page.getByRole('heading', { level: 2, name: displayName })).toBeVisible();
}

test('completes the deterministic Pomobo family journey through UI and API', async ({ page, request }) => {
    test.setTimeout(120_000);
    await resetApplication(request);
    await login(page, admin.username, admin.password);
    await createUser(page, 'mama', 'Mama');
    await createUser(page, 'papa', 'Papa');
    await createUser(page, 'anna', 'Anna');

    await page.goto('/admin/accounts/create');
    await page.getByLabel('Name').fill('Anna');
    await page.getByLabel(/Beschreibung/).fill('Annas Taschengeldkonto');
    await page.getByRole('button', { name: 'Konto anlegen' }).click();
    await expect(page).toHaveURL(/\/admin\/accounts\/\d+\/edit$/);
    const accountId = new URL(page.url()).pathname.match(/accounts\/(\d+)\/edit/)?.[1];
    expect(accountId).toBeTruthy();

    await page.getByLabel('Mama').selectOption('write');
    await page.getByLabel('Papa').selectOption('write');
    await page.getByLabel('Anna').selectOption('read');
    await page.getByRole('button', { name: 'Berechtigungen speichern' }).click();
    await expect(page.getByText('Berechtigungen wurden aktualisiert.')).toBeVisible();

    await logout(page);
    await login(page, 'mama', familyPassword);
    await page.getByRole('link', { name: 'Neue Buchung für Anna', exact: true }).click();
    const mamaTransactionForm = page.getByTestId('transaction-form');
    await expect(mamaTransactionForm.getByLabel('Ausgabe')).toBeChecked();
    await mamaTransactionForm.getByLabel('Einzahlung').check();
    await mamaTransactionForm.getByLabel('Betrag in EUR').fill('20,00');
    await mamaTransactionForm.getByLabel(/Notiz/).fill('Geburtstagsgeld');
    await mamaTransactionForm.getByRole('button', { name: 'Buchen' }).click();
    await expect(page.getByTestId('account-balance')).toHaveText('€ 20,00');

    await logout(page);
    await login(page, 'papa', familyPassword);
    await page.getByRole('link', { name: 'Neue Buchung für Anna', exact: true }).click();
    const papaTransactionForm = page.getByTestId('transaction-form');
    await papaTransactionForm.getByLabel('Ausgabe').check();
    await papaTransactionForm.getByLabel('Betrag in EUR').fill('4,50');
    await papaTransactionForm.getByLabel(/Notiz/).fill('Eis');
    await papaTransactionForm.getByRole('button', { name: 'Buchen' }).click();
    await expect(page.getByTestId('account-balance')).toHaveText('€ 15,50');

    await logout(page);
    await login(page, 'anna', familyPassword);
    await page.getByRole('link', { name: 'Anna öffnen', exact: true }).click();
    await expect(page.getByTestId('account-balance')).toHaveText('€ 15,50');
    await expect(page.getByText('Geburtstagsgeld', { exact: true })).toBeVisible();
    await expect(page.getByText('Eis', { exact: true })).toBeVisible();
    await expect(page.getByTestId('transaction-form')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Buchen' })).toHaveCount(0);

    await logout(page);
    await login(page, admin.username, admin.password);
    await page.goto('/admin/recurring');
    await page.getByRole('link', { name: 'Neue automatische Buchung' }).click();
    await page.getByLabel('Konto').selectOption({ label: 'Anna' });
    await page.getByLabel('Typ').selectOption('deposit');
    await page.getByLabel('Betrag').fill('5,00');
    await page.getByLabel('Notiz').fill('Taschengeld');
    await page.getByLabel('Intervallart').selectOption('weekly');
    await page.getByLabel('Alle').fill('1');
    await page.getByLabel(/Wochentag/).selectOption('1');
    await page.locator('#starts_on').fill('2026-01-05');
    await page.getByRole('button', { name: 'Automatische Buchung anlegen' }).click();
    await expect(page.getByTestId('recurring-card').filter({ hasText: 'Taschengeld' })).toContainText('€ 5,00');

    const recurring = await request.post('/api/_e2e/run-recurring');
    expect(recurring.status(), await recurring.text()).toBe(200);
    expect(await recurring.json()).toEqual({
        today: '2026-01-05',
        first_run: 1,
        second_run: 0,
        runs: 1,
        recurring_transactions: 1,
    });

    await page.goto('/accounts/' + accountId);
    await expect(page.getByTestId('account-balance')).toHaveText('€ 20,50');
    await expect(page.getByText('Taschengeld', { exact: true })).toHaveCount(1);

    await page.goto('/admin/api-tokens');
    await page.getByLabel('Name').fill('Anna Read');
    await page.getByLabel('Anna').selectOption('read');
    await page.getByRole('button', { name: 'Token erstellen' }).click();
    const readToken = (await page.getByTestId('plain-api-token').textContent())?.trim();
    expect(readToken).toBeTruthy();

    const balanceResponse = await request.get('/api/v1/accounts/' + accountId + '/balance', {
        headers: { Authorization: 'Bearer ' + readToken },
    });
    expect(balanceResponse.status()).toBe(200);
    expect(await balanceResponse.json()).toEqual({ data: { account_id: Number(accountId), balance_minor: 2050, balance_cents: 2050, income_cents: 2500, expense_cents: 450, currency: 'EUR' } });

    await page.getByLabel('Name').fill('Anna Write');
    await page.getByLabel('Anna').selectOption('write');
    await page.getByRole('button', { name: 'Token erstellen' }).click();
    const writeToken = (await page.getByTestId('plain-api-token').textContent())?.trim();
    expect(writeToken).toBeTruthy();

    const apiBooking = await request.post('/api/v1/accounts/' + accountId + '/transactions', {
        headers: { Authorization: 'Bearer ' + writeToken, 'Idempotency-Key': 'e2e-drink-2026-01-05' },
        data: { type: 'withdrawal', amount_minor: 250, note: 'Getränk' },
    });
    expect(apiBooking.status(), await apiBooking.text()).toBe(201);
    expect((await apiBooking.json()).data).toMatchObject({ account_id: Number(accountId), type: 'withdrawal', amount_minor: 250, note: 'Getränk', balance_minor: 1800 });

    await logout(page);
    await login(page, 'anna', familyPassword);
    await page.goto('/accounts/' + accountId);
    await expect(page.getByText('Getränk', { exact: true })).toBeVisible();
    await expect(page.getByTestId('account-balance')).toHaveText('€ 18,00');

    await logout(page);
    await login(page, admin.username, admin.password);
    await createUser(page, 'ohne_rechte', 'Ohne Rechte');
    await logout(page);
    await login(page, 'ohne_rechte', familyPassword);
    await expect(page.getByRole('link', { name: 'Anna öffnen', exact: true })).toHaveCount(0);
    await expect(page.getByText('Annas Taschengeldkonto')).toHaveCount(0);

    const forbidden = await page.goto('/accounts/' + accountId);
    expect(forbidden?.status()).toBe(403);
});
