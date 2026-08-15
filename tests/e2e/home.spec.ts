import { expect, test, type APIRequestContext, type APIResponse } from '@playwright/test';
import { expectInstallablePwa } from './support/pwa';

function pngDimensions(bytes: Buffer): { width: number; height: number } {
    expect(bytes.subarray(0, 8).toString('hex')).toBe('89504e470d0a1a0a');

    return { width: bytes.readUInt32BE(16), height: bytes.readUInt32BE(20) };
}

async function expectPng(response: APIResponse, width: number, height: number): Promise<void> {
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('image/png');
    expect(pngDimensions(await response.body())).toEqual({ width, height });
}

async function expectIco(response: APIResponse): Promise<void> {
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toMatch(/image\/(?:vnd\.microsoft\.icon|x-icon)/);
    const bytes = await response.body();
    expect(bytes.subarray(0, 4).toString('hex')).toBe('00000100');
    expect(bytes.length).toBeGreaterThan(22);
    expect(bytes[6] || 256).toBe(48);
    expect(bytes[7] || 256).toBe(48);
}

async function getReferenced(request: APIRequestContext, currentUrl: string, reference: string): Promise<APIResponse> {
    const url = new URL(reference, currentUrl);

    return request.get(url.pathname + url.search);
}

test('shows browser-visible favicon and manifest links to guests', async ({ page, request }) => {
    await page.goto('/');
    await expect(page).toHaveTitle(/Pomobo/);
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Anmelden' })).toBeVisible();
    await expect(page.getByLabel('Benutzername')).toBeVisible();

    const manifest = page.locator('link[rel="manifest"]');
    const ico = page.locator('link[rel="icon"][type="image/x-icon"]');
    const shortcut = page.locator('link[rel="shortcut icon"]');
    const png = page.locator('link[rel="icon"][type="image/png"]');
    const apple = page.locator('link[rel="apple-touch-icon"]');
    await expect(manifest).toHaveAttribute('href', /manifest\.webmanifest\?v=/);
    await expect(ico).toHaveAttribute('href', /favicon\.ico\?v=/);
    await expect(shortcut).toHaveAttribute('href', /favicon\.ico\?v=/);
    await expect(png).toHaveAttribute('sizes', '48x48');
    await expect(apple).toHaveAttribute('sizes', '180x180');
    await expect(page.locator('.brand img')).toHaveAttribute('src', /images\/pomobo-logo\.png$/);

    await expectIco(await getReferenced(request, page.url(), (await ico.getAttribute('href'))!));
    await expectPng(await getReferenced(request, page.url(), (await png.getAttribute('href'))!), 48, 48);
    await expectPng(await getReferenced(request, page.url(), (await apple.getAttribute('href'))!), 180, 180);
});

test('exposes the application health endpoint', async ({ request }) => {
    const response = await request.get('/up');
    expect(response.ok()).toBeTruthy();
});

test('serves complete installable PWA metadata and real icon dimensions', async ({ page, request }) => {
    await page.goto('/login');
    await expectInstallablePwa(page, request);
    const manifest = await request.get('/manifest.webmanifest');
    const worker = await request.get('/service-worker.js');
    const offline = await request.get('/offline');
    const body = await manifest.json();

    expect(manifest.ok()).toBeTruthy();
    expect(manifest.headers()['cache-control']).toContain('no-store');
    expect(manifest.headers()['content-type']).toContain('application/manifest+json');
    expect(body).toMatchObject({
        id: expect.any(String),
        name: expect.any(String),
        short_name: expect.any(String),
        start_url: expect.any(String),
        scope: expect.any(String),
        display: 'standalone',
        theme_color: expect.stringMatching(/^#[0-9A-F]{6}$/i),
        background_color: expect.stringMatching(/^#[0-9A-F]{6}$/i),
    });
    expect(worker.ok()).toBeTruthy();
    expect(await worker.text()).toContain('pomobo-shell-v9');
    expect(await (await request.get('/service-worker.js')).text()).toContain('self.skipWaiting()');
    expect(offline.ok()).toBeTruthy();

    await expectIco(await request.get('/favicon.ico'));
    await expectPng(await request.get('/pomobo-assets/icons/favicon-48.png'), 48, 48);
    await expectPng(await request.get('/apple-touch-icon.png'), 180, 180);
    await expectPng(await request.get('/pomobo-assets/icons/icon-192.png'), 192, 192);
    await expectPng(await request.get('/pomobo-assets/icons/icon-512.png'), 512, 512);
    await expectPng(await request.get('/pomobo-assets/icons/maskable-192.png'), 192, 192);
    await expectPng(await request.get('/pomobo-assets/icons/maskable-512.png'), 512, 512);

    expect(body.icons).toEqual(expect.arrayContaining([
        expect.objectContaining({ sizes: '192x192', type: 'image/png', purpose: 'any' }),
        expect.objectContaining({ sizes: '512x512', type: 'image/png', purpose: 'any' }),
        expect.objectContaining({ sizes: '192x192', type: 'image/png', purpose: 'maskable' }),
        expect.objectContaining({ sizes: '512x512', type: 'image/png', purpose: 'maskable' }),
    ]));
    for (const icon of body.icons as Array<{ src: string; sizes: string }>) {
        const [width, height] = icon.sizes.split('x').map(Number);
        await expectPng(await request.get(icon.src), width, height);
    }
});
