import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

const resolveAppName = () =>
    document.querySelector('meta[property="og:site_name"]')?.getAttribute('content')
    || import.meta.env.VITE_APP_NAME
    || 'Keluh Kesah';

createInertiaApp({
    title: (title) => {
        const name = resolveAppName();
        return title ? `${title} — ${name}` : name;
    },
    resolve: (name) =>
        resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
        document.getElementById('ssr-content')?.remove();
    },
    progress: {
        color: '#26463B',
        showSpinner: false,
    },
});
