<template>
  <div class="erta-admin-wrap">

    <!-- Sidebar nav -->
    <nav class="erta-sidebar">
      <div class="erta-sidebar__brand">📅 ERT Appointment</div>
      <ul class="erta-nav">
        <li v-for="item in allNavItems" :key="item.page">
          <a v-if="item.externalUrl"
            class="erta-nav__item"
            :href="item.externalUrl">
            <span class="erta-nav__icon">{{ item.icon }}</span>
            {{ item.label }}
          </a>
          <button v-else
            class="erta-nav__item"
            :class="{ 'erta-nav__item--active': currentPage === item.page }"
            @click="navigate(item.page)"
          >
            <span class="erta-nav__icon">{{ item.icon }}</span>
            {{ item.label }}
            <span v-if="(item.pro || item.proBadgeOnly) && !isPro" class="erta-pro-badge">PRO</span>
          </button>
        </li>
        <li v-if="!isPro">
          <a
            class="erta-nav__item"
            :href="buyProUrl"
            target="_blank"
            rel="noopener noreferrer"
          >
            <span class="erta-nav__icon">🚀</span>
            {{ t('buyPro') }}
            <span class="erta-pro-badge">PRO</span>
          </a>
        </li>
      </ul>
    </nav>

    <!-- Content area -->
    <main class="erta-admin-content">

      <component
        :is="currentComponent"
        :key="currentPage"
      />

    </main>
  </div>
</template>

<script setup>
import { ref, computed, defineAsyncComponent, markRaw } from 'vue';

const props = defineProps({ page: { type: String, default: 'erta-dashboard' } });

const isPro       = window.ertaAdminData?.isPro ?? false;
const buyProUrl   = window.ertaAdminData?.buyProUrl ?? 'https://www.ertyazilim.com/magaza/appointment-booking-pro';
const t           = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const currentPage = ref(props.page);

// ── Core nav items ─────────────────────────────────────────────────────────
const coreNavItems = [
  { page: 'erta-dashboard',     icon: '📊', label: t('dashboard')     },
  { page: 'erta-appointments',  icon: '📋', label: t('appointments')  },
  { page: 'erta-departments',   icon: '🏢', label: t('departments'),   proBadgeOnly: true },
  { page: 'erta-providers',     icon: '👤', label: t('providers'),     proBadgeOnly: true },
  { page: 'erta-forms',         icon: '📝', label: t('forms')          },
  { page: 'erta-working-hours', icon: '🕐', label: t('workingHours')  },
  { page: 'erta-notifications', icon: '🔔', label: t('notifications') },
  { page: 'erta-reports',       icon: '📈', label: t('reports'),       pro: true },
  { page: 'erta-settings',      icon: '⚙️',  label: t('settings')      },
  // Pro: Payments — shown only when Pro is active (injected via ertaAdminProPages).
  // The entry is included here so clicking "erta-payments" in the WP admin
  // sidebar (added by ProPlugin::registerAdminPages) renders the correct Vue
  // component rather than falling back to the Dashboard.
  ...(isPro ? [
    { page: 'erta-payments', icon: '💳', label: t('payments') },
    { page: 'erta-license', icon: '🔑', label: t('license') },
  ] : []),
];

// ── Pro page injection ──────────────────────────────────────────────────────
// Pro add-ons can push extra nav items via:
//   window.ertaAdminProPages = [{ page: 'slug', icon: '…', label: '…', component: AsyncComponent }]
// This runs before Vue renders, so items defined in wp_add_inline_script (before
// admin.js) are available immediately.
const proPages = window.ertaAdminProPages ?? [];
const allNavItems = [...coreNavItems, ...proPages.filter(p => !coreNavItems.some(c => c.page === p.page))];

// ── Page component map ──────────────────────────────────────────────────────
// Lazy-load each page component.
const pages = {
  'erta-dashboard':     defineAsyncComponent(() => import('./pages/DashboardPage.vue')),
  'erta-appointments':  defineAsyncComponent(() => import('./pages/AppointmentsPage.vue')),
  'erta-departments':   defineAsyncComponent(() => import('./pages/DepartmentsPage.vue')),
  'erta-providers':     defineAsyncComponent(() => import('./pages/ProvidersPage.vue')),
  'erta-forms':         defineAsyncComponent(() => import('./pages/FormsPage.vue')),
  'erta-working-hours': defineAsyncComponent(() => import('./pages/WorkingHoursPage.vue')),
  'erta-notifications': defineAsyncComponent(() => import('./pages/NotificationsPage.vue')),
  'erta-reports':       defineAsyncComponent(() => import('./pages/ReportsPage.vue')),
  'erta-settings':      defineAsyncComponent(() => import('./pages/SettingsPage.vue')),
  'erta-payments':      defineAsyncComponent(() => import('./pages/PaymentsPage.vue')),
  'erta-license':       defineAsyncComponent(() => import('../pages/LicensePage.vue')),
};

// Pro komponentlerini merge et.
for (const p of proPages) {
  if (p.component) {
    pages[p.page] = markRaw(p.component);
  }
}

const currentComponent = computed(() => pages[currentPage.value] ?? pages['erta-dashboard']);

function navigate(page) {
  // Pro gate: redirect to settings with upgrade notice.
  const item = allNavItems.find(n => n.page === page);
  if (item?.pro && !isPro) {
    currentPage.value = 'erta-settings';
    return;
  }
  currentPage.value = page;
  // Update URL without page reload (WP admin context).
  const url = new URL(window.location.href);
  url.searchParams.set('page', page);
  history.replaceState({}, '', url.toString());
}
</script>