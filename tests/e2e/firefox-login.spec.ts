import { expect, test } from '@playwright/test';

test('Firefox keeps CSRF and session state through failed and repeated sign-ins', async ({ page, request }) => {
    const seeded = await request.post('/api/_e2e/demo');
    expect(seeded.status(), await seeded.text()).toBe(200);

    await page.goto('/login');
    await expect(page.locator('input[name="_token"]')).toHaveAttribute('value', /.+/);
    await page.getByLabel('Benutzername').fill('admin');
    await page.getByLabel('Passwort').fill('wrong-password');
    const failed = page.waitForResponse(response => response.url().endsWith('/login') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Anmelden' }).click();
    expect((await failed).status()).not.toBe(419);
    await expect(page).toHaveURL(/\/login$/);

    await page.getByLabel('Passwort').fill('Pomobo-Demo-Admin-2026');
    const success = page.waitForResponse(response => response.url().endsWith('/login') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Anmelden' }).click();
    expect((await success).status()).not.toBe(419);
    await expect(page).toHaveURL(/\/dashboard$/);

    await page.reload();
    await expect(page).toHaveURL(/\/dashboard$/);
    await page.getByRole('button', { name: 'Navigation öffnen' }).click();
    await page.getByRole('button', { name: 'Abmelden' }).click();
    await expect(page).toHaveURL(/\/login$/);

    await page.getByLabel('Benutzername').fill('admin');
    await page.getByLabel('Passwort').fill('Pomobo-Demo-Admin-2026');
    await page.getByRole('button', { name: 'Anmelden' }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
});
