/**
 * Admin extension registry.
 *
 * Add-ons extend the admin SPA without shipping code inside this plugin.
 * An add-on script (loaded in any order relative to admin.js) does:
 *
 *   window.ertaAdminExtensions = window.ertaAdminExtensions || {};
 *   (window.ertaAdminExtensions.pages = window.ertaAdminExtensions.pages || []).push({
 *     page:  'erta-reports',          // admin page slug
 *     icon:  '📈',
 *     label: 'Reports',
 *     order: 80,                      // optional sidebar position
 *     mount(el, ctx) { ...; return () => { ...cleanup } },
 *   });
 *   document.dispatchEvent(new CustomEvent('erta:extensions-changed'));
 *
 * Collections:
 *   pages         — full admin pages (sidebar items)
 *   settingsTabs  — extra tabs on the Settings page ({ key, label, mount })
 *   appointmentColumns — extra columns in the Appointments list
 *                   ({ key, label, value(appointment) → string })
 *   settingsScopes — extra scopes for the Settings and Working Hours pages
 *                   ({ key, label, placeholder, loadItems() → Promise<[{ id, name }]> })
 *   appointmentFilters — extra filters in the Appointments list
 *                   ({ key, label, options: [{ value, label }] }); the chosen
 *                   value is sent as the query parameter `key`.
 *   formSettings  — extra settings on the Forms page
 *                   ({ key, label, type: 'text' | 'checkbox', placeholder }); the
 *                   value is saved with the form under `key`.
 *
 * `mount(el, ctx)` receives a DOM element owned by the host and a context
 * object; it may return a cleanup function that is called on unmount.
 * Each extension renders with its own framework instance.
 */

import { ref } from 'vue';

const COLLECTIONS = ['pages', 'settingsTabs'];
const DATA_COLLECTIONS = ['appointmentColumns', 'appointmentFilters', 'settingsScopes', 'formSettings'];

function snapshot() {
  const src = window.ertaAdminExtensions || {};
  const out = {};
  for (const key of COLLECTIONS) {
    out[key] = (Array.isArray(src[key]) ? src[key] : [])
      .filter((e) => e && typeof e.mount === 'function')
      .slice()
      .sort((a, b) => (a.order ?? 100) - (b.order ?? 100));
  }
  for (const key of DATA_COLLECTIONS) {
    out[key] = (Array.isArray(src[key]) ? src[key] : [])
      .filter((e) => e && typeof e.key === 'string' && e.key !== '')
      .slice()
      .sort((a, b) => (a.order ?? 100) - (b.order ?? 100));
  }
  return out;
}

const state = ref(snapshot());

if (typeof document !== 'undefined') {
  document.addEventListener('erta:extensions-changed', () => {
    state.value = snapshot();
  });
}

export function useExtensions() {
  return state;
}

/**
 * Context handed to every extension mount() call.
 */
export function extensionContext(extra = {}) {
  const data = window.ertaAdminData || {};
  return {
    restUrl: data.restUrl,
    nonce: data.nonce,
    adminUrl: data.adminUrl,
    locale: data.locale,
    dateInputFormatMode: data.dateInputFormatMode,
    t: (k) => data.i18n?.[k] ?? k,
    ...extra,
  };
}
