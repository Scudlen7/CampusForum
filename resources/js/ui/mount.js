import { createApp } from 'vue';
import { showFlashMessages } from './message';

export function createPageApp(component, props = {}) {
    const pageProps = { ...(window.__PAGE_PROPS__ || {}), ...props };
    const app = createApp(component, pageProps);
    app.mount('#app');
    showFlashMessages(pageProps.flash);
    return app;
}
