import { chromium } from '@playwright/test';
import { createHash } from 'node:crypto';

const rawTarget = process.argv[2];
if (!rawTarget) {
    console.error('Usage: node scripts/diagnose-pwa.mjs URL');
    process.exit(2);
}

let target;
try {
    target = new URL(rawTarget);
} catch {
    console.error('The PWA URL is invalid.');
    process.exit(2);
}
if (!['http:', 'https:'].includes(target.protocol)) {
    console.error('The PWA URL must use HTTP or HTTPS.');
    process.exit(2);
}

const browser = await chromium.launch({ headless: true });
try {
    const context = await browser.newContext({ serviceWorkers: 'allow' });
    const page = await context.newPage();
    const cdp = await context.newCDPSession(page);
    const network = [];
    const consoleMessages = [];
    const pageErrors = [];

    page.on('console', message => consoleMessages.push({
        type: message.type(),
        text: message.text(),
    }));
    page.on('pageerror', error => pageErrors.push(error.message));

    await cdp.send('Network.enable');
    await cdp.send('Page.enable');

    const isPwaResource = value => {
        try {
            const url = new URL(value);

            return url.origin === target.origin
                && /(?:manifest\.webmanifest|service-worker\.js|favicon\.ico|apple-touch-icon\.png|\/pomobo-assets\/icons\/|\/icons\/)/.test(url.pathname); // reserved-path-regression
        } catch {
            return false;
        }
    };
    const usesReservedIconNamespace = value => {
        const segments = new URL(value, target).pathname.split('/').filter(Boolean);

        return segments.some((segment, index) => segment === 'icons' && segments[index - 1] !== 'pomobo-assets');
    };
    const selectedHeaders = headers => {
        const normalized = Object.fromEntries(
            Object.entries(headers ?? {}).map(([name, value]) => [name.toLowerCase(), String(value)]),
        );

        return Object.fromEntries(
            ['content-type', 'cache-control', 'etag', 'last-modified', 'content-length', 'age']
                .filter(name => normalized[name] !== undefined)
                .map(name => [name, normalized[name]]),
        );
    };

    cdp.on('Network.requestWillBeSent', event => {
        if (!event.redirectResponse || !isPwaResource(event.redirectResponse.url)) {
            return;
        }
        network.push({
            phase: 'redirect',
            url: event.redirectResponse.url,
            status: event.redirectResponse.status,
            mimeType: event.redirectResponse.mimeType,
            fromDiskCache: event.redirectResponse.fromDiskCache ?? false,
            fromServiceWorker: event.redirectResponse.fromServiceWorker ?? false,
            headers: selectedHeaders(event.redirectResponse.headers),
        });
    });
    cdp.on('Network.responseReceived', event => {
        if (!isPwaResource(event.response.url)) {
            return;
        }
        network.push({
            phase: 'response',
            resourceType: event.type,
            url: event.response.url,
            status: event.response.status,
            mimeType: event.response.mimeType,
            fromDiskCache: event.response.fromDiskCache ?? false,
            fromServiceWorker: event.response.fromServiceWorker ?? false,
            headers: selectedHeaders(event.response.headers),
        });
    });

    const initialCookieCount = (await context.cookies()).length;
    const navigation = await page.goto(target.href, { waitUntil: 'networkidle' });
    await page.waitForTimeout(1500);

    const links = await page.locator('link[rel~="manifest"], link[rel~="icon"], link[rel="apple-touch-icon"]').evaluateAll(elements => (
        elements.map(element => ({
            rel: element.rel,
            href: element.href,
            type: element.type,
            sizes: element.sizes?.value ?? '',
        }))
    ));
    const manifest = await cdp.send('Page.getAppManifest');
    const installabilityErrors = await cdp.send('Page.getInstallabilityErrors');
    const manifestData = manifest.data ? JSON.parse(manifest.data) : null;
    const resourceReferences = [];
    const addResource = (url, role, declaration = null) => {
        const absolute = new URL(url, manifest.url || page.url()).href;
        const existing = resourceReferences.find(resource => resource.url === absolute);
        if (existing) {
            existing.roles.push(role);
            if (declaration) existing.declarations.push(declaration);

            return;
        }
        resourceReferences.push({
            url: absolute,
            roles: [role],
            declarations: declaration ? [declaration] : [],
        });
    };

    addResource(manifest.url, 'manifest');
    for (const icon of manifestData?.icons ?? []) {
        addResource(icon.src, 'manifest-icon', {
            sizes: icon.sizes ?? '',
            type: icon.type ?? '',
            purpose: icon.purpose ?? 'any',
        });
    }
    for (const link of links.filter(link => !link.rel.split(/\s+/).includes('manifest'))) {
        addResource(link.href, `html-${link.rel}`, { sizes: link.sizes, type: link.type });
    }
    const serviceWorkerUrl = await page.locator('html').getAttribute('data-service-worker-url');
    if (serviceWorkerUrl) addResource(serviceWorkerUrl, 'service-worker');

    const serviceWorkerRegistration = serviceWorkerUrl ? await page.evaluate(async workerUrl => {
        if (!('serviceWorker' in navigator)) {
            return { supported: false, secureContext: globalThis.isSecureContext };
        }
        try {
            await navigator.serviceWorker.register(workerUrl);
            const registration = await Promise.race([
                navigator.serviceWorker.ready,
                new Promise((_, reject) => setTimeout(() => reject(new Error('Service worker activation timed out.')), 5000)),
            ]);

            return {
                supported: true,
                secureContext: globalThis.isSecureContext,
                active: registration.active?.scriptURL ?? null,
                activeState: registration.active?.state ?? null,
            };
        } catch (error) {
            return {
                supported: true,
                secureContext: globalThis.isSecureContext,
                error: String(error),
            };
        }
    }, serviceWorkerUrl) : { supported: false, error: 'Service worker URL is missing.' };

    await page.evaluate(async urls => {
        await Promise.all(urls.map(async url => {
            const response = await fetch(url, { cache: 'reload' });
            await response.arrayBuffer();
        }));
    }, resourceReferences.map(resource => resource.url));
    const resourceProbes = [];
    for (const resource of resourceReferences) {
        const response = await context.request.get(resource.url, { failOnStatusCode: false, maxRedirects: 10 });
        const headers = response.headers();
        const bytes = await response.body();
        let image = null;
        if (headers['content-type']?.includes('image/png')
            && bytes.subarray(0, 8).toString('hex') === '89504e470d0a1a0a') {
            image = await page.evaluate(async dataUrl => {
                const element = new Image();
                element.src = dataUrl;
                await element.decode();
                const canvas = document.createElement('canvas');
                canvas.width = element.naturalWidth;
                canvas.height = element.naturalHeight;
                const context = canvas.getContext('2d', { willReadFrequently: true });
                context.drawImage(element, 0, 0);
                const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
                let transparentPixels = 0;
                for (let index = 3; index < pixels.length; index += 4) {
                    if (pixels[index] < 255) transparentPixels++;
                }

                return {
                    width: canvas.width,
                    height: canvas.height,
                    transparentPixels,
                    opaque: transparentPixels === 0,
                };
            }, `data:image/png;base64,${bytes.toString('base64')}`);
        }
        const text = resource.roles.includes('service-worker') ? bytes.toString('utf8') : '';
        resourceProbes.push({
            ...resource,
            finalUrl: response.url(),
            status: response.status(),
            redirected: response.url() !== resource.url,
            contentType: headers['content-type'] ?? null,
            cacheControl: headers['cache-control'] ?? null,
            etag: headers.etag ?? null,
            lastModified: headers['last-modified'] ?? null,
            bytes: bytes.length,
            sha256: createHash('sha256').update(bytes).digest('hex'),
            signature: bytes.subarray(0, 16).toString('hex'),
            image,
            icoSize: bytes.subarray(0, 4).toString('hex') === '00000100'
                ? { width: bytes[6] || 256, height: bytes[7] || 256 }
                : null,
            serviceWorkerCache: text.match(/pomobo-shell-v\d+/)?.[0] ?? null,
        });
    }
    await page.waitForTimeout(1000);
    let appId = null;
    try {
        appId = await cdp.send('Page.getAppId');
    } catch {
        // Page.getAppId is not present in every supported Chromium revision.
    }
    const serviceWorkers = await page.evaluate(async () => {
        if (!('serviceWorker' in navigator)) {
            return [];
        }

        return (await navigator.serviceWorker.getRegistrations()).map(registration => ({
            scope: registration.scope,
            active: registration.active?.scriptURL ?? null,
            activeState: registration.active?.state ?? null,
            waiting: registration.waiting?.scriptURL ?? null,
            installing: registration.installing?.scriptURL ?? null,
        }));
    });
    const caches = await page.evaluate(async () => {
        if (!('caches' in globalThis)) {
            return [];
        }

        return Promise.all((await globalThis.caches.keys()).map(async name => {
            const cache = await globalThis.caches.open(name);

            return {
                name,
                urls: (await cache.keys()).map(request => request.url),
            };
        }));
    });

    const manifestProbe = resourceProbes.find(resource => resource.roles.includes('manifest'));
    const manifestIconProbes = resourceProbes.filter(resource => resource.roles.includes('manifest-icon'));
    const serviceWorkerProbe = resourceProbes.find(resource => resource.roles.includes('service-worker'));
    const checks = {
        navigation: navigation?.status() === 200,
        manifestHttp: manifestProbe?.status === 200
            && manifestProbe.contentType?.includes('application/manifest+json'),
        manifestParsing: (manifest.errors ?? []).length === 0
            && (installabilityErrors.installabilityErrors ?? []).length === 0,
        manifestIcons: manifestIconProbes.length > 0 && manifestIconProbes.every(resource => (
            resource.status === 200
            && resource.contentType?.includes('image/png')
            && resource.declarations.every(declaration => {
                const [width, height] = declaration.sizes.split('x').map(Number);

                return resource.image?.width === width && resource.image?.height === height;
            })
        )),
        pomoboAssetNamespace: manifestIconProbes.every(resource => (
            new URL(resource.url).pathname.includes('/pomobo-assets/icons/')
            && ! usesReservedIconNamespace(resource.url)
        )),
        noReservedIconReferences: resourceProbes.every(resource => ! usesReservedIconNamespace(resource.url)),
        serviceWorker: serviceWorkers.some(worker => worker.activeState === 'activated'),
        serviceWorkerCache: Boolean(serviceWorkerProbe?.serviceWorkerCache)
            && caches.some(cache => cache.name === serviceWorkerProbe.serviceWorkerCache && cache.urls.length > 0),
    };
    const ok = Object.values(checks).every(Boolean);

    console.log(JSON.stringify({
        ok,
        checks,
        browserVersion: await browser.version(),
        requestedUrl: target.href,
        finalUrl: page.url(),
        navigationStatus: navigation?.status() ?? null,
        initialCookieCount,
        documentTitle: await page.title(),
        links,
        manifest,
        installabilityErrors,
        appId,
        resourceProbes,
        network,
        consoleMessages,
        pageErrors,
        serviceWorkerRegistration,
        serviceWorkers,
        caches,
    }, null, 2));
    if (!ok) {
        process.exitCode = 1;
    }
} finally {
    await browser.close();
}
