import { router, usePage } from '@inertiajs/vue3';
import { onMounted, reactive, ref } from 'vue';

type Appearance = 'light' | 'dark' | 'system';
export type ColorTheme = 'default' | 'pink' | 'green' | 'blue' | 'violet' | 'sunset' | 'aurora' | 'galaxy' | 'forest' | 'fire' | 'custom';

export type VisualStyle = 'vega' | 'nova' | 'maia' | 'lyra' | 'mira';

export type FontFamily =
    | 'instrument-sans'
    | 'space-grotesk'
    | 'syne'
    | 'plus-jakarta-sans'
    | 'urbanist'
    | 'outfit'
    | 'sora'
    | 'manrope'
    | 'dm-sans'
    | 'inter';

export interface CustomGradient {
    c1: string;
    c2: string;
    c3: string;
    direction: string;
}

const STYLE_TAG_ID = 'tweakcn-custom-theme';

// ─── Color Helpers (tweakcn palette engine) ────────────────────────────────

export function hexToHsl(hex: string): { h: number; s: number; l: number } {
    let cleanHex = hex.replace('#', '').trim();
    if (cleanHex.length === 3) {
        cleanHex = cleanHex
            .split('')
            .map((c) => c + c)
            .join('');
    }
    const r = parseInt(cleanHex.slice(0, 2), 16) / 255;
    const g = parseInt(cleanHex.slice(2, 4), 16) / 255;
    const b = parseInt(cleanHex.slice(4, 6), 16) / 255;
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    let h = 0;
    let s = 0;
    const l = (max + min) / 2;
    if (max !== min) {
        const d = max - min;
        s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
        switch (max) {
            case r:
                h = ((g - b) / d + (g < b ? 6 : 0)) / 6;
                break;
            case g:
                h = ((b - r) / d + 2) / 6;
                break;
            case b:
                h = ((r - g) / d + 4) / 6;
                break;
        }
    }
    return {
        h: Math.round(h * 360),
        s: Math.round(s * 100),
        l: Math.round(l * 100),
    };
}

/**
 * Generates full shadcn design tokens (tweakcn way) for [data-theme='custom']
 * in both Light mode and Dark mode.
 */
export function generateCustomThemeCss({ c1, c2, c3, direction }: CustomGradient): string {
    const hsl1 = hexToHsl(c1);
    const hsl2 = hexToHsl(c2);
    const hsl3 = hexToHsl(c3);

    const h = hsl1.h;
    const s = hsl1.s;
    const l = hsl1.l;

    // ── Light mode tokens (tweakcn tuned) ──
    const primaryL = `${h} ${Math.max(45, s)}% ${Math.min(50, Math.max(35, l))}%`;
    const primaryFgL = l > 65 ? `${h} 50% 6%` : `0 0% 100%`;
    const secBgL = `${h} ${Math.round(s * 0.35)}% 94%`;
    const secFgL = `${h} ${Math.round(s * 0.65)}% 20%`;
    const mutedBgL = `${h} ${Math.round(s * 0.3)}% 94%`;
    const mutedFgL = `${h} 18% 44%`;
    const accentBgL = `${h} ${Math.round(s * 0.32)}% 91%`;
    const accentFgL = `${h} ${Math.round(s * 0.65)}% 20%`;
    const borderL = `${h} ${Math.round(s * 0.25)}% 87%`;
    const inputL = `${h} ${Math.round(s * 0.25)}% 87%`;
    const ringL = primaryL;
    const sidebarBgL = `${h} ${Math.round(s * 0.35)}% 97%`;
    const sidebarFgL = `${h} ${Math.round(s * 0.55)}% 10%`;
    const sidebarPrimaryL = primaryL;
    const sidebarPrimaryFgL = primaryFgL;
    const sidebarAccentBgL = accentBgL;
    const sidebarAccentFgL = accentFgL;
    const sidebarBorderL = borderL;
    const sidebarRingL = primaryL;

    // ── Dark mode tokens (tweakcn tuned) ──
    const primaryD = `${h} ${Math.max(45, s)}% ${Math.max(55, Math.min(68, l + 10))}%`;
    const primaryFgD = `${h} 50% 5%`;
    const bgD = `${h} ${Math.round(s * 0.45)}% 5%`;
    const fgD = `${h} 20% 93%`;
    const cardD = `${h} ${Math.round(s * 0.4)}% 7%`;
    const cardFgD = `${h} 20% 93%`;
    const popoverD = cardD;
    const popoverFgD = cardFgD;
    const secBgD = `${h} 28% 14%`;
    const secFgD = `${h} 20% 93%`;
    const mutedBgD = `${h} 28% 14%`;
    const mutedFgD = `${h} 15% 63%`;
    const accentBgD = `${h} 28% 17%`;
    const accentFgD = `${h} 20% 93%`;
    const borderD = `${h} 24% 18%`;
    const inputD = `${h} 24% 18%`;
    const ringD = primaryD;
    const sidebarBgD = `${h} ${Math.round(s * 0.45)}% 4%`;
    const sidebarFgD = `${h} 20% 93%`;
    const sidebarPrimaryD = primaryD;
    const sidebarPrimaryFgD = primaryFgD;
    const sidebarAccentBgD = accentBgD;
    const sidebarAccentFgD = accentFgD;
    const sidebarBorderD = borderD;
    const sidebarRingD = primaryD;

    // ── Chart palette (derived from the 3 gradient stops) ──
    const chart1L = `${hsl1.h} ${hsl1.s}% ${hsl1.l}%`;
    const chart2L = `${hsl2.h} ${hsl2.s}% ${hsl2.l}%`;
    const chart3L = `${hsl3.h} ${hsl3.s}% ${hsl3.l}%`;
    const chart4L = `${(hsl1.h + 45) % 360} ${hsl1.s}% ${hsl1.l}%`;
    const chart5L = `${(hsl2.h + 45) % 360} ${hsl2.s}% ${hsl2.l}%`;

    const chart1D = `${hsl1.h} ${hsl1.s}% ${Math.max(55, hsl1.l)}%`;
    const chart2D = `${hsl2.h} ${hsl2.s}% ${Math.max(55, hsl2.l)}%`;
    const chart3D = `${hsl3.h} ${hsl3.s}% ${Math.max(55, hsl3.l)}%`;
    const chart4D = `${(hsl1.h + 45) % 360} ${hsl1.s}% ${Math.max(55, hsl1.l)}%`;
    const chart5D = `${(hsl2.h + 45) % 360} ${hsl2.s}% ${Math.max(55, hsl2.l)}%`;

    return `
[data-theme='custom'] {
    --primary: ${primaryL};
    --primary-foreground: ${primaryFgL};
    --secondary: ${secBgL};
    --secondary-foreground: ${secFgL};
    --muted: ${mutedBgL};
    --muted-foreground: ${mutedFgL};
    --accent: ${accentBgL};
    --accent-foreground: ${accentFgL};
    --border: ${borderL};
    --input: ${inputL};
    --ring: ${ringL};
    --sidebar-background: ${sidebarBgL};
    --sidebar-foreground: ${sidebarFgL};
    --sidebar-primary: ${sidebarPrimaryL};
    --sidebar-primary-foreground: ${sidebarPrimaryFgL};
    --sidebar-accent: ${sidebarAccentBgL};
    --sidebar-accent-foreground: ${sidebarAccentFgL};
    --sidebar-border: ${sidebarBorderL};
    --sidebar-ring: ${sidebarRingL};
    --chart-1: ${chart1L};
    --chart-2: ${chart2L};
    --chart-3: ${chart3L};
    --chart-4: ${chart4L};
    --chart-5: ${chart5L};
    --custom-color-1: ${c1};
    --custom-color-2: ${c2};
    --custom-color-3: ${c3};
    --custom-direction: ${direction};
}
.dark[data-theme='custom'] {
    --background: ${bgD};
    --foreground: ${fgD};
    --card: ${cardD};
    --card-foreground: ${cardFgD};
    --popover: ${popoverD};
    --popover-foreground: ${popoverFgD};
    --primary: ${primaryD};
    --primary-foreground: ${primaryFgD};
    --secondary: ${secBgD};
    --secondary-foreground: ${secFgD};
    --muted: ${mutedBgD};
    --muted-foreground: ${mutedFgD};
    --accent: ${accentBgD};
    --accent-foreground: ${accentFgD};
    --border: ${borderD};
    --input: ${inputD};
    --ring: ${ringD};
    --sidebar-background: ${sidebarBgD};
    --sidebar-foreground: ${sidebarFgD};
    --sidebar-primary: ${sidebarPrimaryD};
    --sidebar-primary-foreground: ${sidebarPrimaryFgD};
    --sidebar-accent: ${sidebarAccentBgD};
    --sidebar-accent-foreground: ${sidebarAccentFgD};
    --sidebar-border: ${sidebarBorderD};
    --sidebar-ring: ${sidebarRingD};
    --chart-1: ${chart1D};
    --chart-2: ${chart2D};
    --chart-3: ${chart3D};
    --chart-4: ${chart4D};
    --chart-5: ${chart5D};
    --custom-color-1: ${c1};
    --custom-color-2: ${c2};
    --custom-color-3: ${c3};
    --custom-direction: ${direction};
}
html[data-theme='custom'] .bg-primary {
    background-color: transparent !important;
    background-image: linear-gradient(${direction}, ${c1} 0%, ${c2} 50%, ${c3} 100%) !important;
}
html[data-theme='custom'] .hover\\:bg-primary\\/90:hover {
    background-color: transparent !important;
    background-image: linear-gradient(${direction}, ${c1} 0%, ${c2} 50%, ${c3} 100%) !important;
    opacity: 0.92;
}
html.dark[data-theme='custom'] .bg-primary {
    background-color: transparent !important;
    background-image: linear-gradient(${direction}, ${c1} 0%, ${c2} 50%, ${c3} 100%) !important;
}
html.dark[data-theme='custom'] .hover\\:bg-primary\\/90:hover {
    background-color: transparent !important;
    background-image: linear-gradient(${direction}, ${c1} 0%, ${c2} 50%, ${c3} 100%) !important;
    opacity: 0.92;
}
`;
}

/** Injects full tweakcn CSS token rules and sets inline properties on <html> */
export function applyGradientVars(gradient: CustomGradient) {
    if (typeof document === 'undefined') return;

    const el = document.documentElement;
    el.style.setProperty('--custom-color-1', gradient.c1);
    el.style.setProperty('--custom-color-2', gradient.c2);
    el.style.setProperty('--custom-color-3', gradient.c3);
    el.style.setProperty('--custom-direction', gradient.direction);

    const css = generateCustomThemeCss(gradient);
    let styleEl = document.getElementById(STYLE_TAG_ID) as HTMLStyleElement | null;
    if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = STYLE_TAG_ID;
        document.head.appendChild(styleEl);
    }
    styleEl.textContent = css;
}

export function removeCustomGradientStyle() {
    if (typeof document === 'undefined') return;
    const styleEl = document.getElementById(STYLE_TAG_ID);
    if (styleEl) {
        styleEl.remove();
    }
    const el = document.documentElement;
    el.style.removeProperty('--custom-color-1');
    el.style.removeProperty('--custom-color-2');
    el.style.removeProperty('--custom-color-3');
    el.style.removeProperty('--custom-direction');
}

// ─── User Resolution & Storage Scoping ─────────────────────────────────────

let currentAuthUser: any = null;

export function setCurrentAuthUser(user: any) {
    if (user && user.id) {
        currentAuthUser = user;
        try {
            sessionStorage.setItem('pos_active_user_id', String(user.id));
            localStorage.setItem('pos_active_user_id', String(user.id));
        } catch {
            // ignore
        }
    } else if (user === null) {
        currentAuthUser = null;
        try {
            sessionStorage.removeItem('pos_active_user_id');
            localStorage.removeItem('pos_active_user_id');
            localStorage.removeItem('pos_current_color_theme');
        } catch {
            // ignore
        }
    }
}

export function getActiveUser(): any | null {
    if (typeof window === 'undefined') return null;

    // 1. Cached in-memory user
    if (currentAuthUser && currentAuthUser.id) {
        return currentAuthUser;
    }

    // 2. Inertia usePage() if within Vue execution context
    try {
        const page = usePage();
        if (page?.props?.auth?.user?.id) {
            setCurrentAuthUser(page.props.auth.user);
            return page.props.auth.user;
        }
    } catch {
        // outside Vue setup, continue
    }

    // 3. window.history.state?.page (Inertia keeps the page state here on every visit)
    try {
        const historyPage = window.history?.state?.page;
        if (historyPage?.props?.auth?.user?.id) {
            setCurrentAuthUser(historyPage.props.auth.user);
            return historyPage.props.auth.user;
        }
    } catch {
        // ignore
    }

    // 4. Initial server-rendered #app dataset
    try {
        const appEl = document.getElementById('app');
        if (appEl?.dataset?.page) {
            const pageData = JSON.parse(appEl.dataset.page);
            if (pageData?.props?.auth?.user?.id) {
                setCurrentAuthUser(pageData.props.auth.user);
                return pageData.props.auth.user;
            }
        }
    } catch {
        // ignore
    }

    // 5. Stored active user ID fallback
    try {
        const storedId = sessionStorage.getItem('pos_active_user_id') || localStorage.getItem('pos_active_user_id');
        if (storedId) {
            return { id: storedId };
        }
    } catch {
        // ignore
    }

    return null;
}

export function getActiveUserId(): number | string | null {
    const user = getActiveUser();
    return user?.id || sessionStorage.getItem('pos_active_user_id') || localStorage.getItem('pos_active_user_id') || null;
}

export function getUserStorageKey(userId: number | string, key: string): string {
    return `pos_user_${userId}_${key}`;
}

/** Removes old global un-isolated keys so they don't leak across users */
export function cleanupLegacyKeys() {
    if (typeof window === 'undefined') return;
    try {
        localStorage.removeItem('color-theme');
        localStorage.removeItem('custom-gradient');
        localStorage.removeItem('pos_current_color_theme');
        localStorage.removeItem('pos_current_app_style');
        localStorage.removeItem('pos_current_font_family');
    } catch {
        // ignore
    }
}

async function persistUserThemeOnServer(payload: {
    color_theme?: string;
    appearance?: Appearance;
    custom_gradient?: CustomGradient;
    app_style?: VisualStyle;
    font_family?: FontFamily;
}) {
    if (typeof window === 'undefined') return;

    try {
        const xsrfCookie = document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')
            .slice(1)
            .join('');
        const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content;
        const headers: Record<string, string> = {
            'Content-Type': 'application/json',
            Accept: 'application/json',
        };

        if (xsrfCookie) {
            headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfCookie);
        } else if (csrfToken) {
            headers['X-CSRF-TOKEN'] = csrfToken;
        }

        await fetch('/settings/appearance', {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: JSON.stringify(payload),
        });
    } catch {
        // fail silently; local per-user cache is already saved
    }
}

// ─── DOM Theme Setters ─────────────────────────────────────────────────────

export function updateTheme(value: Appearance) {
    if (typeof document === 'undefined') return;
    if (value === 'system') {
        const systemTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        document.documentElement.classList.toggle('dark', systemTheme === 'dark');
    } else {
        document.documentElement.classList.toggle('dark', value === 'dark');
    }
}

export function updateColorTheme(theme: ColorTheme) {
    if (typeof document === 'undefined') return;
    if (theme === 'default') {
        document.documentElement.removeAttribute('data-theme');
        removeCustomGradientStyle();
    } else if (theme === 'custom') {
        document.documentElement.setAttribute('data-theme', 'custom');
    } else {
        document.documentElement.setAttribute('data-theme', theme);
        removeCustomGradientStyle();
    }
}

export function updateVisualStyle(style: VisualStyle) {
    if (typeof document === 'undefined') return;
    if (style === 'vega') {
        document.documentElement.removeAttribute('data-style');
    } else {
        document.documentElement.setAttribute('data-style', style);
    }
}

export const FONT_FAMILY_MAP: Record<FontFamily, string> = {
    'instrument-sans': "'Instrument Sans', sans-serif",
    'space-grotesk': "'Space Grotesk', sans-serif",
    syne: "'Syne', sans-serif",
    'plus-jakarta-sans': "'Plus Jakarta Sans', sans-serif",
    urbanist: "'Urbanist', sans-serif",
    outfit: "'Outfit', sans-serif",
    sora: "'Sora', sans-serif",
    manrope: "'Manrope', sans-serif",
    'dm-sans': "'DM Sans', sans-serif",
    inter: "'Inter', sans-serif",
};

export function updateFontFamily(font: FontFamily) {
    if (typeof document === 'undefined') return;

    // Set/remove the data-font attribute on <html> — identical pattern to data-theme / data-style.
    // The CSS [html[data-font='…'] *] rules in app.css handle the font-family cascade.
    if (font === 'instrument-sans') {
        document.documentElement.removeAttribute('data-font');
    } else {
        document.documentElement.setAttribute('data-font', font);
    }

    // Clear any inline overrides from previous sessions so CSS rules take full control
    document.documentElement.style.removeProperty('--font-sans');
    if (document.body) {
        document.body.style.removeProperty('--font-sans');
        document.body.style.removeProperty('font-family');
    }
}

// ─── Shared Reactive State (Singleton) ─────────────────────────────────────

const appearance = ref<Appearance>('system');
const colorTheme = ref<ColorTheme>('default');
const visualStyle = ref<VisualStyle>('vega');
const fontFamily = ref<FontFamily>('instrument-sans');
const customGradient = reactive<CustomGradient>({
    c1: '#7c3aed',
    c2: '#3b82f6',
    c3: '#ec4899',
    direction: '135deg',
});

// ─── Auth / Login Page Detection ───────────────────────────────────────────

export function isAuthOrLoginPage(pageObj?: any): boolean {
    if (typeof window === 'undefined') return false;

    const path = window.location.pathname.toLowerCase();
    if (
        path.includes('/login') ||
        path.includes('/register') ||
        path.includes('/forgot-password') ||
        path.includes('/reset-password') ||
        path.includes('/confirm-password') ||
        path.includes('/verify-email')
    ) {
        return true;
    }

    const comp = pageObj?.component || window.history?.state?.page?.component;
    if (comp && typeof comp === 'string') {
        const lowerComp = comp.toLowerCase();
        if (lowerComp.startsWith('auth/') || lowerComp.includes('login')) {
            return true;
        }
    }

    return false;
}

// ─── User Synchronization ──────────────────────────────────────────────────

/**
 * Synchronizes the theme for the specific authenticated user.
 * If current page is login/auth: always strictly default.
 * If user is null (guest / unauthenticated / logged out):
 * strictly resets to default theme and default appearance.
 * If user has no custom theme selected:
 * strictly stays on default theme.
 */
export function syncUserTheme(userParam?: any, pageParam?: any) {
    if (typeof window === 'undefined') return;

    cleanupLegacyKeys();

    // 0. Login & auth pages must NEVER adapt to any theme, style, or font - always strictly default
    if (isAuthOrLoginPage(pageParam)) {
        appearance.value = 'system';
        colorTheme.value = 'default';
        visualStyle.value = 'vega';
        fontFamily.value = 'instrument-sans';
        updateColorTheme('default');
        updateTheme('system');
        updateVisualStyle('vega');
        updateFontFamily('instrument-sans');
        removeCustomGradientStyle();
        return;
    }

    let user = userParam;
    if (user === undefined) {
        user = getActiveUser();
    }

    if (user && user.id) {
        setCurrentAuthUser(user);
    }

    const userId = user?.id || getActiveUserId();

    // 1. Unauthenticated / guest / logged out: strictly default theme, style, and font
    if (!userId) {
        appearance.value = 'system';
        colorTheme.value = 'default';
        visualStyle.value = 'vega';
        fontFamily.value = 'instrument-sans';
        updateColorTheme('default');
        updateTheme('system');
        updateVisualStyle('vega');
        updateFontFamily('instrument-sans');
        removeCustomGradientStyle();
        return;
    }

    // 2. Cache user's database theme_preference to local user-scoped keys.
    //    Always write DB values first — they are the source of truth after a server
    //    persist — so that navigation (which re-runs syncUserTheme) never loses the
    //    saved theme even before localStorage has been written by the async fetch.
    const dbPref = user?.theme_preference;
    if (dbPref && typeof dbPref === 'object') {
        if (dbPref.color_theme) {
            localStorage.setItem(getUserStorageKey(userId, 'color_theme'), dbPref.color_theme);
        }
        if (dbPref.appearance) {
            localStorage.setItem(getUserStorageKey(userId, 'appearance'), dbPref.appearance);
        }
        if (dbPref.app_style) {
            localStorage.setItem(getUserStorageKey(userId, 'app_style'), dbPref.app_style);
        }
        if (dbPref.font_family) {
            localStorage.setItem(getUserStorageKey(userId, 'font_family'), dbPref.font_family);
        }
        // Only restore custom_gradient from DB when the saved theme IS custom,
        // so we never overwrite a locally-modified (but not yet applied) gradient.
        if (dbPref.custom_gradient && dbPref.color_theme === 'custom') {
            localStorage.setItem(getUserStorageKey(userId, 'custom_gradient'), JSON.stringify(dbPref.custom_gradient));
        }
    }

    // 3. Resolve user-specific theme
    const savedColorTheme = localStorage.getItem(getUserStorageKey(userId, 'color_theme')) as ColorTheme | null;
    const savedAppearance = localStorage.getItem(getUserStorageKey(userId, 'appearance')) as Appearance | null;
    // Only load custom_gradient from localStorage when the saved theme is actually 'custom'
    const savedCustomGradientRaw = savedColorTheme === 'custom' ? localStorage.getItem(getUserStorageKey(userId, 'custom_gradient')) : null;

    // Restore appearance mode
    appearance.value = savedAppearance || 'system';
    updateTheme(appearance.value);

    // Restore visual style (shadcn style preset) - strictly user-scoped
    const savedStyle = (localStorage.getItem(getUserStorageKey(userId, 'app_style')) as VisualStyle) || 'vega';
    visualStyle.value = savedStyle;
    updateVisualStyle(savedStyle);

    // Restore font family (10 creative & stylistic fonts) - strictly user-scoped
    const savedFont = (localStorage.getItem(getUserStorageKey(userId, 'font_family')) as FontFamily) || 'instrument-sans';
    fontFamily.value = savedFont;
    updateFontFamily(savedFont);

    // Restore custom gradient configuration if present
    if (savedCustomGradientRaw) {
        try {
            const parsed = JSON.parse(savedCustomGradientRaw);
            Object.assign(customGradient, parsed);
        } catch {
            // ignore
        }
    }

    // Restore color theme
    const effectiveTheme: ColorTheme = savedColorTheme || 'default';
    colorTheme.value = effectiveTheme;

    if (effectiveTheme === 'custom') {
        applyGradientVars(customGradient);
        updateColorTheme('custom');
    } else {
        updateColorTheme(effectiveTheme);
    }
}

const mediaQuery = typeof window !== 'undefined' ? window.matchMedia('(prefers-color-scheme: dark)') : null;

const handleSystemThemeChange = () => {
    if (isAuthOrLoginPage()) {
        updateTheme('system');
        return;
    }
    const userId = getActiveUserId();
    let currentAppearance: Appearance = 'system';
    if (userId) {
        currentAppearance = (localStorage.getItem(getUserStorageKey(userId, 'appearance')) as Appearance) || 'system';
    }
    updateTheme(currentAppearance);
};

// ─── Init (runs on every page load via app.ts) ────────────────────────────

let isRouterListenerAttached = false;

export function initializeTheme() {
    if (typeof window === 'undefined') return;

    syncUserTheme();

    if (!isRouterListenerAttached) {
        isRouterListenerAttached = true;
        mediaQuery?.addEventListener('change', handleSystemThemeChange);

        // Auto re-sync theme whenever navigating, logging in, logging out, or switching users
        router.on('navigate', (event) => {
            const page = event.detail.page;
            const pageProps = (page?.props || {}) as any;
            const user = pageProps?.auth?.user ?? null;
            syncUserTheme(user, page);
        });

        router.on('finish', () => {
            const historyPage = window.history?.state?.page;
            const user = historyPage?.props?.auth?.user;
            if (user) {
                syncUserTheme(user, historyPage);
            }
        });
    }
}

// ─── Composable ───────────────────────────────────────────────────────────

export function useAppearance() {
    onMounted(() => {
        initializeTheme();
    });

    function updateAppearance(value: Appearance) {
        appearance.value = value;
        updateTheme(value);

        const userId = getActiveUserId();
        if (userId) {
            localStorage.setItem(getUserStorageKey(userId, 'appearance'), value);
            persistUserThemeOnServer({ appearance: value });
        }
    }

    function setColorTheme(value: ColorTheme) {
        if (value === 'custom') {
            applyCustomGradient();
            return;
        }
        colorTheme.value = value;
        updateColorTheme(value);

        const userId = getActiveUserId();
        if (userId) {
            localStorage.setItem(getUserStorageKey(userId, 'color_theme'), value);
            persistUserThemeOnServer({ color_theme: value });
        }
    }

    function applyCustomGradient() {
        applyGradientVars(customGradient);
        colorTheme.value = 'custom';
        updateColorTheme('custom');

        const userId = getActiveUserId();
        if (userId) {
            const gradCopy = { ...customGradient };
            localStorage.setItem(getUserStorageKey(userId, 'custom_gradient'), JSON.stringify(gradCopy));
            localStorage.setItem(getUserStorageKey(userId, 'color_theme'), 'custom');
            persistUserThemeOnServer({
                color_theme: 'custom',
                custom_gradient: gradCopy,
            });
        }
    }

    /** Realtime preview sync when editing custom gradient in the builder.
     *  Only writes to localStorage when the active saved theme is 'custom',
     *  so live-editing the picker doesn't pollute the user's saved non-custom theme. */
    function syncLiveCustomGradient() {
        // Always update the DOM preview
        applyGradientVars(customGradient);
        const userId = getActiveUserId();
        // Only persist to localStorage if the user has already committed to 'custom'
        if (userId && colorTheme.value === 'custom') {
            localStorage.setItem(getUserStorageKey(userId, 'custom_gradient'), JSON.stringify({ ...customGradient }));
        }
        if (colorTheme.value === 'custom') {
            updateColorTheme('custom');
        }
    }

    function setVisualStyle(value: VisualStyle) {
        visualStyle.value = value;
        updateVisualStyle(value);

        const userId = getActiveUserId();
        if (userId) {
            localStorage.setItem(getUserStorageKey(userId, 'app_style'), value);
            persistUserThemeOnServer({ app_style: value });
        }
    }

    function setFontFamily(value: FontFamily) {
        fontFamily.value = value;
        updateFontFamily(value);

        const userId = getActiveUserId();
        if (userId) {
            localStorage.setItem(getUserStorageKey(userId, 'font_family'), value);
            persistUserThemeOnServer({ font_family: value });
        }
    }

    return {
        appearance,
        updateAppearance,
        colorTheme,
        setColorTheme,
        visualStyle,
        setVisualStyle,
        fontFamily,
        setFontFamily,
        customGradient,
        applyCustomGradient,
        syncLiveCustomGradient,
    };
}
