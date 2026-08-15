import { expect, test } from '@playwright/test';

test('switches user locale without mixed UI and shows version and update UI', async ({ page, request }, testInfo) => {
    test.skip(testInfo.project.name !== 'chromium', 'The bilingual administration journey runs once on desktop.');
    const seeded = await request.post('/api/_e2e/demo');
    expect(seeded.status(), await seeded.text()).toBe(200);

    await page.goto('/login');
    await page.getByLabel('Benutzername').fill('admin');
    await page.getByLabel('Passwort').fill('Pomobo-Demo-Admin-2026');
    await page.getByRole('button', { name: 'Anmelden' }).click();
    await page.goto('/profil');
    await page.getByLabel('Sprache').selectOption('en');
    await page.getByRole('button', { name: 'Sprache speichern' }).click();

    await expect(page.getByRole('heading', { name: 'Profile and design' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save language' })).toBeVisible();
    await expect(page.getByText('Kontoreihenfolge')).toHaveCount(0);
    await page.goto('/dashboard');
    await expect(page.getByText(/Hello Administrator/)).toBeVisible();

    await page.goto('/ueber-pomobo');
    await expect(page.getByTestId('pomobo-version')).toHaveText(/^dev-[0-9a-f]+$/);
    await expect(page.getByRole('heading', { name: 'About Pomobo' })).toBeVisible();

    await page.goto('/admin/update');
    await expect(page.getByRole('heading', { name: 'Update' })).toBeVisible();
    await expect(page.getByText(/PHP upload limit/)).toBeVisible();
    await expect(page.getByText(/only for browser-managed shared-root/)).toBeVisible();

    const missing = await page.goto('/does-not-exist');
    expect(missing?.status()).toBe(404);
    await expect(page.getByRole('heading', { name: 'Page not found' })).toBeVisible();

    await page.goto('/profil');
    await page.getByLabel('Language').selectOption('de');
    await page.getByRole('button', { name: 'Save language' }).click();
    await expect(page.getByRole('heading', { name: 'Profil und Design' })).toBeVisible();
});
