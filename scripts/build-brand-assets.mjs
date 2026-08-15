import { chromium } from '@playwright/test';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';

const root = process.cwd();
const logoSource = path.join(root, 'design-input/pomobo-logo.png');
const iconSource = path.join(root, 'design-input/pomobo-icon.png');
const imageDirectory = path.join(root, 'public/images');
const iconDirectory = path.join(root, 'public/pomobo-assets/icons');
await mkdir(imageDirectory, { recursive: true });
await mkdir(iconDirectory, { recursive: true });
const browser = await chromium.launch({ headless: true });
const page = await browser.newPage();

async function loadImage(source) {
    const bytes = await readFile(source);
    const dataUrl = `data:image/png;base64,${bytes.toString('base64')}`;
    return page.evaluate(async value => {
        const image = new Image();
        image.src = value;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;
        const context = canvas.getContext('2d', { willReadFrequently: true });
        context.drawImage(image, 0, 0);
        const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
        let left = canvas.width, top = canvas.height, right = 0, bottom = 0;
        const colors = new Map();
        for (let y = 0; y < canvas.height; y += 2) {
            for (let x = 0; x < canvas.width; x += 2) {
                const offset = (y * canvas.width + x) * 4;
                const alpha = pixels[offset + 3];
                if (alpha < 24) continue;
                left = Math.min(left, x); top = Math.min(top, y); right = Math.max(right, x); bottom = Math.max(bottom, y);
                const red = pixels[offset], green = pixels[offset + 1], blue = pixels[offset + 2];
                const maximum = Math.max(red, green, blue), minimum = Math.min(red, green, blue);
                if (maximum - minimum < 42 || maximum > 246 || maximum < 45) continue;
                const hex = [red, green, blue].map(channel => Math.round(channel / 16) * 16).map(channel => Math.min(channel, 255).toString(16).padStart(2, '0')).join('');
                colors.set(hex, (colors.get(hex) ?? 0) + 1);
            }
        }
        return { dataUrl: value, width: canvas.width, height: canvas.height, bounds: { left, top, width: right - left + 1, height: bottom - top + 1 }, palette: [...colors.entries()].sort((a, b) => b[1] - a[1]).slice(0, 12) };
    }, dataUrl);
}

async function render(source, destination, width, height, options = {}) {
    const encoded = await page.evaluate(async ({ sourceData, targetWidth, targetHeight, background, padding }) => {
        const image = new Image(); image.src = sourceData.dataUrl; await image.decode();
        const canvas = document.createElement('canvas'); canvas.width = targetWidth; canvas.height = targetHeight;
        const context = canvas.getContext('2d'); context.imageSmoothingEnabled = true; context.imageSmoothingQuality = 'high';
        if (background) { context.fillStyle = background; context.fillRect(0, 0, targetWidth, targetHeight); }
        const bounds = sourceData.bounds;
        const scale = Math.min(targetWidth * (1 - padding * 2) / bounds.width, targetHeight * (1 - padding * 2) / bounds.height);
        const drawWidth = bounds.width * scale, drawHeight = bounds.height * scale;
        context.drawImage(image, bounds.left, bounds.top, bounds.width, bounds.height, (targetWidth - drawWidth) / 2, (targetHeight - drawHeight) / 2, drawWidth, drawHeight);
        return canvas.toDataURL('image/png').split(',')[1];
    }, { sourceData: source, targetWidth: width, targetHeight: height, background: options.background ?? null, padding: options.padding ?? 0.06 });
    await writeFile(destination, Buffer.from(encoded, 'base64'));
}

const logo = await loadImage(logoSource);
const icon = await loadImage(iconSource);
const logoHeight = Math.max(1, Math.round(640 * logo.bounds.height / logo.bounds.width));
await render(logo, path.join(imageDirectory, 'pomobo-logo.png'), 640, logoHeight, { padding: 0 });
await render(icon, path.join(iconDirectory, 'icon-192.png'), 192, 192, { background: '#e9fbf8', padding: 0.1 });
await render(icon, path.join(iconDirectory, 'icon-512.png'), 512, 512, { background: '#e9fbf8', padding: 0.1 });
await render(icon, path.join(iconDirectory, 'apple-touch-icon.png'), 180, 180, { background: '#e9fbf8', padding: 0.1 });
await render(icon, path.join(root, 'public', 'apple-touch-icon.png'), 180, 180, { background: '#e9fbf8', padding: 0.1 });
await render(icon, path.join(iconDirectory, 'favicon-48.png'), 48, 48);
const faviconPng = await readFile(path.join(iconDirectory, 'favicon-48.png'));
const faviconHeader = Buffer.alloc(22);
faviconHeader.writeUInt16LE(0, 0);
faviconHeader.writeUInt16LE(1, 2);
faviconHeader.writeUInt16LE(1, 4);
faviconHeader.writeUInt8(48, 6);
faviconHeader.writeUInt8(48, 7);
faviconHeader.writeUInt16LE(1, 10);
faviconHeader.writeUInt16LE(32, 12);
faviconHeader.writeUInt32LE(faviconPng.length, 14);
faviconHeader.writeUInt32LE(faviconHeader.length, 18);
await writeFile(path.join(root, 'public', 'favicon.ico'), Buffer.concat([faviconHeader, faviconPng]));
await render(icon, path.join(iconDirectory, 'maskable-192.png'), 192, 192, { background: '#e9fbf8', padding: 0.18 });
await render(icon, path.join(iconDirectory, 'maskable-512.png'), 512, 512, { background: '#e9fbf8', padding: 0.18 });
console.log(JSON.stringify({ logo: { width: logo.width, height: logo.height, bounds: logo.bounds, palette: logo.palette }, icon: { width: icon.width, height: icon.height, bounds: icon.bounds, palette: icon.palette } }, null, 2));
await browser.close();
