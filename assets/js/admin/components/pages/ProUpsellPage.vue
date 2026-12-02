<!--
  ProUpsellPage.vue — static, non-functional preview of an add-on screen.

  Renders a blurred skeleton built from the plugin's own layout classes (so it
  reflows like the real admin UI on every screen size) plus an upgrade card.
  It contains no form controls, data bindings or API calls.

  Props:
    variant  — 'departments' | 'providers' | 'reports' | 'payments' | 'payment-settings' | 'integrations'
    embedded — true when rendered inside another page (e.g. a Settings tab)
-->
<template>
  <div class="erta-upsell" :class="{ 'erta-page': !embedded }">
    <div v-if="!embedded" class="erta-page-header">
      <h1 class="erta-page-title">
        {{ copy.title }} <span class="erta-pro-badge">PRO</span>
      </h1>
    </div>

    <div class="erta-upsell__stage">
      <div class="erta-upsell__preview" aria-hidden="true">
        <!-- Stat cards -->
        <div v-if="layout.stats" class="erta-stat-grid">
          <div v-for="n in layout.stats" :key="'s' + n" class="erta-stat-card">
            <div class="erta-skel erta-skel--value"></div>
            <div class="erta-skel erta-skel--label"></div>
          </div>
        </div>

        <!-- Table -->
        <div v-if="layout.table" class="erta-table-wrap erta-upsell__block">
          <table class="erta-table">
            <thead>
              <tr><th v-for="c in layout.table" :key="'h' + c"><div class="erta-skel erta-skel--th"></div></th></tr>
            </thead>
            <tbody>
              <tr v-for="r in 5" :key="'r' + r">
                <td v-for="c in layout.table" :key="'c' + r + c">
                  <div class="erta-skel" :style="{ width: cellWidth(r, c) }"></div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Settings form -->
        <div v-if="layout.form" class="erta-settings-form erta-upsell__block">
          <div v-for="n in layout.form" :key="'f' + n" class="erta-form-row">
            <div class="erta-skel erta-skel--label"></div>
            <div class="erta-skel erta-skel--input"></div>
          </div>
        </div>
      </div>

      <div class="erta-upsell__card erta-pro-upgrade-card">
        <h3>{{ t('proFeature') }}</h3>
        <p>{{ copy.desc }}</p>
        <a :href="buyProUrl" target="_blank" rel="noopener noreferrer" class="erta-btn erta-btn--primary">
          {{ t('upgradeToPro') }}
        </a>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  variant:  { type: String, default: 'reports' },
  embedded: { type: Boolean, default: false },
});

const t = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const buyProUrl = window.ertaAdminData?.buyProUrl ?? '';

const LAYOUTS = {
  departments:        { stats: 0, table: 4, form: 0 },
  providers:          { stats: 0, table: 5, form: 0 },
  reports:            { stats: 4, table: 2, form: 0 },
  payments:           { stats: 4, table: 6, form: 0 },
  'payment-settings': { stats: 0, table: 0, form: 6 },
  integrations:       { stats: 0, table: 0, form: 8 },
};

const COPY = {
  departments:        { title: 'departments',  desc: 'departmentsProOnly' },
  providers:          { title: 'providers',    desc: 'providersProDesc' },
  reports:            { title: 'reports',      desc: 'reportsProDesc' },
  payments:           { title: 'payments',     desc: 'paymentsProDesc' },
  'payment-settings': { title: 'payment',      desc: 'paymentSettingsProDesc' },
  integrations:       { title: 'integrations', desc: 'integrationsProDesc' },
};

const layout = computed(() => LAYOUTS[props.variant] ?? LAYOUTS.reports);
const copy = computed(() => {
  const c = COPY[props.variant] ?? COPY.reports;
  return { title: t(c.title), desc: t(c.desc) };
});

// Deterministic pseudo-random widths so the skeleton looks natural.
function cellWidth(row, col) {
  return 40 + ((row * 37 + col * 23) % 50) + '%';
}
</script>
