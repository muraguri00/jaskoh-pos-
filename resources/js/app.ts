import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { initializeTheme, setCurrentAuthUser, syncUserTheme } from './composables/useAppearance';
import { updateTabFavicon } from './composables/useFavicon';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => {
        // Route error status codes to the branded error page
        const errorPageMatch = name.match(/^errors\/(\d{3})$/);
        if (errorPageMatch) {
            return resolvePageComponent('./pages/errors/Error.vue', import.meta.glob<DefineComponent>('./pages/**/*.vue'));
        }
        return resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue'));
    },
    setup({ el, App, props, plugin }) {
        if (typeof window !== 'undefined' && (!window.history.state || !window.history.state.page)) {
            window.history.replaceState({ ...(window.history.state || {}), page: props.initialPage }, '');
        }

        const initialProps = props.initialPage.props as any;
        const initialLogo = initialProps?.tenant?.logo_url || initialProps?.auth?.tenant?.logo_url;
        updateTabFavicon(initialLogo);

        setCurrentAuthUser(initialProps?.auth?.user ?? null);
        syncUserTheme(initialProps?.auth?.user ?? null, props.initialPage);

        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

// Update tab favicon on navigation / page updates
router.on('navigate', (event) => {
    const pageProps = event.detail.page.props as any;
    const logo = pageProps?.tenant?.logo_url || pageProps?.auth?.tenant?.logo_url;
    updateTabFavicon(logo);
    setCurrentAuthUser(pageProps?.auth?.user ?? null);
    syncUserTheme(pageProps?.auth?.user ?? null, event.detail.page);
});

router.on('finish', () => {
    const pageProps = (router.page?.props || {}) as any;
    const logo = pageProps?.tenant?.logo_url || pageProps?.auth?.tenant?.logo_url;
    if (logo) {
        updateTabFavicon(logo);
    }
});

// Auto-refresh on 419 (Page Expired / Session Timeout)
router.on('invalid', (event) => {
    if (event.detail.response.status === 419) {
        event.preventDefault();
        window.location.reload();
    }
});

// This will set light / dark mode on page load...
initializeTheme();
