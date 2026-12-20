/**
 * ERT Appointment — Admin SPA Entry Point
 * Vue 3 + Pinia. Mounts on #erta-admin-app.
 */

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import AdminApp from './components/AdminApp.vue';

const adminEl = document.getElementById('erta-admin-app');
if (adminEl) {
    const app = createApp(AdminApp, { page: adminEl.dataset.page ?? 'erta-dashboard' });
    app.use(createPinia());
    app.mount(adminEl);
}
