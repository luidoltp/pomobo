const menuButton = document.querySelector('[data-menu-button]');
const menuPanel = document.querySelector('[data-menu-panel]');
const menuOverlay = document.querySelector('[data-menu-overlay]');
let lastFocused = null;

function menuFocusable() {
    return menuPanel ? [...menuPanel.querySelectorAll('a, button, input, [tabindex]:not([tabindex="-1"])')] : [];
}

function closeMenu() {
    if (!menuButton || !menuPanel || !menuOverlay) return;
    menuPanel.hidden = true;
    menuOverlay.hidden = true;
    menuButton.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('menu-open');
    (lastFocused ?? menuButton).focus();
}

function openMenu() {
    if (!menuButton || !menuPanel || !menuOverlay) return;
    lastFocused = document.activeElement;
    menuPanel.hidden = false;
    menuOverlay.hidden = false;
    menuButton.setAttribute('aria-expanded', 'true');
    document.body.classList.add('menu-open');
    menuFocusable()[0]?.focus();
}

menuButton?.addEventListener('click', () => menuButton.getAttribute('aria-expanded') === 'true' ? closeMenu() : openMenu());
menuOverlay?.addEventListener('click', closeMenu);
document.querySelector('[data-menu-close]')?.addEventListener('click', closeMenu);
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && menuButton?.getAttribute('aria-expanded') === 'true') closeMenu();
    if (event.key === 'Tab' && menuButton?.getAttribute('aria-expanded') === 'true') {
        const focusable = menuFocusable();
        if (!focusable.length) return;
        const first = focusable[0], last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
});

const filterButton = document.querySelector('[data-filter-toggle]');
const filterPanel = document.querySelector('[data-filter-panel]');
function setFilters(open) {
    if (!filterButton || !filterPanel) return;
    filterPanel.hidden = !open;
    filterButton.setAttribute('aria-expanded', open ? 'true' : 'false');
    filterButton.setAttribute('aria-label', open ? filterButton.dataset.hideLabel : filterButton.dataset.showLabel);
}
if (filterButton && filterPanel) {
    setFilters(false);
    filterButton.addEventListener('click', () => setFilters(filterButton.getAttribute('aria-expanded') !== 'true'));
}

function parseMinor(value) {
    const normalized = value.trim().replace(/\s/g, '').replace(',', '.');
    const match = normalized.match(/^(?:0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/);
    if (!match) return null;
    const [whole, fraction = ''] = normalized.split('.');
    const minor = (Number(whole) * 100) + Number(fraction.padEnd(2, '0'));
    return Number.isSafeInteger(minor) && minor > 0 ? minor : null;
}

function formatMinor(minor, currency) {
    const negative = minor < 0;
    const absolute = Math.abs(minor);
    const english = document.documentElement.lang.toLowerCase().startsWith('en');
    const locale = english ? 'en-US' : 'de-DE';
    const number = Math.floor(absolute / 100).toLocaleString(locale) + (english ? '.' : ',') + String(absolute % 100).padStart(2, '0');
    return currency === 'EUR'
        ? (negative ? '-' : '') + '€' + (english ? '' : ' ') + number
        : (negative ? '-' : '') + currency + ' ' + number;
}

const bookingForm = document.querySelector('[data-current-balance]');
if (bookingForm) {
    const amount = bookingForm.querySelector('#amount');
    const previewValue = bookingForm.querySelector('[data-balance-preview-value]');
    const updatePreview = () => {
        const minor = parseMinor(amount?.value ?? '');
        if (minor === null || !previewValue) {
            if (previewValue) previewValue.textContent = '—';
            return;
        }
        const type = bookingForm.querySelector('input[name="type"]:checked')?.value;
        const current = Number(bookingForm.dataset.currentBalance);
        const newBalance = current + (type === 'deposit' ? minor : -minor);
        previewValue.textContent = formatMinor(newBalance, bookingForm.dataset.currency ?? 'EUR');
    };
    amount?.addEventListener('input', updatePreview);
    for (const type of bookingForm.querySelectorAll('input[name="type"]')) type.addEventListener('change', updatePreview);
    updatePreview();
}

const orderList = document.querySelector('[data-account-order-list]');
if (orderList) {
    let dragged = null;
    const move = (item, direction) => {
        const sibling = direction < 0 ? item.previousElementSibling : item.nextElementSibling;
        if (!sibling) return;
        if (direction < 0) orderList.insertBefore(item, sibling);
        else orderList.insertBefore(sibling, item);
        item.querySelector(direction < 0 ? '[data-move-up]' : '[data-move-down]')?.focus();
    };
    orderList.addEventListener('click', event => {
        const button = event.target.closest('button');
        const item = button?.closest('[data-order-item]');
        if (button?.matches('[data-move-up]') && item) move(item, -1);
        if (button?.matches('[data-move-down]') && item) move(item, 1);
    });
    orderList.addEventListener('dragstart', event => { dragged = event.target.closest('[data-order-item]'); });
    orderList.addEventListener('dragover', event => { event.preventDefault(); const target = event.target.closest('[data-order-item]'); if (dragged && target && target !== dragged) orderList.insertBefore(dragged, target); });
    orderList.addEventListener('dragend', () => { dragged = null; });
}

const colorForm = document.querySelector('[data-color-profile-form]');
if (colorForm) {
    const updateColorPreview = () => {
        const preview = colorForm.querySelector('[data-color-preview]');
        const value = name => colorForm.querySelector('[name="' + name + '"]')?.value;
        if (!preview) return;
        preview.style.cssText = '--preview-primary:' + value('primary_color') + ';--preview-background:' + value('background_color') + ';--preview-surface:' + value('surface_color') + ';--preview-text:' + value('text_color') + ';--preview-positive:' + value('positive_color') + ';--preview-border:' + value('border_color');
    };
    for (const picker of colorForm.querySelectorAll('[data-color-picker]')) picker.addEventListener('input', () => { colorForm.querySelector('#' + picker.dataset.colorPicker).value = picker.value.toUpperCase(); updateColorPreview(); });
    for (const input of colorForm.querySelectorAll('[data-color-hex]')) input.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(input.value)) colorForm.querySelector('[data-color-picker="' + input.name + '"]').value = input.value; updateColorPreview(); });
    updateColorPreview();
}

for (const button of document.querySelectorAll('[data-copy-target]')) {
    button.addEventListener('click', async () => {
        const target = document.getElementById(button.dataset.copyTarget) ?? document.querySelector(button.dataset.copyTarget);
        if (!target) return;
        await navigator.clipboard.writeText(target.value ?? target.textContent ?? '');
        button.textContent = button.dataset.copiedLabel ?? button.textContent;
    });
}

for (const form of document.querySelectorAll('form[data-confirm]')) {
    form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm ?? '')) event.preventDefault();
    });
}

if ('serviceWorker' in navigator) window.addEventListener('load', () => {
    const workerUrl = document.documentElement.dataset.serviceWorkerUrl;
    if (workerUrl) navigator.serviceWorker.register(workerUrl);
});

for (const link of document.querySelectorAll('[data-native-back]')) {
    link.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        const canGoBack = window.navigation && 'canGoBack' in window.navigation
            ? window.navigation.canGoBack
            : history.length > 1;
        if (canGoBack) {
            event.preventDefault();
            window.history.back();
        }
    });
}
