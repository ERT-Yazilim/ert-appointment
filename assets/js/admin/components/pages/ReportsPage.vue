<!-- ReportsPage.vue (Pro) -->
<template>
  <div class="erta-page">
    <div class="erta-page-header">
      <h1 class="erta-page-title">{{ t('reports') }} <span v-if="!isPro" class="erta-pro-badge">PRO</span></h1>
    </div>
    <div v-if="!isPro" class="erta-pro-upgrade-card">
      <h3>{{ t('proFeature') }}</h3>
      <p>{{ t('reportsProDesc') }}</p>
      <a href="https://www.ertyazilim.com/magaza/appointment-booking-pro" target="_blank" class="erta-btn erta-btn--primary">{{ t('upgradeToPro') }}</a>
    </div>
    <template v-else>
      <div style="display:flex;gap:12px;margin-bottom:20px;align-items:center">
        <DateField v-model="from" :mode="dateInputFormatMode" :locale="adminLocale" input-class="erta-input" />
        <span>—</span>
        <DateField v-model="to" :mode="dateInputFormatMode" :locale="adminLocale" input-class="erta-input" />
        <button class="erta-btn erta-btn--primary" @click="load">{{ t('apply') }}</button>
      </div>
      <div v-if="error" class="erta-alert erta-alert--error" style="margin-bottom:12px">{{ error }}</div>
      <div v-if="loading" class="erta-loading"><span class="erta-spinner"></span></div>
      <template v-else-if="report">
        <div class="erta-stats-grid">
          <div class="erta-stat-card"><div class="erta-stat-card__value">{{ report.total_appointments }}</div><div class="erta-stat-card__label">{{ t('totalAppointments') }}</div></div>
          <div class="erta-stat-card"><div class="erta-stat-card__value">{{ report.total_revenue }} {{ currency }}</div><div class="erta-stat-card__label">{{ t('revenue') }}</div></div>
          <div class="erta-stat-card"><div class="erta-stat-card__value">{{ report.cancellation_rate }}%</div><div class="erta-stat-card__label">{{ t('cancellationRate') }}</div></div>
          <div class="erta-stat-card"><div class="erta-stat-card__value">{{ report.by_status?.confirmed ?? 0 }}</div><div class="erta-stat-card__label">{{ t('confirmed') }}</div></div>
        </div>
        <h3 style="margin:24px 0 12px">{{ t('topProviders') }}</h3>
        <div class="erta-table-wrap">
          <table class="erta-table">
            <thead><tr><th>{{ t('provider') }}</th><th>{{ t('appointments') }}</th></tr></thead>
            <tbody>
              <tr v-for="p in report.top_providers" :key="p.provider_id">
                <td>{{ p.name }}</td><td>{{ p.cnt }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </template>
  </div>
</template>
<script setup>
import { ref, onMounted } from 'vue';
import { useAdminApi } from '../../composables/useAdminApi.js';
import DateField from '../common/DateField.vue';
const api = useAdminApi(); const t = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const dateInputFormatMode = window.ertaAdminData?.dateInputFormatMode || 'auto';
const adminLocale = window.ertaAdminData?.locale || 'en-US';
const isPro = window.ertaAdminData?.isPro ?? false;
const currency = window.ertaAdminData?.currency ?? 'TRY';
const loading = ref(false); const report = ref(null);
const error = ref('');
const from = ref(new Date(new Date().setDate(1)).toISOString().slice(0,10));
const to   = ref(new Date().toISOString().slice(0,10));
onMounted(() => { if (isPro) load(); });
async function load() {
  error.value = '';
  loading.value = true;
  const { data, error: apiError } = await api.getReports({ from: from.value, to: to.value });
  if (apiError) {
    report.value = null;
    error.value = apiError;
  } else {
    report.value = data;
  }
  loading.value = false;
}
</script>
