
<template>
  <div class="erta-page">
    <div class="erta-page-header">
      <h1 class="erta-page-title">{{ t('settings') }}</h1>
      <button v-if="activeTab === 'general'" class="erta-btn erta-btn--primary" :disabled="saving" @click="save">
        <span v-if="saving" class="erta-spinner erta-spinner--sm"></span>
        {{ t('save') }}
      </button>
    </div>

    <div v-if="saved" class="erta-alert erta-alert--success">{{ t('settingsSaved') }}</div>
    <div v-if="error"  class="erta-alert erta-alert--error">{{ error }}</div>

    <div class="erta-scope-row">
      <label>{{ t('scope') }}</label>
      <div class="erta-scope-grid">
        <select class="erta-input" v-model="scope" @change="onScopeChanged">
          <option value="global">{{ t('global') }}</option>
          <option v-if="hasDepartments" value="department">{{ t('department') }}</option>
          <option v-if="hasProviders" value="provider">{{ t('provider') }}</option>
        </select>

        <select
          v-if="scope === 'department'"
          class="erta-input"
          v-model.number="scopeId"
          @change="onScopeIdChanged"
        >
          <option :value="0">— {{ t('selectDepartment') }} —</option>
          <option v-for="item in departments" :key="item.id" :value="item.id">
            {{ item.name }}
          </option>
        </select>

        <select
          v-if="scope === 'provider'"
          class="erta-input"
          v-model.number="scopeId"
          @change="onScopeIdChanged"
        >
          <option :value="0">— {{ t('selectProvider') }} —</option>
          <option v-for="item in providers" :key="item.id" :value="item.id">
            {{ item.name }}
          </option>
        </select>
      </div>
    </div>

    <div v-if="installation" class="erta-install-checklist-wrap">
      <button
        type="button"
        class="erta-install-checklist__toggle"
        @click="checklistOpen = !checklistOpen"
      >
        <span>
          {{ t('installationChecklist') }}
          <span class="erta-badge" :class="installation.all_ok ? 'erta-badge--confirmed' : 'erta-badge--cancelled'">
            {{ installation.all_ok ? t('ready') : t('missing') }}
          </span>
        </span>
        <span>{{ checklistOpen ? '▾' : '▸' }}</span>
      </button>

      <div v-show="checklistOpen" class="erta-install-checklist__panel">
        <div
          class="erta-alert"
          :class="installation.all_ok ? 'erta-alert--success' : 'erta-alert--error'"
        >
          {{ installation.all_ok
            ? t('installationOkMessage')
            : t('installationMissingMessage') }}
        </div>

        <div class="erta-install-checklist__actions">
          <button
            class="erta-btn erta-btn--ghost erta-btn--sm"
            :disabled="checkingInstallation || repairingInstallation"
            @click="refreshInstallationChecklist"
          >
            <span v-if="checkingInstallation" class="erta-spinner erta-spinner--sm"></span>
            {{ t('recheck') }}
          </button>

          <button
            v-if="!installation.all_ok"
            class="erta-btn erta-btn--primary erta-btn--sm"
            :disabled="repairingInstallation || checkingInstallation"
            @click="repairInstallationNow"
          >
            <span v-if="repairingInstallation" class="erta-spinner erta-spinner--sm"></span>
            {{ t('repairNow') }}
          </button>
        </div>

        <div class="erta-install-checklist">
          <div v-for="item in installation.items" :key="item.key" class="erta-install-checklist__item">
            <span>{{ item.label }}</span>
            <span class="erta-badge" :class="item.ok ? 'erta-badge--confirmed' : 'erta-badge--cancelled'">
              {{ item.ok ? 'OK' : t('missingShort') }}
            </span>
          </div>
        </div>
      </div>
    </div>

    <!-- Tabs -->
    <div class="erta-admin-tabs">
      <button v-for="tab in tabs" :key="tab.key"
        class="erta-admin-tab" :class="{ 'erta-admin-tab--active': activeTab === tab.key }"
        @click="activeTab = tab.key">
        {{ tab.label }}
        <span v-if="tab.upsell" class="erta-pro-badge">PRO</span>
      </button>
    </div>

    <div v-if="loading" class="erta-loading"><span class="erta-spinner"></span></div>

    <!-- Add-on settings tab -->
    <ExtensionHost
      v-else-if="activeTabDef?.extension"
      :key="'ext-' + activeTab"
      :extension="activeTabDef.extension"
      :context="extensionCtx"
    />

    <!-- Static preview of add-on settings -->
    <ProUpsellPage
      v-else-if="activeTabDef?.upsell"
      :key="'upsell-' + activeTab"
      :variant="activeTabDef.upsell"
      embedded
    />

    <form
      v-else
      class="erta-settings-form"
      @submit.prevent="save"
    >

      <!-- General -->
      <template v-if="activeTab === 'general'">
        <div class="erta-form-row">
          <label>{{ t('slotDuration') }}</label>
          <div>
            <select class="erta-input" v-model.number="form.slot_duration_minutes">
              <option v-for="m in [15, 30, 45, 60, 90, 120]" :key="m" :value="m">{{ t('minutesShort').replace('%d', m) }}</option>
            </select>
          </div>
        </div>
        <div class="erta-form-row">
          <label>{{ t('bufferAfter') }}</label>
          <input class="erta-input" type="number" v-model.number="form.buffer_after_minutes" min="0" />
        </div>
        <div class="erta-form-row">
          <label>{{ t('arrivalBuffer') }}</label>
          <input class="erta-input" type="number" v-model.number="form.arrival_buffer" min="0" />
        </div>
        <div class="erta-form-row">
          <label>{{ t('minNotice') }}</label>
          <div>
            <input class="erta-input" type="number" v-model.number="form.min_notice_hours" min="0" />
            <p class="description">{{ t('minNoticeDesc') }}</p>
          </div>
        </div>
        <div class="erta-form-row">
          <label>{{ t('maxAdvance') }}</label>
          <input class="erta-input" type="number" v-model.number="form.max_advance_days" min="1" />
        </div>
        <div class="erta-form-row">
          <label>{{ t('autoConfirm') }}</label>
          <label class="erta-toggle">
            <input type="checkbox" v-model="form.auto_confirm" />
            <span class="erta-toggle__slider"></span>
          </label>
        </div>
        <div class="erta-form-row">
          <label>{{ t('currency') }}</label>
          <select class="erta-input" v-model="form.currency">
            <option value="TRY">{{ t('currencyTRY') }}</option>
            <option value="USD">{{ t('currencyUSD') }}</option>
            <option value="EUR">{{ t('currencyEUR') }}</option>
            <option value="GBP">{{ t('currencyGBP') }}</option>
          </select>
        </div>
        <div class="erta-form-row">
          <label>{{ t('bookingStartDate') }}</label>
          <DateField
            v-model="form.booking_start_date"
            :mode="form.date_input_format_mode || dateInputFormatMode"
            :locale="adminLocale"
            input-class="erta-input"
          />
        </div>
        <div class="erta-form-row">
          <label>{{ t('bookingEndDate') }}</label>
          <DateField
            v-model="form.booking_end_date"
            :mode="form.date_input_format_mode || dateInputFormatMode"
            :locale="adminLocale"
            input-class="erta-input"
          />
        </div>
        <div class="erta-form-row">
          <label>{{ t('dateInputFormat') }}</label>
          <select class="erta-input" v-model="form.date_input_format_mode">
            <option value="auto">{{ t('dateInputFormatAuto') }}</option>
            <option value="dmy">{{ t('dateInputFormatDmy') }}</option>
            <option value="mdy">{{ t('dateInputFormatMdy') }}</option>
            <option value="ymd">{{ t('dateInputFormatYmd') }}</option>
          </select>
          <span class="erta-form-hint">{{ t('dateInputFormatHint') }}</span>
        </div>
        <div class="erta-form-row">
          <label>{{ t('arrivalReminder') }}</label>
          <label class="erta-toggle">
            <input type="checkbox" v-model="form.show_arrival_reminder" />
            <span class="erta-toggle__slider"></span>
          </label>
        </div>
        <h3 class="erta-settings-subhead">{{ t('customerChanges') }}</h3>
        <div class="erta-form-row">
          <label>{{ t('allowCustomerCancel') }}</label>
          <label class="erta-toggle">
            <input type="checkbox" v-model="form.cancellation_allowed" />
            <span class="erta-toggle__slider"></span>
          </label>
        </div>
        <div class="erta-form-row">
          <label>{{ t('allowCustomerReschedule') }}</label>
          <label class="erta-toggle">
            <input type="checkbox" v-model="form.rescheduling_allowed" />
            <span class="erta-toggle__slider"></span>
          </label>
        </div>
        <div class="erta-form-row">
          <label>{{ t('changeDeadlineHours') }}</label>
          <div>
            <input class="erta-input" type="number" v-model.number="form.cancellation_policy_hours" min="0" />
            <p class="description">{{ t('changeDeadlineHoursDesc') }}</p>
          </div>
        </div>
        <template v-if="scope === 'global'">
          <h3 class="erta-settings-subhead">{{ t('emailSender') }}</h3>
          <div class="erta-form-row">
            <label>{{ t('emailFromName') }}</label>
            <input class="erta-input" type="text" v-model="form.email_from_name" :placeholder="siteName" />
          </div>
          <div class="erta-form-row">
            <label>{{ t('emailFromAddress') }}</label>
            <div>
              <input class="erta-input" type="email" v-model="form.email_from_address" :placeholder="siteAdminEmail" />
              <p class="description">{{ t('emailFromAddressDesc') }}</p>
            </div>
          </div>
          <div class="erta-form-row">
            <label>{{ t('adminNotificationEmail') }}</label>
            <div>
              <input class="erta-input" type="email" v-model="form.admin_email" :placeholder="siteAdminEmail" />
              <p class="description">{{ t('adminNotificationEmailDesc') }}</p>
            </div>
          </div>
        </template>
        <div v-if="scope === 'global'" class="erta-form-row">
          <label>{{ t('removeDataOnUninstall') }}</label>
          <label class="erta-toggle">
            <input type="checkbox" v-model="form.remove_data_on_uninstall" />
            <span class="erta-toggle__slider"></span>
          </label>
          <span class="erta-form-hint">{{ t('removeDataOnUninstallHint') }}</span>
        </div>
        <div class="erta-form-row">
          <label>{{ t('bookingMode') }}</label>
          <select class="erta-input" v-model="form.booking_mode">
            <option v-for="mode in bookingModes" :key="mode" :value="mode">
              {{ bookingModeLabels[mode] || mode }}
            </option>
          </select>
          <span class="erta-form-hint">{{ bookingModeHints[form.booking_mode] || '' }}</span>
        </div>
        <div class="erta-form-row">
          <label>{{ t('appointmentLocation') }}</label>
          <input class="erta-input" type="text" v-model="form.appointment_location" />
        </div>
        <div class="erta-form-row">
          <label>{{ t('bookingFormIntro') }}</label>
          <textarea class="erta-input" rows="3" v-model="form.booking_form_intro"></textarea>
        </div>
        <div class="erta-form-row">
          <label>{{ t('bookingFormIntroColor') }}</label>
          <input class="erta-input" type="color" v-model="form.booking_form_intro_color" />
        </div>
        <div class="erta-form-row">
          <label>{{ t('postBookingInstructions') }}</label>
          <textarea class="erta-input" rows="3" v-model="form.post_booking_instructions"></textarea>
        </div>
        <div class="erta-form-row">
          <label>{{ t('postBookingInstructionsColor') }}</label>
          <input class="erta-input" type="color" v-model="form.post_booking_instructions_color" />
        </div>
      </template>

    </form>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useAdminApi } from '../../composables/useAdminApi.js';
import { useExtensions } from '../../composables/useExtensions.js';
import DateField from '../common/DateField.vue';
import ExtensionHost from '../common/ExtensionHost.vue';
import ProUpsellPage from './ProUpsellPage.vue';

const api       = useAdminApi();
const t         = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const loading   = ref(true);
const saving    = ref(false);
const saved     = ref(false);
const error     = ref(null);
const installation = ref(null);
const checklistOpen = ref(false);
const checkingInstallation = ref(false);
const repairingInstallation = ref(false);
const activeTab = ref('general');
const scope = ref('global');
const scopeId = ref(0);
const departments = ref([]);
const providers = ref([]);
const isPro            = Boolean(window.ertaAdminData?.isPro);
const hasDepartments   = Boolean(window.ertaAdminData?.features?.departments);
const hasProviders = Boolean(window.ertaAdminData?.features?.providers);
const bookingModes     = window.ertaAdminData?.bookingModes ?? ['general'];
const extensions       = useExtensions();
const dateInputFormatMode = window.ertaAdminData?.dateInputFormatMode || 'auto';
const adminLocale      = window.ertaAdminData?.locale || 'en-US';
const siteName         = window.ertaAdminData?.siteName || '';
const siteAdminEmail   = window.ertaAdminData?.siteAdminEmail || '';
// Sender / notification addresses are site-wide; never stored per department or staff.
const GLOBAL_ONLY_KEYS = ['remove_data_on_uninstall', 'email_from_name', 'email_from_address', 'admin_email'];
const bookingModeHints = {
  provider_only:            t('bookingModeProviderHint'),
  general:                  t('bookingModeGeneralHint'),
  department_no_provider:   t('bookingModeDeptOnlyHint'),
  department_with_provider: t('bookingModeDeptProviderHint'),
};
const bookingModeLabels = {
  provider_only:            t('bookingModeProvider'),
  general:                  t('bookingModeGeneral'),
  department_no_provider:   t('bookingModeDeptOnly'),
  department_with_provider: t('bookingModeDeptProvider'),
};

// Settings tabs: core "general" + add-on tabs. Without add-ons, static
// previews advertise the Pro tabs.
const upsellTabs = [
  { key: 'payment',      label: t('payment'),      upsell: 'payment-settings' },
  { key: 'integrations', label: t('integrations'), upsell: 'integrations' },
];
const tabs = computed(() => {
  const ext = extensions.value.settingsTabs.map((e) => ({ key: e.key, label: e.label ?? e.key, extension: e }));
  const taken = new Set(ext.map((e) => e.key));
  const previews = isPro ? [] : upsellTabs.filter((u) => !taken.has(u.key));
  return [{ key: 'general', label: t('general') }, ...ext, ...previews];
});
const activeTabDef = computed(() => tabs.value.find((tab) => tab.key === activeTab.value));
const extensionCtx = computed(() => ({
  scope: scope.value,
  scopeId: scope.value === 'global' ? null : (scopeId.value || null),
}));

const defaultForm = {
  slot_duration_minutes: 30,
  buffer_before_minutes: 0,
  buffer_after_minutes: 0,
  min_notice_hours: 1,
  max_advance_days: 60,
  auto_confirm: false,
  currency: 'TRY',
  booking_start_date: '',
  booking_end_date: '',
  date_input_format_mode: 'auto',
  remove_data_on_uninstall: false,
  arrival_buffer: 0,
  booking_mode: 'general',
  show_arrival_reminder: false,
  appointment_location: '',
  booking_form_intro: '',
  booking_form_intro_color: '#dbeafe',
  post_booking_instructions: '',
  post_booking_instructions_color: '#f3f4f6',
  allow_general_booking: false,
  cancellation_allowed: true,
  rescheduling_allowed: true,
  cancellation_policy_hours: 0,
  email_from_name: '',
  email_from_address: '',
  admin_email: '',
};

const form = ref({ ...defaultForm });

onMounted(async () => {
  await loadScopeEntities();
  parseScopeFromUrl();
  await loadSettings();

  // Allow deep links to a specific tab (?tab=integrations), e.g. after an
  // add-on's OAuth redirect.
  const requestedTab = new URLSearchParams(window.location.search).get('tab');
  if (requestedTab && tabs.value.some((tab) => tab.key === requestedTab)) {
    activeTab.value = requestedTab;
  }

  loading.value = false;
});

async function loadSettings() {
  const currentScope = scope.value;
  const currentScopeId = currentScope === 'global' ? null : (scopeId.value || null);

  if (currentScope !== 'global' && !currentScopeId) {
    Object.assign(form.value, defaultForm);
    return;
  }

  const { data, error: err } = await api.getSettings(currentScope, currentScopeId);
  if (err) {
    error.value = err;
    return;
  }

  if (data) {
    Object.assign(form.value, defaultForm);
    Object.assign(form.value, data.settings ?? data ?? {});
    normalizeBooleanSettings();
    installation.value = data.installation ?? null;
  }
}

function normalizeBooleanSettings() {
  const booleanKeys = [
    'auto_confirm',
    'allow_general_booking',
    'show_arrival_reminder',
    'cancellation_allowed',
    'rescheduling_allowed',
  ];

  for (const key of booleanKeys) {
    const value = form.value[key];
    if (typeof value === 'boolean') continue;

    if (typeof value === 'number') {
      form.value[key] = value === 1;
      continue;
    }

    if (typeof value === 'string') {
      const normalized = value.trim().toLowerCase();
      form.value[key] = normalized === '1' || normalized === 'true' || normalized === 'yes';
      continue;
    }

    form.value[key] = Boolean(value);
  }
}

async function loadScopeEntities() {
  const [deptRes, provRes] = await Promise.all([
    hasDepartments ? api.listDepartments() : Promise.resolve({ data: [] }),
    hasProviders ? api.listProviders() : Promise.resolve({ data: [] }),
  ]);

  departments.value = deptRes.data?.items ?? deptRes.data ?? [];
  providers.value = provRes.data?.items ?? provRes.data ?? [];
}

function parseScopeFromUrl() {
  const params = new URLSearchParams(window.location.search);
  const nextScope = params.get('scope');
  const nextScopeId = Number(params.get('scope_id') || 0);

  if ((nextScope === 'department' && hasDepartments) || (nextScope === 'provider' && hasProviders) || nextScope === 'global') {
    scope.value = nextScope;
  }

  if (scope.value === 'department' || scope.value === 'provider') {
    scopeId.value = Number.isFinite(nextScopeId) ? nextScopeId : 0;
  }
}

function updateUrlForScope() {
  const url = new URL(window.location.href);
  url.searchParams.set('page', 'erta-settings');
  url.searchParams.set('scope', scope.value);

  if (scope.value === 'global') {
    url.searchParams.delete('scope_id');
  } else {
    url.searchParams.set('scope_id', String(scopeId.value || 0));
  }

  history.replaceState({}, '', url.toString());
}

async function onScopeChanged() {
  scopeId.value = 0;
  error.value = null;
  updateUrlForScope();
  Object.assign(form.value, defaultForm);
  await loadSettings();
}

async function onScopeIdChanged() {
  error.value = null;
  updateUrlForScope();
  Object.assign(form.value, defaultForm);
  await loadSettings();
}

async function refreshInstallationChecklist() {
  checkingInstallation.value = true;
  const { data, error: err } = await api.getSettings('global', null);
  checkingInstallation.value = false;

  if (err) {
    error.value = err;
    return;
  }

  installation.value = data?.installation ?? null;
}

async function repairInstallationNow() {
  repairingInstallation.value = true;
  error.value = null;

  const { data, error: err } = await api.repairInstallation();
  repairingInstallation.value = false;

  if (err) {
    error.value = err;
    return;
  }

  installation.value = data?.installation ?? null;
  if (installation.value?.all_ok) {
    saved.value = true;
    setTimeout(() => (saved.value = false), 3000);
  }
}

// ── Save ───────────────────────────────────────────────────────────────────
async function save() {
  saving.value = true;
  error.value  = null;
  const currentScope = scope.value;
  const currentScopeId = currentScope === 'global' ? null : (scopeId.value || null);

  if (currentScope !== 'global' && !currentScopeId) {
    saving.value = false;
    error.value = t('selectScopeItemFirst');
    return;
  }

  // Send only the keys this page owns; add-on tabs save their own settings.
  const payload = Object.fromEntries(
    Object.keys(defaultForm)
      // Site-wide only keys are never stored on a department/provider scope.
      .filter((key) => scope.value === 'global' || !GLOBAL_ONLY_KEYS.includes(key))
      .map((key) => [key, form.value[key]])
  );
  const { error: err } = await api.saveSettings(currentScope, currentScopeId, payload);
  saving.value = false;
  if (err) { error.value = err; return; }
  saved.value = true;
  setTimeout(() => (saved.value = false), 3000);
}

</script>
