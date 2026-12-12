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
          </button>
        </li>
        <li v-if="showUpgradeLink">
          <a
            class="erta-nav__item"
            :href="buyProUrl"
            target="_blank"
            rel="noopener noreferrer"
          >
            <span class="erta-nav__icon">🚀</span>
            {{ t('buyPro') }}
            <span class="erta-upgrade-badge">PRO</span>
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
import { useExtensions } from '../composables/useExtensions.js';

const props = defineProps({ page: { type: String, default: 'erta-dashboard' } });

const showUpgradeLink = window.ertaAdminData?.showUpgradeLink !== false;
const buyProUrl   = window.ertaAdminData?.buyProUrl ?? '';
const t           = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const currentPage = ref(props.page);
const extensions  = useExtensions();

// ── Core pages (always available) ──────────────────────────────────────────
const corePages = [
  { page: 'erta-dashboard',     order: 10,  icon: '📊', label: t('dashboard'),     component: defineAsyncComponent(() => import('./pages/DashboardPage.vue')) },
  { page: 'erta-appointments',  order: 20,  icon: '📋', label: t('appointments'),  component: defineAsyncComponent(() => import('./pages/AppointmentsPage.vue')) },
  { page: 'erta-forms',         order: 50,  icon: '📝', label: t('forms'),         component: defineAsyncComponent(() => import('./pages/FormsPage.vue')) },
  { page: 'erta-working-hours', order: 60,  icon: '🕐', label: t('workingHours'),  component: defineAsyncComponent(() => import('./pages/WorkingHoursPage.vue')) },
  { page: 'erta-notifications', order: 70,  icon: '🔔', label: t('notifications'), component: defineAsyncComponent(() => import('./pages/NotificationsPage.vue')) },
  { page: 'erta-settings',      order: 100, icon: '⚙️', label: t('settings'),      component: defineAsyncComponent(() => import('./pages/SettingsPage.vue')) },
];

const navItems = computed(() => {
  const extPages = extensions.value.pages.map((ext) => ({
    page: ext.page,
    order: ext.order ?? 100,
    icon: ext.icon ?? '🧩',
    label: ext.label ?? ext.page,
    extension: ext,
  }));
  const coreSlugs = new Set(corePages.map((p) => p.page));

  return [...corePages, ...extPages.filter((p) => !coreSlugs.has(p.page))]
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
