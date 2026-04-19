<template>
  <div class="erta-admin-wrap">

    <!-- Sidebar nav -->
    <nav class="erta-sidebar">
      <div class="erta-sidebar__brand">📅 ERT Appointment</div>
      <ul class="erta-nav">
        <li v-for="item in allNavItems" :key="item.page">
          <!-- External link (e.g. License page — ayrı PHP sayfası) -->
          <a
            v-if="item.externalUrl"
            class="erta-nav__item"
            :href="item.externalUrl"
          >
            <span class="erta-nav__icon">{{ item.icon }}</span>
            {{ item.label }}
          </a>
          <!-- Internal SPA navigation -->
          <button
            v-else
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
const buyProUrl   = window.ertaAdminData?.buyProUrl ?? 'https://www.ertyazilim.com/ert-appointment-pro/#buy';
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
  ...(isPro ? [{ page: 'erta-payments', icon: '💳', label: t('payments') }] : []),
];

// ── Pro page injection ──────────────────────────────────────────────────────
// Pro add-ons inject extra nav items via:
//   window.ertaAdminProPages = [{
//     page: 'slug',
//     icon: '…',
//     label: '…',
//     component: AsyncComponent,  // SPA sayfası için
//     externalUrl: '…',           // YENİ: dış URL için (component yerine)
//   }]
const proPages    = window.ertaAdminProPages ?? [];
const allNavItems = [...coreNavItems, ...proPages.filter(p => !coreNavItems.some(c => c.page === p.page))];

// ── Page component map ──────────────────────────────────────────────────────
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
};

for (const p of proPages) {
  if (p.component && !pages[p.page]) {
    pages[p.page] = markRaw(p.component);
  }
}

const currentComponent = computed(() => pages[currentPage.value] ?? pages['erta-dashboard']);

function navigate(page) {
  const item = allNavItems.find(n => n.page === page);
  if (item?.pro && !isPro) {
    currentPage.value = 'erta-settings';
    return;
  }
  currentPage.value = page;
  const url = new URL(window.location.href);
  url.searchParams.set('page', page);
  history.replaceState({}, '', url.toString());
}
</script>
