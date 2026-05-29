<!-- SearchWidget.vue
     Randevu arama widget'ı.
     Form enable_search=true olduğunda BookingApp.vue tarafından booking adımlarından
     önce gösterilir. Müşteri departman/sağlayıcı/tarih filtresi uygulayarak müsait
     slotları görebilir; bir slotu seçince normal booking akışı başlar.
-->
<template>
  <div class="erta-search-widget">
    <div class="erta-search-header">
      <h3 class="erta-search-title">{{ t('searchWidget') }}</h3>
      <button
        v-if="!alwaysOpen"
        class="erta-btn erta-btn--ghost erta-btn--sm"
        @click="$emit('close')"
      >✕</button>
    </div>

    <!-- Filters -->
    <div class="erta-search-filters">

      <!-- Department filter (only if departments loaded) -->
      <div v-if="hasDepartments" class="erta-search-filter-row">
        <label class="erta-search-label">{{ deptLabel }}</label>
        <select class="erta-input erta-input--compact" v-model="filterDeptId" @change="onDeptChange">
          <option :value="null">{{ t('anyDepartment') }}</option>
          <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
        </select>
      </div>

      <!-- Provider filter (only in provider-capable modes) -->
      <div v-if="hasProviders" class="erta-search-filter-row">
        <label class="erta-search-label">{{ providerLabel }}</label>
        <select class="erta-input erta-input--compact" v-model="filterProviderId" @change="onProviderChange">
          <option :value="null">{{ t('anyProvider') }}</option>
          <option v-for="p in filteredProviders" :key="p.id" :value="p.id">{{ p.name }}</option>
        </select>
      </div>

      <!-- Date filter -->
      <div class="erta-search-filter-row">
        <label class="erta-search-label">{{ t('date') }}</label>
        <input
          class="erta-input erta-input--compact"
          type="date"
          :lang="dateInputLang"
          v-model="filterDate"
          :min="todayStr"
          @change="loadSlots"
        />
      </div>

      <button
        class="erta-btn erta-btn--primary erta-btn--sm"
        :disabled="!filterDate || loading"
        @click="loadSlots"
      >
        <span v-if="loading" class="erta-spinner erta-spinner--sm"></span>
        {{ t('searchFilter') }}
      </button>
    </div>

    <!-- Results -->
    <div v-if="searched" class="erta-search-results">
      <div class="erta-search-results-title">{{ t('searchResults') }}</div>

      <div v-if="loading" class="erta-loading">
        <span class="erta-spinner"></span>
      </div>

      <div v-else-if="resultSlots.length === 0" class="erta-search-empty">
        {{ t('searchNoResults') }}
      </div>

      <div v-else class="erta-search-slots">
        <button
          v-for="slot in resultSlots"
          :key="slot.time + '-' + slot.provider_id"
          class="erta-search-slot"
          @click="selectSlot(slot)"
        >
          <span class="erta-search-slot__time">{{ slot.time }}</span>
          <span v-if="slot.provider_name" class="erta-search-slot__provider">{{ slot.provider_name }}</span>
          <span v-if="slot.department_name" class="erta-search-slot__dept">{{ slot.department_name }}</span>
        </button>
      </div>
    </div>

    <p v-else class="erta-search-hint">
      {{ t('searchSelectDate') }}
    </p>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useApi } from '../composables/useApi.js';

const props = defineProps({
  // Store values from parent
  departments: { type: Array, default: () => [] },
  providers:   { type: Array, default: () => [] },
  bookingMode: { type: String, default: 'general' },
  formLabels:  { type: Object, default: () => ({}) },
  // Whether to show a close button (false = embedded, true = can be dismissed)
  alwaysOpen:  { type: Boolean, default: true },
});

const emit = defineEmits([
  // Emitted when a slot is selected — parent advances booking flow to that slot
  'slot-selected',
  'close',
]);

const api     = useApi();
const t       = (k) => window.ertaData?.i18n?.[k] ?? k;
const dateInputLang = window.ertaData?.dateInputLang || window.ertaData?.locale || undefined;

const filterDeptId     = ref(null);
const filterProviderId = ref(null);
const filterDate       = ref('');
const loading          = ref(false);
const searched         = ref(false);
const resultSlots      = ref([]);

// Today formatted as YYYY-MM-DD
const todayStr = new Date().toISOString().slice(0, 10);

const hasDepartments = computed(() =>
  props.departments.length > 0 &&
  (props.bookingMode === 'department_with_provider' || props.bookingMode === 'department_no_provider')
);

const hasProviders = computed(() =>
  props.providers.length > 0 &&
  (props.bookingMode === 'department_with_provider' || props.bookingMode === 'provider_only')
);

// Providers filtered by selected department
const filteredProviders = computed(() => {
  if (!filterDeptId.value) return props.providers;
  return props.providers.filter(p => p.department_id === filterDeptId.value);
});

const deptLabel     = computed(() => props.formLabels?.department_label || t('selectDepartment'));
const providerLabel = computed(() => props.formLabels?.provider_label   || t('selectProvider'));

function onDeptChange() {
  // Reset provider when department changes
  filterProviderId.value = null;
  resultSlots.value = [];
  searched.value = false;
}

function onProviderChange() {
  resultSlots.value = [];
  searched.value = false;
}

async function loadSlots() {
  if (!filterDate.value) return;

  loading.value  = true;
  searched.value = true;
  resultSlots.value = [];

  try {
    // Determine which providers to query
    let providerIds = [];

    if (filterProviderId.value) {
      // Specific provider selected
      providerIds = [filterProviderId.value];
    } else if (filterDeptId.value) {
      // Department selected — query all providers in that dept
      const deptProviders = props.providers.filter(p => p.department_id === filterDeptId.value);
      providerIds = deptProviders.map(p => p.id);
    } else {
      // No filter — query all providers
      providerIds = props.providers.map(p => p.id);
    }

    if (providerIds.length === 0) {
      // general/no-provider mode: use provider 0 (backend returns global slots)
      // or skip if truly no providers
      loading.value = false;
      return;
    }

    // Query all providers in parallel
    const results = await Promise.all(
      providerIds.map(id =>
        api.getSlots(id, filterDate.value).then(res => ({ providerId: id, ...res }))
      )
    );

    // Merge slots — deduplicate by time, keep first available
    const byTime = new Map();
    for (const result of results) {
      if (result.error) continue;
      const provider = props.providers.find(p => p.id === result.providerId);
      const dept = provider?.department_id
        ? props.departments.find(d => d.id === provider.department_id)
        : null;

      for (const slot of (result.data?.slots ?? [])) {
        if (!slot.available) continue;
        if (!byTime.has(slot.time)) {
          byTime.set(slot.time, {
            ...slot,
            provider_id:      result.providerId,
            provider_name:    hasProviders.value ? (provider?.name ?? '') : '',
            department_name:  hasDepartments.value ? (dept?.name ?? '') : '',
          });
        }
      }
    }

    resultSlots.value = Array.from(byTime.values())
      .sort((a, b) => a.time.localeCompare(b.time));

  } finally {
    loading.value = false;
  }
}

function selectSlot(slot) {
  // Emit slot selection with context so parent can jump directly to form step
  emit('slot-selected', {
    date:        filterDate.value,
    slot,
    departmentId: filterDeptId.value,
    providerId:   slot.provider_id,
  });
}
</script>

<style scoped>
.erta-search-widget {
  background: var(--erta-panel-bg, #fff);
  border: 1px solid var(--erta-border, #e5e7eb);
  border-radius: 8px;
  padding: 20px;
  margin-bottom: 20px;
}
.erta-search-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 16px;
}
.erta-search-title {
  font-size: 1rem;
  font-weight: 600;
  margin: 0;
}
.erta-search-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: flex-end;
  margin-bottom: 16px;
}
.erta-search-filter-row {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 160px;
}
.erta-search-label {
  font-size: 0.8rem;
  font-weight: 500;
  color: var(--erta-text2, #6b7280);
}
.erta-input--compact {
  padding: 6px 10px;
  font-size: 0.875rem;
}
.erta-search-results-title {
  font-size: 0.875rem;
  font-weight: 600;
  margin-bottom: 10px;
  color: var(--erta-text2, #6b7280);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.erta-search-slots {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.erta-search-slot {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 8px 14px;
  border: 1px solid var(--erta-border, #e5e7eb);
  border-radius: 6px;
  background: var(--erta-bg2, #f9fafb);
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s;
  font-family: inherit;
  min-width: 72px;
}
.erta-search-slot:hover {
  border-color: var(--erta-primary, #2563eb);
  background: rgba(37, 99, 235, 0.05);
}
.erta-search-slot__time {
  font-weight: 600;
  font-size: 0.9rem;
}
.erta-search-slot__provider,
.erta-search-slot__dept {
  font-size: 0.75rem;
  color: var(--erta-text2, #6b7280);
  margin-top: 2px;
}
.erta-search-empty {
  font-size: 0.875rem;
  color: var(--erta-text2, #6b7280);
  padding: 12px 0;
}
.erta-search-hint {
  font-size: 0.875rem;
  color: var(--erta-text3, #9ca3af);
  margin: 0;
}
.erta-spinner--sm {
  width: 14px;
  height: 14px;
  margin-right: 6px;
}
</style>
