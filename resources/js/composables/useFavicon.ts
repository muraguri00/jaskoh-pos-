/**
 * Dynamically updates the browser tab icon (favicon) to the business logo or fallback.
 */
export function updateTabFavicon(iconUrl?: string | null): void {
    if (typeof document === 'undefined') return;

    const trimmed = iconUrl && typeof iconUrl === 'string' ? iconUrl.trim() : '';
    const targetHref = trimmed || '/favicon.ico';

    let link = document.querySelector<HTMLLinkElement>('#app-favicon') || document.querySelector<HTMLLinkElement>("link[rel~='icon']");

    if (!link) {
        link = document.createElement('link');
        link.id = 'app-favicon';
        link.rel = 'icon';
        document.head.appendChild(link);
    }

    // Assign appropriate MIME type based on extension
    const cleanLower = targetHref.split('?')[0].toLowerCase();
    if (cleanLower.endsWith('.svg')) {
        link.type = 'image/svg+xml';
    } else if (cleanLower.endsWith('.png')) {
        link.type = 'image/png';
    } else if (cleanLower.endsWith('.webp')) {
        link.type = 'image/webp';
    } else if (cleanLower.endsWith('.jpg') || cleanLower.endsWith('.jpeg')) {
        link.type = 'image/jpeg';
    } else if (cleanLower.endsWith('.ico')) {
        link.type = 'image/x-icon';
    } else {
        link.removeAttribute('type');
    }

    if (link.getAttribute('href') !== targetHref) {
        link.href = targetHref;
    }
}
