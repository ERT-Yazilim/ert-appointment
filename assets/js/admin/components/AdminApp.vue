<template>
  <div class="erta-admin-wrap">

    <!-- Sidebar nav -->
    <nav class="erta-sidebar">
      <div class="erta-sidebar__brand">📅 ERT Appointment</div>
      <ul class="erta-nav">
        <li v-for="item in navItems" :key="item.page">
          <button
            class="erta-nav__item"
            :class="{ 'erta-nav__item--active': currentPage === item.page }"
            @click="navigate(item.page)"
          >
            <span class="erta-nav__icon">{{ item.icon }}</span>
            {{ item.label }}
            <span v-if="item.upsell" class="erta-pro-badge">PRO</span>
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
      <ExtensionHost
        v-if="current.extension"
        :key="'ext-' + current.page"
        :extension="current.extension"
        :context="extensionCtx"
      />
      <ProUpsellPage
        v-else-if="current.upsell"
        :key="'upsell-' + current.page"
        :variant="current.upsell"
      />
      <component
        v-else
        :is="current.component"
        :key="current.page"
      />
    </main>
  </div>
</template>

<script setup>
import { ref, computed, defineAsyncComponent } from 'vue';
import ExtensionHost from './common/ExtensionHost.vue';
import ProUpsellPage from './pages/ProUpsellPage.vue';
import { useExtensions } from '../composables/useExtensions.js';

const props = defineProps({ page: { type: String, default: 'erta-dashboard' } });

const isPro       = Boolean(window.ertaAdminData?.isPro);
const buyProUrl   = window.ertaAdminData?.buyProUrl ?? '';
const t           = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const currentPage = ref(props.page);
const extensions  = useExtensions();

// ── Core pages (always available) ──────────────────────────────────────────
const corePages = [
  { page: 'erta-dashboard',     order: 10,  icon: '📊', label: t('dashboard'),     component: defineAsyncComponent(() => import('./pages/DashboardPage.vue')) },
  { page: 'erta-appointments',  order: 20,  icon: '📋', label: t('appointments'),  component: defineAsyncComponent(() => import('./pages/AppointmentsPage.vue')) },
  { page: 'erta-providers',     order: 40,  icon: '👤', label: t('providers'),     component: defineAsyncComponent(() => import('./pages/ProvidersPage.vue')) },
  { page: 'erta-forms',         order: 50,  icon: '📝', label: t('forms'),         component: defineAsyncComponent(() => import('./pages/FormsPage.vue')) },
  { page: 'erta-working-hours', order: 60,  icon: '🕐', label: t('workingHours'),  component: defineAsyncComponent(() => import('./pages/WorkingHoursPage.vue')) },
  { page: 'erta-notifications', order: 70,  icon: '🔔', label: t('notifications'), component: defineAsyncComponent(() => import('./pages/NotificationsPage.vue')) },
  { page: 'erta-settings',      order: 100, icon: '⚙️', label: t('settings'),      component: defineAsyncComponent(() => import('./pages/SettingsPage.vue')) },
];

// ── Upsell placeholders (static previews; replaced when an add-on provides the page)
const upsellPages = [
  { page: 'erta-departments', order: 30, icon: '🏢', label: t('departments'), upsell: 'departments' },
  { page: 'erta-reports',     order: 80, icon: '📈', label: t('reports'),     upsell: 'reports' },
  { page: 'erta-payments',    order: 90, icon: '💳', label: t('payments'),    upsell: 'payments' },
];

const navItems = computed(() => {
  const extPages = extensions.value.pages.map((ext) => ({
    page: ext.page,
    order: ext.order ?? 100,
    icon: ext.icon ?? '🧩',
    label: ext.label ?? ext.page,
    extension: ext,
  }));
  const taken = new Set([...corePages, ...extPages].map((p) => p.page));
  const placeholders = isPro ? [] : upsellPages.filter((p) => !taken.has(p.page));
  const coreSlugs = new Set(corePages.map((p) => p.page));

  return [...corePages, ...extPages.filter((p) => !coreSlugs.has(p.page)), ...placeholders]
    .sort((a, b) => a.order - b.order);
});

const current = computed(
  () => navItems.value.find((n) => n.page === currentPage.value) ?? corePages[0]
);

const extensionCtx = computed(() => ({ navigate }));

function navigate(page) {
  currentPage.value = page;
  // Update URL without page reload (WP admin context).
  const url = new URL(window.location.href);
  url.searchParams.set('page', page);
  history.replaceState({}, '', url.toString());
}
</script>
