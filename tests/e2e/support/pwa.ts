import { expect, type APIRequestContext, type APIResponse, type Page } from '@playwright/test';

type ManifestIcon = {
    src: string;
    sizes: string;
    type: string;
    purpose: 'any' | 'maskable';
};

type PixelStats = {
    opaque: number;
    visible: number;
    content: number;
    total: number;
    bounds: [number, number, number, number];
    outsideSafeZone: number;
};

function pngDimensions(bytes: Buffer): { width: number; height: number } {
    expect(bytes.subarray(0, 8).toString('hex')).toBe('89504e470d0a1a0a');

    return { width: bytes.readUInt32BE(16), height: bytes.readUInt32BE(20) };
}

async function expectPng(response: APIResponse, width: number, height: number): Promise<Buffer> {
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('image/png');
    const bytes = await response.body();
    expect(pngDimensions(bytes)).toEqual({ width, height });

    return bytes;
}

async function pixelStats(page: Page, bytes: Buffer): Promise<PixelStats> {
    return page.evaluate(async source => {
        const image = new Image();
        image.src = source;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;
        const context = canvas.getContext('2d', { willReadFrequently: true });
        if (!context) throw new Error('Canvas 2D context is unavailable.');
        context.drawImage(image, 0, 0);
        const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
        const corner = [pixels[0], pixels[1], pixels[2], pixels[3]];
        const centerX = (canvas.width - 1) / 2;
        const centerY = (canvas.height - 1) / 2;
        const safeRadius = canvas.width * 0.4;
        let opaque = 0;
        let visible = 0;
        let content = 0;
        let outsideSafeZone = 0;
        let left = canvas.width;
        let top = canvas.height;
        let right = -1;
        let bottom = -1;

        for (let y = 0; y < canvas.height; y++) {
            for (let x = 0; x < canvas.width; x++) {
                const offset = (y * canvas.width + x) * 4;
                const alpha = pixels[offset + 3];
                if (alpha > 0) visible++;
                if (alpha === 255) opaque++;
                const difference = Math.abs(pixels[offset] - corner[0])
                    + Math.abs(pixels[offset + 1] - corner[1])
                    + Math.abs(pixels[offset + 2] - corner[2])
                    + Math.abs(alpha - corner[3]);
                if (difference <= 24) continue;
                content++;
                left = Math.min(left, x);
                top = Math.min(top, y);
                right = Math.max(right, x);
                bottom = Math.max(bottom, y);
                if (Math.hypot(x - centerX, y - centerY) > safeRadius) outsideSafeZone++;
            }
        }

        return {
            opaque,
            visible,
            content,
            total: canvas.width * canvas.height,
            bounds: [left, top, right, bottom],
            outsideSafeZone,
        };
    }, `data:image/png;base64,${bytes.toString('base64')}`);
}

async function expectVisiblePng(
    page: Page,
    response: APIResponse,
    width: number,
    height: number,
    options: { opaque?: boolean; maskable?: boolean } = {},
): Promise<void> {
    const stats = await pixelStats(page, await expectPng(response, width, height));
    expect(stats.visible / stats.total).toBeGreaterThan(0.2);
    expect(stats.content / stats.total).toBeGreaterThan(0.1);
    expect(stats.bounds[2] - stats.bounds[0] + 1).toBeGreaterThan(width * 0.5);
    expect(stats.bounds[3] - stats.bounds[1] + 1).toBeGreaterThan(height * 0.5);
    if (options.opaque) expect(stats.opaque).toBe(stats.total);
    if (options.maskable) expect(stats.outsideSafeZone).toBe(0);
}

async function expectIco(response: APIResponse): Promise<void> {
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toMatch(/image\/(?:vnd\.microsoft\.icon|x-icon)/);
    const bytes = await response.body();
    expect(bytes.subarray(0, 4).toString('hex')).toBe('00000100');
    expect(bytes[6] || 256).toBe(48);
    expect(bytes[7] || 256).toBe(48);
}

export async function expectInstallablePwa(
    page: Page,
    request: APIRequestContext,
    options: { namespace?: 'legacy' | 'pomobo-assets' } = {},
): Promise<void> {
    const manifestLink = page.locator('link[rel="manifest"]');
    const icoLink = page.locator('link[rel="icon"][type="image/x-icon"]');
    const shortcutLink = page.locator('link[rel="shortcut icon"]');
    const pngLink = page.locator('link[rel="icon"][type="image/png"]');
    const appleLink = page.locator('link[rel="apple-touch-icon"]');

    await expect(manifestLink).toHaveCount(1);
    await expect(icoLink).toHaveAttribute('sizes', '48x48');
    await expect(shortcutLink).toHaveCount(1);
    await expect(pngLink).toHaveAttribute('sizes', '48x48');
    await expect(appleLink).toHaveAttribute('sizes', '180x180');

    const fetchReference = async (reference: string): Promise<APIResponse> => {
        const url = new URL(reference, page.url());

        return request.get(url.toString(), { maxRedirects: 0 });
    };

    const pngHref = (await pngLink.getAttribute('href'))!;
    if (options.namespace !== 'legacy') {
        expect(new URL(pngHref, page.url()).pathname).toContain('/pomobo-assets/icons/favicon-48.png');
    }
    await expectIco(await fetchReference((await icoLink.getAttribute('href'))!));
    await expectVisiblePng(page, await fetchReference(pngHref), 48, 48);
    await expectVisiblePng(page, await fetchReference((await appleLink.getAttribute('href'))!), 180, 180, { opaque: true });

    const manifestResponse = await fetchReference((await manifestLink.getAttribute('href'))!);
    expect(manifestResponse.status()).toBe(200);
    expect(manifestResponse.headers()['content-type']).toContain('application/manifest+json');
    expect(manifestResponse.headers()['cache-control']).toContain('no-store');
    const manifest = await manifestResponse.json();
    expect(manifest).toMatchObject({
        name: expect.any(String),
        short_name: expect.any(String),
        id: expect.any(String),
        start_url: expect.any(String),
        scope: expect.any(String),
        display: 'standalone',
        theme_color: expect.stringMatching(/^#[0-9A-F]{6}$/i),
        background_color: expect.stringMatching(/^#[0-9A-F]{6}$/i),
    });

    const pageUrl = new URL(page.url());
    const id = new URL(manifest.id, pageUrl);
    const startUrl = new URL(manifest.start_url, pageUrl);
    const scope = new URL(manifest.scope, pageUrl);
    expect(id.origin).toBe(pageUrl.origin);
    expect(startUrl.origin).toBe(pageUrl.origin);
    expect(scope.origin).toBe(pageUrl.origin);
    expect(startUrl.pathname.startsWith(scope.pathname)).toBeTruthy();

    const required = [
        { sizes: '192x192', purpose: 'any' },
        { sizes: '512x512', purpose: 'any' },
        { sizes: '192x192', purpose: 'maskable' },
        { sizes: '512x512', purpose: 'maskable' },
    ];
    expect(manifest.icons).toEqual(expect.arrayContaining(required.map(icon => expect.objectContaining({
        ...icon,
        type: 'image/png',
    }))));

    for (const icon of manifest.icons as ManifestIcon[]) {
        expect(['any', 'maskable']).toContain(icon.purpose);
        const iconUrl = new URL(icon.src, pageUrl);
        expect(iconUrl.search).toBe('');
        if (options.namespace === 'legacy') {
            expect(iconUrl.pathname).toContain('/icons/');
            expect(iconUrl.pathname).not.toContain('/pomobo-assets/icons/');
        } else {
            expect(iconUrl.pathname).toContain('/pomobo-assets/icons/');
        }
        const [width, height] = icon.sizes.split('x').map(Number);
        await expectVisiblePng(page, await fetchReference(icon.src), width, height, {
            opaque: true,
            maskable: icon.purpose === 'maskable',
        });
    }
}
