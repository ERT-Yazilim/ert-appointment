/**
 * Mounts the admin SPA (Vue 3 + Pinia) on #erta-admin-app.
 * Loaded by main.js; see there why it is a separate chunk.
 */

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import AdminApp from './components/AdminApp.vue';

const adminEl = document.getElementById('erta-admin-app');
if (adminEl && !adminEl.__vue_app__) {
    const app = createApp(AdminApp, { page: adminEl.dataset.page ?? 'erta-dashboard' });
    app.use(createPinia());
    app.mount(adminEl);
}
