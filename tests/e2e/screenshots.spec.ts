import { expect, test } from '@playwright/test';
import { mkdir } from 'node:fs/promises';

const screenshots = 'docs/screenshots';

test('captures real Pomobo demo screenshots', async ({ page, request }, testInfo) => {
    test.setTimeout(90_000);
    const seeded = await request.post('/api/_e2e/demo');
    expect(seeded.ok(), await seeded.text()).toBeTruthy();
    await mkdir(screenshots, { recursive: true });

    await page.goto('/login');
    await page.getByLabel('Benutzername').fill('admin');
    await page.getByLabel('Passwort').fill('Pomobo-Demo-Admin-2026');
    await page.getByRole('button', { name: 'Anmelden' }).click();

    if (testInfo.project.name === 'mobile-chromium') {
        await page.screenshot({ path: screenshots + '/dashboard-mobile.png', fullPage: true });
        await page.getByTestId('account-card').filter({ hasText: 'John' }).getByRole('link', { name: 'John öffnen' }).click();
        await page.screenshot({ path: screenshots + '/account-mobile.png', fullPage: true });
        await page.getByTestId('account-bottom-action').getByRole('link', { name: 'Neue Buchung' }).click();
        await page.screenshot({ path: screenshots + '/new-booking-mobile.png', fullPage: true });
        return;
    }

    await page.screenshot({ path: screenshots + '/dashboard-desktop.png', fullPage: true });

    await page.getByTestId('account-card').filter({ hasText: 'John' }).getByRole('link', { name: 'John öffnen' }).click();
    await page.screenshot({ path: screenshots + '/account-journal.png', fullPage: true });
    await page.getByTestId('account-bottom-action').getByRole('link', { name: 'Neue Buchung' }).click();
    await page.getByTestId('transaction-form').screenshot({ path: screenshots + '/new-booking.png' });

    await page.goto('/admin/recurring');
    await page.screenshot({ path: screenshots + '/automatic-bookings.png', fullPage: true });

    await page.goto('/profil');
    await page.screenshot({ path: screenshots + '/theme-selection.png', fullPage: true });

    await page.goto('/admin/settings');
    await page.screenshot({ path: screenshots + '/admin-settings.png', fullPage: true });
    await page.getByRole('link', { name: 'Neues Farbprofil' }).click();
    await page.screenshot({ path: screenshots + '/color-profile-management.png', fullPage: true });
});
