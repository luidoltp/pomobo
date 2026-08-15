import { expect, test } from '@playwright/test';

test('Chromium recognizes the installable Pomobo manifest without icon errors', async ({ context, page }) => {
    await page.goto('/login', { waitUntil: 'networkidle' });
    const session = await context.newCDPSession(page);
    await session.send('Page.enable');

    const manifest = await session.send('Page.getAppManifest');
    const installability = await session.send('Page.getInstallabilityErrors');
    const parsed = JSON.parse(manifest.data ?? '{}');

    expect(manifest.url).toMatch(/manifest\.webmanifest\?v=/);
    expect(manifest.errors).toEqual([]);
    expect(manifest.manifest?.name).toBe(parsed.name);
    expect(manifest.manifest?.id).toBe(new URL('/', page.url()).toString());
    expect(manifest.manifest?.startUrl).toBe(new URL('/', page.url()).toString());
    expect(manifest.manifest?.scope).toBe(new URL('/', page.url()).toString());
    expect(manifest.manifest?.icons).toEqual(expect.arrayContaining([
        expect.objectContaining({ sizes: '192x192', type: 'image/png' }),
        expect.objectContaining({ sizes: '512x512', type: 'image/png' }),
    ]));
    expect(parsed.icons).toEqual(expect.arrayContaining([
        expect.objectContaining({ sizes: '192x192', purpose: 'any' }),
        expect.objectContaining({ sizes: '512x512', purpose: 'any' }),
        expect.objectContaining({ sizes: '192x192', purpose: 'maskable' }),
        expect.objectContaining({ sizes: '512x512', purpose: 'maskable' }),
    ]));
    for (const icon of parsed.icons as Array<{ src: string }>) {
        expect(new URL(icon.src, page.url()).pathname).toContain('/pomobo-assets/icons/');
    }
    for (const icon of manifest.manifest?.icons ?? []) {
        expect(new URL(icon.url).pathname).toContain('/pomobo-assets/icons/');
    }
    expect(installability.installabilityErrors).toEqual([]);
});
