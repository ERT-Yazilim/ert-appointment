<!--
  Restricted panel shell for users with the erta_provider capability set.
  The REST API scopes data to the staff member linked to the current user.
  The menu entry that opens this panel is provided by an add-on; extra
  panel screens can be registered via window.ertaAdminExtensions.staffPages.
-->
<template>
  <div class="erta-admin-wrap">
    <nav class="erta-sidebar">
      <div class="erta-sidebar__brand">📅 {{ t('myPanel') }}</div>
      <ul class="erta-nav">
        <li v-for="item in navItems" :key="item.page">
          <button class="erta-nav__item" :class="{ 'erta-nav__item--active': current.page === item.page }" @click="currentPage = item.page">
            <span class="erta-nav__icon">{{ item.icon }}</span>{{ item.label }}
          </button>
        </li>
      </ul>
    </nav>
    <main class="erta-admin-content">
      <ExtensionHost
        v-if="current.extension"
        :key="'ext-' + current.page"
        :extension="current.extension"
        :context="extensionCtx"
      />
      <component v-else :is="current.component" :key="current.page" />
    </main>
  </div>
</template>

<script setup>
import { ref, computed, defineAsyncComponent } from 'vue';
import ExtensionHost from './common/ExtensionHost.vue';
import { useExtensions } from '../composables/useExtensions.js';

const props = defineProps({ page: String, userId: Number });
const t = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const currentPage = ref(props.page ?? 'erta-provider-dashboard');
const extensions = useExtensions();

const corePages = [
  { page: 'erta-provider-dashboard', order: 10, icon: '📊', label: t('dashboard'),            component: defineAsyncComponent(() => import('./pages/DashboardPage.vue')) },
  { page: 'erta-provider-upcoming',  order: 20, icon: '📋', label: t('upcomingAppointments'), component: defineAsyncComponent(() => import('./pages/AppointmentsPage.vue')) },
];

const navItems = computed(() => {
  const coreSlugs = new Set(corePages.map((p) => p.page));
  const ext = (extensions.value.staffPages ?? [])
    .filter((e) => !coreSlugs.has(e.page))
    .map((e) => ({ page: e.page, order: e.order ?? 100, icon: e.icon ?? '🧩', label: e.label ?? e.page, extension: e }));
  const core = extensions.value.staffPanel?.hideCorePages && ext.length ? [] : corePages;
  return [...core, ...ext].sort((a, b) => a.order - b.order);
});

const current = computed(() =>
  navItems.value.find((n) => n.page === currentPage.value) ?? navItems.value[0] ?? corePages[0]
);
const extensionCtx = computed(() => ({ userId: props.userId }));
</script>
