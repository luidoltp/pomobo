import { expect, test, type APIRequestContext, type APIResponse, type Page } from '@playwright/test';
import { createServer, request as httpRequest, type Server } from 'node:http';
import { expectInstallablePwa } from './support/pwa';

const username = 'release_admin';
const password = 'Release-Passwort-123';
const phase = process.env.POMOBO_RELEASE_PHASE ?? 'install';
const expectedVersion = process.env.POMOBO_EXPECTED_VERSION;
const updateFromVersion = process.env.POMOBO_UPDATE_FROM_VERSION ?? '1.0.0-test.1';
const updateToVersion = process.env.POMOBO_UPDATE_TO_VERSION ?? '1.0.0-test.2';
test.skip(!process.env.POMOBO_RELEASE_PHASE, 'release-only installer scenario');

let loopbackProxy: Server | null = null;
let legacyIconBridgeEnabled = false;

test.afterEach(async () => {
    if (!loopbackProxy) return;
    await new Promise<void>((resolve, reject) => loopbackProxy?.close(error => (error ? reject(error) : resolve())));
    loopbackProxy = null;
    legacyIconBridgeEnabled = false;
});

async function startLoopbackProxy(targetValue: string): Promise<string> {
    const target = new URL(targetValue);
    if (target.protocol !== 'http:') throw new Error('The release test proxy requires an HTTP target.');
    const server = createServer((incoming, outgoing) => {
        const incomingUrl = new URL(incoming.url ?? '/', 'http://localhost');
        const upstreamPath = legacyIconBridgeEnabled && incomingUrl.pathname.startsWith('/icons/')
            ? '/__pomobo-legacy-icons/' + incomingUrl.pathname.slice('/icons/'.length) + incomingUrl.search
            : incoming.url ?? '/';
        const upstream = new URL(upstreamPath, target);
        const proxyRequest = httpRequest(upstream, {
            method: incoming.method,
            headers: incoming.headers,
        }, response => {
            outgoing.writeHead(response.statusCode ?? 502, response.headers);
            response.pipe(outgoing);
        });
        proxyRequest.on('error', error => {
            outgoing.writeHead(502, { 'content-type': 'text/plain; charset=utf-8' });
            outgoing.end(`Proxy request failed: ${error.message}`);
        });
        incoming.pipe(proxyRequest);
    });
    await new Promise<void>((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', resolve);
    });
    const address = server.address();
    if (!address || typeof address === 'string') throw new Error('The release test proxy did not expose a TCP port.');
    loopbackProxy = server;

    return `http://localhost:${address.port}/`;
}

async function expectReleaseVersion(page: Page): Promise<void> {
    if (!expectedVersion) {
        return;
    }

    await page.goto('/ueber-pomobo');
    await expect(page.getByTestId('pomobo-version')).toHaveText(expectedVersion);
    await page.goto('/dashboard');
}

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
    expect(bytes[6] || 256).toBe(48);
    expect(bytes[7] || 256).toBe(48);
}

async function expectInstallableAssets(
    page: Page,
    request: APIRequestContext,
    namespace: 'legacy' | 'pomobo-assets' = 'pomobo-assets',
): Promise<void> {
    await expectInstallablePwa(page, request, { namespace });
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
    await expectIco(await fetchReference((await icoLink.getAttribute('href'))!));
    await expectPng(await fetchReference((await pngLink.getAttribute('href'))!), 48, 48);
    await expectPng(await fetchReference((await appleLink.getAttribute('href'))!), 180, 180);

    const manifestResponse = await fetchReference((await manifestLink.getAttribute('href'))!);
    expect(manifestResponse.status()).toBe(200);
    expect(manifestResponse.headers()['content-type']).toContain('application/manifest+json');
    const manifest = await manifestResponse.json();
    expect(manifest).toMatchObject({
        name: expect.any(String),
        short_name: expect.any(String),
        start_url: expect.any(String),
        scope: expect.any(String),
        display: 'standalone',
        theme_color: expect.any(String),
        background_color: expect.any(String),
    });
    for (const icon of manifest.icons as Array<{ src: string; sizes: string; type: string; purpose: string }>) {
        expect(icon.type).toBe('image/png');
        expect(['any', 'maskable']).toContain(icon.purpose);
        const [width, height] = icon.sizes.split('x').map(Number);
        await expectPng(await fetchReference(icon.src), width, height);
    }
}

async function expectReservedIconAlias(request: APIRequestContext): Promise<void> {
    const provider = await request.get('/icons/provider-owned.txt', { maxRedirects: 0 });
    expect(provider.status()).toBe(200);
    expect(await provider.text()).toContain('provider-owned icon namespace');
    expect((await request.get('/icons/icon-192.png', { maxRedirects: 0 })).status()).toBe(404);
}

async function expectChromiumManifest(
    page: Page,
    namespace: 'legacy' | 'pomobo-assets',
): Promise<void> {
    const session = await page.context().newCDPSession(page);
    await session.send('Page.enable');
    const manifest = await session.send('Page.getAppManifest');
    const installability = await session.send('Page.getInstallabilityErrors');
    const parsed = JSON.parse(manifest.data ?? '{}') as {
        icons?: Array<{ src: string; sizes: string; purpose: string }>;
    };

    expect(manifest.errors).toEqual([]);
    expect(installability.installabilityErrors).toEqual([]);
    expect(parsed.icons).toHaveLength(4);
    for (const icon of parsed.icons ?? []) {
        const pathname = new URL(icon.src, page.url()).pathname;
        if (namespace === 'pomobo-assets') {
            expect(pathname).toContain('/pomobo-assets/icons/');
        } else {
            expect(pathname).toMatch(/\/icons\//);
            expect(pathname).not.toContain('/pomobo-assets/icons/');
        }
    }
}

test('installs and persists a clean shared-hosting release', async ({ page, request }) => {
    test.setTimeout(120_000);
    const configuredBase = process.env.PLAYWRIGHT_BASE_URL;
    legacyIconBridgeEnabled = updateFromVersion === '1.0.0-rc5.3';
    const sourceIconNamespace = legacyIconBridgeEnabled ? 'legacy' : 'pomobo-assets';
    const loopbackBase = (phase === 'update' || legacyIconBridgeEnabled) && configuredBase
        ? await startLoopbackProxy(configuredBase)
        : null;
    const navigate = (path: string): string => loopbackBase ? new URL(path, loopbackBase).href : path;
    const browserRequests: string[] = [];
    page.on('request', browserRequest => browserRequests.push(browserRequest.url()));

    await page.goto(navigate('/'));
    await expectInstallableAssets(
        page,
        loopbackBase ? page.request : request,
        sourceIconNamespace,
    );
    await expectReservedIconAlias(request);
    await expectChromiumManifest(page, sourceIconNamespace);
    if (sourceIconNamespace === 'pomobo-assets') {
        expect(browserRequests.filter(url => new URL(url).pathname.startsWith('/icons/'))).toEqual([]);
    }

    const protectedResponse = await request.get('/_pomobo/composer.json');
    expect(protectedResponse.status()).toBe(403);
    if (phase === 'update') {
        const archive = process.env.POMOBO_UPDATE_ARCHIVE;
        expect(archive).toBeTruthy();
        const beforeManifestHref = await page.locator('link[rel="manifest"]').getAttribute('href');
        expect(beforeManifestHref).toContain(`v=${updateFromVersion}`);
        await page.evaluate(async () => {
            const workerUrl = document.documentElement.dataset.serviceWorkerUrl;
            if (!workerUrl) throw new Error('Service worker URL is missing.');
            await navigator.serviceWorker.register(workerUrl);
            await navigator.serviceWorker.ready;
        });
        const beforeCaches = await page.evaluate(async () => globalThis.caches.keys());
        const beforeCache = updateFromVersion === '1.0.0-rc5.3' ? 'pomobo-shell-v8' : 'pomobo-shell-v9';
        expect(await (await request.get('/service-worker.js')).text()).toContain(beforeCache);
        expect(beforeCaches).toContain(beforeCache);
        legacyIconBridgeEnabled = false;
        await page.goto(navigate('/login'));
        await page.getByLabel('Benutzername').fill(username);
        await page.getByLabel('Passwort').fill(password);
        await page.getByRole('button', { name: 'Anmelden' }).click();
        await page.goto(navigate('/admin/update'));
        await expect(page.getByTestId('installed-version')).toHaveText(updateFromVersion);
        await page.locator('#package').setInputFiles(archive!);
        await page.getByRole('button', { name: 'Paket prüfen und Update vorbereiten' }).click();
        await expect(page.getByTestId('package-version')).toHaveText(updateToVersion);
        const backup = await page.request.get(navigate(`/admin/update/backup`));
        expect(backup.ok()).toBeTruthy();
        expect(backup.headers()['content-type']).toContain('application/zip');
        await page.getByRole('button', { name: 'Anwendungsdateien bereitstellen' }).click();
        await expect(page.getByRole('button', { name: 'Migrationen ausführen und Update abschließen' })).toBeVisible();
        await page.getByRole('button', { name: 'Migrationen ausführen und Update abschließen' }).click();
        await expect(page.getByTestId('installed-version')).toHaveText(updateToVersion);
        await expect(page.getByText(`Pomobo wurde erfolgreich auf Version ${updateToVersion} aktualisiert.`)).toBeVisible();
        await page.goto(navigate('/dashboard'));
        await page.getByRole('link', { name: 'Release-Konto öffnen', exact: true }).click();
        await expect(page.getByTestId('account-balance')).toHaveText('€ 12,34');
        await expect(page.getByText('Release-Testbuchung', { exact: true })).toBeVisible();
        expect((await request.get('/up')).ok()).toBeTruthy();
        browserRequests.length = 0;
        await expect.poll(async () => (await request.get('/login')).text(), { timeout: 15_000 })
            .toContain('pomobo-assets/icons/favicon-48.png');
        await page.goto(navigate('/login'), { waitUntil: 'networkidle' });
        const afterManifestHref = await page.locator('link[rel="manifest"]').getAttribute('href');
        expect(afterManifestHref).toContain(`v=${updateToVersion}`);
        expect(afterManifestHref).not.toBe(beforeManifestHref);
        await expectInstallableAssets(page, page.request);
        await expectChromiumManifest(page, 'pomobo-assets');
        expect(await (await request.get('/service-worker.js')).text()).toContain('pomobo-shell-v9');
        await page.evaluate(async () => {
            const registration = await navigator.serviceWorker.getRegistration();
            if (!registration) throw new Error('Service worker registration is missing after the update.');
            await registration.update();
        });
        await expect.poll(async () => page.evaluate(async () => globalThis.caches.keys()))
            .toContain('pomobo-shell-v9');
        if (beforeCache !== 'pomobo-shell-v9') {
            await expect.poll(async () => page.evaluate(async () => globalThis.caches.keys()))
                .not.toContain(beforeCache);
        }
        expect(browserRequests.filter(url => new URL(url).pathname.startsWith('/icons/'))).toEqual([]);
        return;
    }

    if (phase === 'install-en') {
        await page.goto(navigate('/'));
        await page.locator('#locale').selectOption('en');
        await page.locator('button[type="submit"]').click();
        await expect(page.getByRole('heading', { name: 'System checks' })).toBeVisible();
        await page.getByRole('button', { name: 'Continue to basic configuration' }).click();
        await page.getByLabel('Installation name').fill('Pomobo English Release Test');
        await page.getByRole('button', { name: 'Continue to database' }).click();
        await expect(page.getByLabel('SQLite (recommended)')).toBeChecked();
        await page.getByRole('button', { name: 'Test connection and continue' }).click();
        await page.getByLabel('Username').fill(username);
        await page.getByLabel('Display name').fill('Release Administrator');
        await page.getByLabel('Email address').fill('release@example.test');
        await page.getByLabel('Password', { exact: true }).fill(password);
        await page.getByLabel('Confirm password').fill(password);
        await page.getByRole('button', { name: 'Install Pomobo securely' }).click();
        await expect(page.getByRole('heading', { name: 'Pomobo is installed' })).toBeVisible();
        await expect(page.getByText('Configure the cron job once')).toBeVisible();
        await page.getByRole('link', { name: 'Use Pomobo now' }).click();
        await expect(page).toHaveURL(/\/dashboard$/);
        await expectReleaseVersion(page);
        await expectInstallableAssets(page, loopbackBase ? page.request : request, sourceIconNamespace);
        await page.getByRole('button', { name: 'Open navigation' }).click();
        await page.getByRole('button', { name: 'Sign out' }).click();
        await page.getByLabel('Username').fill(username);
        await page.getByLabel('Password').fill(password);
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/dashboard$/);
        return;
    }


    if (phase === 'install') {
        await page.goto(navigate('/'));
        await page.locator('#locale').selectOption('de');
        await page.locator('button[type=submit]').click();
        await expect(page).toHaveURL(/\/install\/system$/);
        await expect(page.getByRole('heading', { name: 'Systemprüfung' })).toBeVisible();

        await page.getByRole('button', { name: 'Weiter zur Grundkonfiguration' }).click();
        await page.getByLabel('Name der Installation').fill('Pomobo Release-Test');
        await page.getByRole('button', { name: 'Weiter zur Datenbank' }).click();

        await expect(page.getByLabel('SQLite (empfohlen)')).toBeChecked();
        await page.getByRole('button', { name: 'Verbindung prüfen und fortfahren' }).click();

        await page.getByLabel('Benutzername').fill(username);
        await page.getByLabel('Anzeigename').fill('Release Administrator');
        await page.getByLabel('E-Mail').fill('release@example.test');
        await page.getByLabel('Passwort', { exact: true }).fill(password);
        await page.getByLabel('Passwort bestätigen').fill(password);
        await page.getByRole('button', { name: 'Pomobo sicher installieren' }).click();

        await expect(page.getByRole('heading', { name: 'Pomobo ist installiert' })).toBeVisible();
        await expect(page.getByText('artisan schedule:run')).toBeVisible();
        await page.getByRole('link', { name: 'Pomobo jetzt verwenden' }).click();
        await expect(page).toHaveURL(/\/dashboard$/);
        await expectReleaseVersion(page);
        await expectInstallableAssets(page, loopbackBase ? page.request : request, sourceIconNamespace);

        await page.getByRole('button', { name: 'Navigation öffnen' }).click();
        await page.getByRole('button', { name: 'Abmelden' }).click();
        await page.getByLabel('Benutzername').fill(username);
        await page.getByLabel('Passwort').fill(password);
        await page.getByRole('button', { name: 'Anmelden' }).click();
        await expect(page).toHaveURL(/\/dashboard$/);

        await page.goto(navigate('/admin/accounts/create'));
        await page.getByLabel('Name').fill('Release-Konto');
        await page.getByLabel(/Beschreibung/).fill('Persistenzprüfung aus dem FTP-Artefakt');
        await page.getByRole('button', { name: 'Konto anlegen' }).click();
        const accountId = new URL(page.url()).pathname.match(/accounts\/(\d+)\/edit/)?.[1];
        expect(accountId).toBeTruthy();

        await page.goto(navigate('/accounts/' + accountId));
        const form = page.getByTestId('transaction-form');
        await page.getByTestId('account-bottom-action').getByRole('link', { name: 'Neue Buchung' }).click();
        await form.getByLabel('Einzahlung').check();
        await form.getByLabel('Betrag in EUR').fill('12,34');
        await form.getByLabel(/Notiz/).fill('Release-Testbuchung');
        await form.getByRole('button', { name: 'Buchen' }).click();
        await expect(page.getByTestId('account-balance')).toHaveText('€ 12,34');

        await page.getByRole('button', { name: 'Navigation öffnen' }).click();
        await page.getByRole('link', { name: 'Einstellungen' }).click();
        const cronUrl = await page.locator('#web-cron-url').inputValue();
        expect((await request.get('/cron.php')).status()).toBe(404);
        const cronResponse = await request.get(cronUrl);
        expect(cronResponse.status(), await cronResponse.text()).toBe(200);
        expect(await cronResponse.json()).toMatchObject({ status: 'ok', processed: 0 });
        await page.getByRole('button', { name: 'Navigation öffnen' }).click();
        await page.getByRole('button', { name: 'Abmelden' }).click();
        await expect(page).toHaveURL(/\/login$/);
        return;
    }

    expect((await page.goto('/install'))?.status()).toBe(404);

    await page.goto('/login');
    await page.getByLabel('Benutzername').fill(username);
    await page.getByLabel('Passwort').fill(password);
    await page.getByRole('button', { name: 'Anmelden' }).click();
    await expectReleaseVersion(page);

    await page.getByRole('link', { name: 'Release-Konto öffnen', exact: true }).click();
    await expect(page.getByTestId('account-balance')).toHaveText('€ 12,34');
    await expect(page.getByText('Release-Testbuchung', { exact: true })).toBeVisible();
});
