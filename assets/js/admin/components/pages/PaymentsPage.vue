<!-- PaymentsPage.vue -->
<!--
  Ödeme geçmişi sayfası.
  Pro eklentisi aktifken erta-payments slug'ına yönlenilince bu bileşen yüklenir.
  Raporlar /erta/v1/admin/reports endpoint'inden değil, /erta/v1/admin/payments
  endpoint'inden gelmesi gerekir — bu endpoint Pro'nun ilerideki sürümünde eklenebilir.
  Şimdilik mevcut raporlama verilerini kullanır.
-->
<template>
  <div class="erta-page">
    <div class="erta-page-header">
      <h1 class="erta-page-title">
        {{ t('payments') }}
        <span v-if="!isPro" class="erta-pro-badge">PRO</span>
      </h1>
      <div v-if="isPro" class="erta-page-actions">
        <DateField
          v-model="from"
          :mode="dateInputFormatMode"
          :locale="adminLocale"
          input-class="erta-input"
          @change="load"
        />
        <span class="erta-date-sep">—</span>
        <DateField
          v-model="to"
          :mode="dateInputFormatMode"
          :locale="adminLocale"
          input-class="erta-input"
          @change="load"
        />
      </div>
    </div>

    <div v-if="!isPro" class="erta-pro-upgrade-card">
      <h3>{{ t('proFeature') }}</h3>
      <p>{{ t('paymentsProDesc') }}</p>
      <a href="https://www.ertyazilim.com/magaza/appointment-booking-pro" target="_blank" class="erta-btn erta-btn--primary">{{ t('upgradeToPro') }}</a>
    </div>

    <template v-else>
    <div v-if="error" class="erta-alert erta-alert--error">{{ error }}</div>
    <div v-if="loading" class="erta-loading"><span class="erta-spinner"></span></div>

    <template v-else>
      <!-- Summary cards -->
      <div class="erta-stat-grid">
        <div class="erta-stat-card">
          <div class="erta-stat-card__value">{{ summary.paidCount ?? 0 }}</div>
          <div class="erta-stat-card__label">{{ t('paidAppointments') }}</div>
        </div>
        <div class="erta-stat-card">
          <div class="erta-stat-card__value">{{ formatAmount(summary.revenue ?? 0) }}</div>
          <div class="erta-stat-card__label">{{ t('revenue') }}</div>
        </div>
        <div class="erta-stat-card">
          <div class="erta-stat-card__value">{{ summary.refundedCount ?? 0 }}</div>
          <div class="erta-stat-card__label">{{ t('refunded') }}</div>
        </div>
        <div class="erta-stat-card">
          <div class="erta-stat-card__value">{{ formatAmount(summary.refundedAmount ?? 0) }}</div>
          <div class="erta-stat-card__label">{{ t('refundedAmount') }}</div>
        </div>
      </div>

      <!-- Payment list -->
      <div class="erta-table-wrap" style="margin-top: 24px;">
        <table class="erta-table">
          <thead>
            <tr>
              <th>#</th>
              <th>{{ t('customer') }}</th>
              <th>{{ t('date') }}</th>
              <th>{{ t('amount') }}</th>
              <th>{{ t('gateway') }}</th>
              <th>{{ t('paymentStatus') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!items.length">
              <td colspan="6" class="erta-empty-cell">{{ t('noPayments') }}</td>
            </tr>
            <tr v-for="item in items" :key="item.id">
              <td>#{{ item.id }}</td>
              <td>{{ item.customer_name }}</td>
              <td>{{ formatDate(item.start_datetime) }}</td>
              <td>{{ formatAmount(item.payment_amount) }}</td>
              <td>{{ item.payment_gateway ?? '—' }}</td>
              <td>
                <span
                  class="erta-badge"
                  :class="badgeClass(item.payment_status)"
                >{{ item.payment_status }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="erta-pagination">
        <button class="erta-btn erta-btn--ghost erta-btn--sm" :disabled="page <= 1" @click="page--; load()">
          ← {{ t('prev') }}
        </button>
        <span>{{ t('page') }} {{ page }} / {{ totalPages }}</span>
        <button class="erta-btn erta-btn--ghost erta-btn--sm" :disabled="page >= totalPages" @click="page++; load()">
          {{ t('next') }} →
        </button>
      </div>
    </template>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useAdminApi } from '../../composables/useAdminApi.js';
import DateField from '../common/DateField.vue';

const api     = useAdminApi();
const t       = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const isPro   = window.ertaAdminData?.isPro ?? false;
const dateInputFormatMode = window.ertaAdminData?.dateInputFormatMode || 'auto';
const adminLocale = window.ertaAdminData?.locale || 'en-US';
const fmt     = window.ertaAdminData?.dateFormat ?? 'Y-m-d';
const currency = window.ertaAdminData?.currency ?? 'TRY';

const loading  = ref(true);
const error    = ref('');
const items    = ref([]);
const summary  = ref({});
const page     = ref(1);
const perPage  = 25;
const total    = ref(0);
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)));

// Default: current month
const now  = new Date();
const from = ref(`${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`);
const to   = ref(now.toISOString().slice(0, 10));

onMounted(() => { if (isPro) load(); });

async function load() {
  loading.value = true;
  error.value   = '';

  // Use the reports endpoint for summary + the appointments list for detail.
  const [repRes, listRes] = await Promise.all([
    api.getReports({ from: from.value, to: to.value }),
    api.listAppointments({
      from:           from.value,
      to:             to.value,
      payment_status: 'paid,refunded',
      page:           page.value,
      per_page:       perPage,
    }),
  ]);

  if (repRes.error) { error.value = repRes.error; }
  else {
    const r = repRes.data ?? {};
    summary.value = {
      paidCount:     r.paid_count    ?? r.by_status?.confirmed ?? 0,
      revenue:       r.revenue       ?? 0,
      refundedCount: r.refunded_count ?? 0,
      refundedAmount: r.refunded_amount ?? 0,
    };
  }

  if (listRes.error) { error.value = listRes.error; }
  else {
    items.value = (listRes.data?.items ?? []).filter(
      a => a.payment_status === 'paid' || a.payment_status === 'refunded'
    );
    total.value = listRes.data?.total ?? items.value.length;
  }

  loading.value = false;
}

function formatDate(dt) {
  if (!dt) return '—';
  try { return new Date(dt).toLocaleDateString(); }
  catch { return dt; }
}

function formatAmount(amount) {
  if (!amount) return '—';
  return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(amount);
}

function badgeClass(status) {
  if (status === 'paid')     return 'erta-badge--active';
  if (status === 'refunded') return 'erta-badge--inactive';
  return '';
}
</script>
