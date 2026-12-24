<!-- WorkingHoursPage.vue — Working hours, breaks, special days -->
<template>
  <div class="erta-page">
    <div class="erta-page-header">
      <h1 class="erta-page-title">{{ t('workingHours') }}</h1>
      <button
        class="erta-btn erta-btn--primary"
        :disabled="saving"
        @click="save"
      >
        <span v-if="saving" class="erta-spinner erta-spinner--sm"></span>
        {{ t('save') }}
      </button>
    </div>

    <div v-if="saved"  class="erta-alert erta-alert--success">{{ t('saved') }}</div>
    <div v-if="error"  class="erta-alert erta-alert--error">{{ error }}</div>

    <div v-if="loading" class="erta-loading"><span class="erta-spinner"></span></div>
    <template v-else>

      <!-- ── Tabs ──────────────────────────────────────────────────────── -->
      <div class="erta-admin-tabs">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          class="erta-admin-tab"
          :class="{ 'erta-admin-tab--active': activeTab === tab.key }"
          @click="activeTab = tab.key"
        >{{ tab.label }}</button>
      </div>

      <!-- ── Working Hours ─────────────────────────────────────────────── -->
      <div v-show="activeTab === 'hours'" class="erta-wh-section">
        <p class="erta-section-hint">{{ t('workingHoursHint') }}</p>
        <div class="erta-hours-grid">
          <div
            v-for="day in workingHours"
            :key="day.day_of_week"
            class="erta-hours-row"
          >
            <div class="erta-hours-day">
              <label class="erta-toggle erta-toggle--sm">
                <input type="checkbox" v-model="day.is_open" />
                <span class="erta-toggle__slider"></span>
              </label>
              <span class="erta-hours-day__label" :class="{ 'erta-hours-day__label--closed': !day.is_open }">
                {{ dayName(day.day_of_week) }}
              </span>
            </div>
            <template v-if="day.is_open">
              <input
                type="time"
                class="erta-input erta-input--time"
                v-model="day.open_time"
              />
              <span class="erta-hours-sep">—</span>
              <input
                type="time"
                class="erta-input erta-input--time"
                v-model="day.close_time"
              />
            </template>
            <span v-else class="erta-hours-closed">{{ t('closed') }}</span>
          </div>
        </div>
      </div>

      <!-- ── Breaks ────────────────────────────────────────────────────── -->
      <div v-show="activeTab === 'breaks'" class="erta-wh-section">
        <p class="erta-section-hint">{{ t('breaksHint') }}</p>

        <div class="erta-break-list">
          <div
            v-for="(brk, idx) in breaks"
            :key="idx"
            class="erta-break-card"
          >
            <div class="erta-break-card__header">
              <input
                class="erta-input"
                v-model="brk.name"
                :placeholder="t('breakName')"
                style="flex:1"
              />
              <button
                class="erta-icon-btn erta-icon-btn--danger"
                @click="breaks.splice(idx, 1)"
              >✕</button>
            </div>
            <div class="erta-break-card__row">
              <label class="erta-fe-label">{{ t('day') }}</label>
              <select class="erta-input erta-input--narrow" v-model="brk.day_of_week">
                <option :value="null">{{ t('everyDay') }}</option>
                <option v-for="d in 7" :key="d" :value="d">{{ dayName(d) }}</option>
              </select>
              <label class="erta-fe-label" style="margin-left:12px">{{ t('time') }}</label>
              <input type="time" class="erta-input erta-input--time" v-model="brk.start_time" />
              <span class="erta-hours-sep">—</span>
              <input type="time" class="erta-input erta-input--time" v-model="brk.end_time" />
            </div>
          </div>

          <div v-if="!breaks.length" class="erta-empty-hint">{{ t('noBreaks') }}</div>
        </div>

        <button class="erta-btn erta-btn--ghost" style="margin-top:14px" @click="addBreak">
          + {{ t('addBreak') }}
        </button>
      </div>

      <!-- ── Special Days ──────────────────────────────────────────────── -->
      <div v-show="activeTab === 'special'" class="erta-wh-section">
        <p class="erta-section-hint">{{ t('specialDaysHint') }}</p>

        <div class="erta-special-list">
          <div
            v-for="(sd, idx) in specialDays"
            :key="idx"
            class="erta-special-card"
          >
            <div class="erta-special-card__row">
              <DateField
                v-model="sd.date"
                :mode="dateInputFormatMode"
                :locale="adminLocale"
                input-class="erta-input erta-input--date"
              />
              <input
                class="erta-input"
                v-model="sd.name"
                :placeholder="t('specialDayName')"
                style="flex:1"
              />
              <label class="erta-check-label">
                <input type="checkbox" v-model="sd.is_closed" />
                {{ t('closed') }}
              </label>
              <button class="erta-icon-btn erta-icon-btn--danger" @click="specialDays.splice(idx,1)">✕</button>
            </div>
            <div v-if="!sd.is_closed" class="erta-special-card__hours">
              <label class="erta-fe-label">{{ t('customHours') }}</label>
              <input type="time" class="erta-input erta-input--time" v-model="sd.custom_open_time"  />
              <span class="erta-hours-sep">—</span>
              <input type="time" class="erta-input erta-input--time" v-model="sd.custom_close_time" />
            </div>
          </div>

          <div v-if="!specialDays.length" class="erta-empty-hint">{{ t('noSpecialDays') }}</div>
        </div>

        <button class="erta-btn erta-btn--ghost" style="margin-top:14px" @click="addSpecialDay">
          + {{ t('addSpecialDay') }}
        </button>
      </div>

    </template>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useAdminApi } from '../../composables/useAdminApi.js';
import DateField from '../common/DateField.vue';
import { localIsoDate } from '../../../shared/localDate.js';

const api = useAdminApi();
const t   = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const dateInputFormatMode = window.ertaAdminData?.dateInputFormatMode || 'auto';
const adminLocale = window.ertaAdminData?.locale || 'en-US';
// ── State ──────────────────────────────────────────────────────────────────
const loading    = ref(true);
const saving     = ref(false);
const saved      = ref(false);
const error      = ref(null);
const activeTab  = ref('hours');

const workingHours = ref([]);
const breaks       = ref([]);
const specialDays  = ref([]);

const tabs = [
  { key: 'hours',   label: t('workingHours') },
  { key: 'breaks',  label: t('breaks') },
  { key: 'special', label: t('specialDays') },
];

// ── Day names (ISO: 1=Mon … 7=Sun) in the admin language; 2024-01-01 was a Monday ──
const weekday = new Intl.DateTimeFormat(adminLocale.replace('_', '-'), { weekday: 'long' });
const dayName = (n) => weekday.format(new Date(2024, 0, Number(n)));

// ── Load ───────────────────────────────────────────────────────────────────
onMounted(load);

async function load() {
  loading.value = true;
  error.value   = null;

  const [hoursRes, breaksRes, specialRes] = await Promise.all([
    api.getWorkingHours(),
    api.getBreaks(),
    api.getSpecialDays(),
  ]);

  const failed = [hoursRes, breaksRes, specialRes].find((r) => r.error);
  if (failed) error.value = failed.error;

  workingHours.value = hoursRes.data?.length ? hoursRes.data : buildDefaultHours();
  breaks.value       = breaksRes.data ?? [];
  specialDays.value  = specialRes.data ?? [];
  loading.value      = false;
}

// ── Save ───────────────────────────────────────────────────────────────────
async function save() {
  saving.value = true;
  saved.value  = false;
  error.value  = null;

  const results = await Promise.all([
    api.saveWorkingHours(workingHours.value),
    api.saveBreaks(breaks.value),
    api.saveSpecialDays(specialDays.value),
  ]);

  saving.value = false;
  const err = results.find(r => r.error);
  if (err) { error.value = err.error; return; }

  saved.value = true;
  setTimeout(() => { saved.value = false; }, 3000);
}

// ── Add helpers ────────────────────────────────────────────────────────────
function addBreak() {
  breaks.value.push({
    name:        t('newBreak'),
    day_of_week: null,
    start_time:  '12:00',
    end_time:    '13:00',
  });
}

function addSpecialDay() {
  specialDays.value.push({
    date:              localIsoDate(),
    name:              '',
    is_closed:         true,
    custom_open_time:  '09:00',
    custom_close_time: '17:00',
  });
}

// ── Default working hours (Mon–Fri 09:00–17:00) ────────────────────────────
function buildDefaultHours() {
  return Array.from({ length: 7 }, (_, i) => ({
    day_of_week:  i + 1,
    is_open:      i < 5,   // Mon-Fri: true, Sat-Sun: false
    open_time:    '09:00',
    close_time:   '17:00',
  }));
}
</script>
