
<!-- FormsPage.vue — Drag-and-drop form builder -->
<template>
  <div class="erta-page">

    <!-- List view -->
    <template v-if="!editing">
      <div class="erta-page-header">
        <h1 class="erta-page-title">{{ t('forms') }}</h1>
        <button class="erta-btn erta-btn--primary" @click="openNew">+ {{ t('newForm') }}</button>
      </div>

      <div v-if="error" class="erta-alert erta-alert--error">{{ error }}</div>

      <div v-if="loading" class="erta-loading"><span class="erta-spinner"></span></div>
      <div v-else class="erta-table-wrap">
        <table class="erta-table">
          <thead>
            <tr>
              <th>#</th><th>{{ t('name') }}</th>
              <th>{{ t('fields') }}</th><th>{{ t('shortcode') }}</th><th>{{ t('actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!forms.length">
              <td colspan="5" class="erta-empty-cell">{{ t('noForms') }}</td>
            </tr>
            <tr v-for="f in forms" :key="f.id">
              <td>#{{ f.id }}</td>
              <td>
                <strong>{{ f.name }}</strong>
                <span v-if="f.is_default" class="erta-badge erta-badge--active" :title="t('defaultFormHint')">{{ t('defaultForm') }}</span>
              </td>
              <td>{{ f.fields?.length ?? 0 }}</td>
              <td>
                <div style="display:flex; gap:6px; align-items:center;">
                  <input class="erta-input erta-input--mono" :value="formShortcode(f)" readonly style="max-width:240px;" />
                  <button class="erta-btn erta-btn--sm erta-btn--ghost" @click="copyShortcode(f)">{{ t('copy') }}</button>
                </div>
              </td>
              <td class="erta-actions-cell">
                <button class="erta-btn erta-btn--sm erta-btn--ghost" @click="openEdit(f)">✏️ {{ t('edit') }}</button>
                <button class="erta-btn erta-btn--sm erta-btn--danger" @click="del(f.id)">🗑</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- Builder view -->
    <template v-else>
      <div class="erta-page-header">
        <h1 class="erta-page-title">
          {{ editing.id ? t('editForm') : t('newForm') }}
        </h1>
        <div class="erta-header-actions">
          <button class="erta-btn erta-btn--ghost" @click="editing = null">{{ t('cancel') }}</button>
          <button class="erta-btn erta-btn--primary" :disabled="saving" @click="saveForm">
            <span v-if="saving" class="erta-spinner erta-spinner--sm"></span>
            {{ t('save') }}
          </button>
        </div>
      </div>

      <div v-if="saveError" class="erta-alert erta-alert--error">{{ saveError }}</div>

      <!-- Meta -->
      <div class="erta-builder-meta">
        <div class="erta-form-row">
          <label class="erta-form-label">{{ t('formName') }}</label>
          <input class="erta-input" v-model="editing.name" :placeholder="t('formName')" />
        </div>
        <div v-for="fs in formSettings" :key="fs.key" class="erta-form-row">
          <label v-if="fs.type === 'checkbox'" class="erta-form-label">
            <input type="checkbox" v-model="editing[fs.key]" /> {{ fs.label ?? fs.key }}
          </label>
          <template v-else>
            <label class="erta-form-label">{{ fs.label ?? fs.key }}</label>
            <input class="erta-input" v-model="editing[fs.key]" :placeholder="fs.placeholder ?? ''" />
          </template>
        </div>
        <div class="erta-form-row">
          <label class="erta-form-label">{{ t('bookingButtonText') }}</label>
          <input class="erta-input" v-model="editing.submit_button_text" :placeholder="t('book')" />
        </div>
      </div>

      <div class="erta-builder-meta" style="margin-top:12px;">
        <div class="erta-page-header" style="padding:0; margin:0 0 8px; border:none;">
          <h2 class="erta-page-title" style="font-size:16px; margin:0;">{{ t('frontendStyle') }}</h2>
        </div>

        <fieldset class="erta-fieldset-reset">
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('primaryColor') }}</label>
            <input class="erta-input" type="color" v-model="editing.ui_styles.primary_color" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('panelBackground') }}</label>
            <input class="erta-input" type="color" v-model="editing.ui_styles.panel_background" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('panelRadius') }}</label>
            <input class="erta-input" type="text" v-model="editing.ui_styles.panel_radius" placeholder="8px" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('buttonRadius') }}</label>
            <input class="erta-input" type="text" v-model="editing.ui_styles.button_radius" placeholder="6px" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('inputRadius') }}</label>
            <input class="erta-input" type="text" v-model="editing.ui_styles.input_radius" placeholder="6px" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('titleFontSize') }}</label>
            <input class="erta-input" type="text" v-model="editing.ui_styles.title_font_size" placeholder="1.2rem" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('bodyFontSize') }}</label>
            <input class="erta-input" type="text" v-model="editing.ui_styles.body_font_size" placeholder="0.95rem" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('slotBorderWidth') }}</label>
            <input class="erta-input" type="text" v-model="editing.ui_styles.slot_border_width" placeholder="2px" />
          </div>
          <div class="erta-form-row">
            <label class="erta-form-label">{{ t('slotBorderColor') }}</label>
            <input class="erta-input" type="color" v-model="editing.ui_styles.slot_border_color" />
          </div>
        </fieldset>

        <div class="erta-step-actions" style="margin-top:8px; justify-content:flex-start; flex-wrap:wrap;">
          <button type="button" class="erta-btn erta-btn--sm" :class="previewStep === 'calendar' ? 'erta-btn--primary' : 'erta-btn--ghost'" @click="previewStep = 'calendar'">{{ t('datetime') }}</button>
          <button type="button" class="erta-btn erta-btn--sm" :class="previewStep === 'form' ? 'erta-btn--primary' : 'erta-btn--ghost'" @click="previewStep = 'form'">{{ t('previewForm') }}</button>
          <button type="button" class="erta-btn erta-btn--sm" :class="previewStep === 'success' ? 'erta-btn--primary' : 'erta-btn--ghost'" @click="previewStep = 'success'">{{ t('previewSuccess') }}</button>
        </div>

        <div class="erta-step-panel erta-style-preview" :style="previewStyleVars" style="margin-top:10px; border:1px solid #e5e7eb;">
          <template v-if="previewStep === 'calendar'">
            <h3 class="erta-step-title">{{ t('selectTime') }}</h3>
            <div class="erta-slot-grid">
              <span class="erta-slot">09:00</span>
              <span class="erta-slot erta-slot--selected">10:00</span>
              <span class="erta-slot">11:30</span>
            </div>
          </template>
          <template v-else-if="previewStep === 'form'">
            <h3 class="erta-step-title">{{ t('yourDetails') }}</h3>
            <div class="erta-form-field">
              <label class="erta-form-label">{{ t('fullName') }}</label>
              <input class="erta-input" type="text" />
            </div>
            <div class="erta-step-actions" style="margin-top:12px;">
              <button type="button" class="erta-btn erta-btn--ghost">{{ t('back') }}</button>
              <button type="button" class="erta-btn erta-btn--primary">{{ editing.submit_button_text || t('book') }}</button>
            </div>
          </template>
          <template v-else>
            <h3 class="erta-step-title">{{ t('bookingSuccess') }}</h3>
            <div class="erta-summary-bar">
              <span>📅 {{ exampleDate }}</span>
              <span>🕐 10:00</span>
            </div>
            <button type="button" class="erta-btn erta-btn--primary">{{ t('bookAnother') }}</button>
          </template>
        </div>
      </div>

      <!-- Builder columns -->
      <div class="erta-builder-layout">

        <!-- Left: field palette -->
        <div class="erta-builder-palette">
          <h3 class="erta-palette-title">{{ t('addField') }}</h3>
          <button
            v-for="ft in fieldTypes"
            :key="ft.type"
            class="erta-palette-item"
            @click="addField(ft.type)"
          >
            <span class="erta-palette-item__icon">{{ ft.icon }}</span>
            <span class="erta-palette-item__label">{{ ft.label }}</span>
          </button>
        </div>

        <!-- Right: field list -->
        <div class="erta-builder-canvas">
          <div v-if="!editing.fields.length" class="erta-canvas-empty">
            {{ t('noFieldsYet') }}
          </div>

          <div
            v-for="(field, idx) in editing.fields"
            :key="field.id"
            class="erta-field-card"
            :class="{ 'erta-field-card--active': activeField === idx, 'erta-field-card--system': field.system }"
            @click="activeField = idx"
          >
            <!-- Card header -->
            <div class="erta-field-card__header">
              <span class="erta-field-card__drag" :title="t('dragToReorder')">⠿</span>
              <span class="erta-field-card__type-badge">{{ fieldTypeLabel(field.type) }}</span>
              <span class="erta-field-card__label">{{ field.label || t('untitledField') }}</span>
              <div class="erta-field-card__actions">
                <button
                  v-if="idx > 0"
                  class="erta-icon-btn" :title="t('moveUp')"
                  @click.stop="moveField(idx, -1)"
                >↑</button>
                <button
                  v-if="idx < editing.fields.length - 1"
                  class="erta-icon-btn" :title="t('moveDown')"
                  @click.stop="moveField(idx, 1)"
                >↓</button>
                <button
                  v-if="!field.system"
                  class="erta-icon-btn erta-icon-btn--danger" :title="t('remove')"
                  @click.stop="removeField(idx)"
                >✕</button>
              </div>
            </div>

            <!-- Expanded editor -->
            <div v-if="activeField === idx" class="erta-field-editor">

              <!-- Label -->
              <div class="erta-fe-row">
                <label class="erta-fe-label">{{ t('fieldLabel') }}</label>
                <input class="erta-input" v-model="field.label" :disabled="field.system" />
              </div>

              <!-- ID / name (read-only for system fields) -->
              <div class="erta-fe-row">
                <label class="erta-fe-label">{{ t('fieldId') }}</label>
                <input class="erta-input erta-input--mono" v-model="field.id" :disabled="field.system" />
              </div>

              <!-- Placeholder (text/email/tel/number) -->
              <div v-if="['text','email','tel','number','date'].includes(field.type)" class="erta-fe-row">
                <label class="erta-fe-label">{{ t('placeholder') }}</label>
                <input class="erta-input" v-model="field.placeholder" />
              </div>

              <!-- Options (select) -->
              <div v-if="field.type === 'select'" class="erta-fe-row">
                <label class="erta-fe-label">{{ t('options') }}</label>
                <div class="erta-options-list">
                  <div
                    v-for="(opt, oi) in field.options"
                    :key="oi"
                    class="erta-option-row"
                  >
                    <input class="erta-input" v-model="opt.label" :placeholder="t('optionLabel')" />
                    <input class="erta-input erta-input--mono" v-model="opt.value" :placeholder="t('optionValue')" style="width:120px" />
                    <button class="erta-icon-btn erta-icon-btn--danger" @click="field.options.splice(oi,1)">✕</button>
                  </div>
                  <button class="erta-btn erta-btn--sm erta-btn--ghost" @click="field.options.push({ label: '', value: '' })">
                    + {{ t('addOption') }}
                  </button>
                </div>
              </div>

              <!-- Required toggle -->
              <div class="erta-fe-row erta-fe-row--inline">
                <label class="erta-fe-label">{{ t('required') }}</label>
                <label class="erta-toggle">
                  <input type="checkbox" v-model="field.required" :disabled="field.system" />
                  <span class="erta-toggle__slider"></span>
                </label>
              </div>

              <!-- Help text -->
              <div class="erta-fe-row">
                <label class="erta-fe-label">{{ t('helpText') }}</label>
                <input class="erta-input" v-model="field.help" :placeholder="t('helpTextPlaceholder')" />
              </div>

            </div><!-- /editor -->
          </div><!-- /field-card -->
        </div><!-- /canvas -->
      </div><!-- /builder-layout -->

      <!-- Preview panel -->
      <div class="erta-builder-preview">
        <h3 class="erta-preview-title">{{ t('preview') }}</h3>
        <div class="erta-preview-fields">
          <div v-for="field in editing.fields" :key="field.id" class="erta-preview-field">
            <template v-if="field.type === 'calendar'">
              <label class="erta-form-label">{{ field.label }}</label>
              <div class="erta-datetime-badge">📅 {{ exampleDate }} &bull; 10:00</div>
            </template>
            <template v-else-if="field.type === 'textarea'">
              <label class="erta-form-label">{{ field.label }}<span v-if="field.required" class="erta-req">*</span></label>
              <textarea class="erta-input" rows="2" :placeholder="field.placeholder" disabled></textarea>
            </template>
            <template v-else-if="field.type === 'select'">
              <label class="erta-form-label">{{ field.label }}<span v-if="field.required" class="erta-req">*</span></label>
              <select class="erta-input" disabled>
                <option>— {{ t('select') }} —</option>
                <option v-for="o in field.options" :key="o.value">{{ o.label }}</option>
              </select>
            </template>
            <template v-else-if="field.type === 'checkbox'">
              <label class="erta-check-label">
                <input type="checkbox" disabled />
                {{ field.label }}<span v-if="field.required" class="erta-req">*</span>
              </label>
            </template>
            <template v-else>
              <label class="erta-form-label">{{ field.label }}<span v-if="field.required" class="erta-req">*</span></label>
              <input class="erta-input" :type="field.type" :placeholder="field.placeholder" disabled />
            </template>
            <p v-if="field.help" class="erta-field-help">{{ field.help }}</p>
          </div>
        </div>
      </div>

    </template>
  </div>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue';
import { useAdminApi } from '../../composables/useAdminApi.js';
import { useExtensions } from '../../composables/useExtensions.js';
import { sampleDate } from '../../utils/sampleDate.js';

const api     = useAdminApi();
const t       = (k) => window.ertaAdminData?.i18n?.[k] ?? k;
const extensions = useExtensions();
const exampleDate = sampleDate();
// Extra per-form settings that add-ons register ({ key, label, type: 'text'|'checkbox', placeholder }).
// Each value is sent with the form under its own key.
const formSettings = computed(() => extensions.value.formSettings ?? []);
const firstPreviewStep = 'calendar';

const loading    = ref(true);
const saving     = ref(false);
const error      = ref(null);
const saveError  = ref(null);
const forms      = ref([]);
const editing    = ref(null);
const activeField = ref(null);
const previewStep = ref(firstPreviewStep);

// ── Field type palette ─────────────────────────────────────────────────────
const fieldTypes = [
  { type: 'text',     label: t('fieldText'),     icon: '🔤' },
  { type: 'email',    label: t('email'),         icon: '📧' },
  { type: 'tel',      label: t('phone'),         icon: '📞' },
  { type: 'number',   label: t('fieldNumber'),   icon: '🔢' },
  { type: 'date',     label: t('date'),          icon: '📅' },
  { type: 'textarea', label: t('textarea'),      icon: '📝' },
  { type: 'select',   label: t('fieldDropdown'), icon: '🔽' },
  { type: 'checkbox', label: t('fieldCheckbox'), icon: '☑️'  },
  { type: 'calendar', label: t('datetime'),      icon: '🗓️'  },
];

function fieldTypeLabel(type) {
  return fieldTypes.find(f => f.type === type)?.label ?? type;
}

function formShortcode(form) {
  const formId = form?.id ?? '';
  return formId ? `[erta-booking form="${formId}"]` : '[erta-booking]';
}

async function copyShortcode(form) {
  const shortcode = formShortcode(form);
  try {
    await navigator.clipboard.writeText(shortcode);
  } catch (e) {
    const ta = document.createElement('textarea');
    ta.value = shortcode;
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
  }
}

// ── Default field set ──────────────────────────────────────────────────────
const DEFAULT_FIELDS = () => [
  { id: 'customer_name',  type: 'text',     label: t('fullName'),     required: true,  system: false },
  { id: 'customer_email', type: 'email',    label: t('emailAddress'), required: true,  system: false },
  { id: 'customer_phone', type: 'tel',      label: t('phoneNumber'),  required: false, system: false },
  { id: 'notes',          type: 'textarea', label: t('notes'),        required: false, system: false },
  { id: '__calendar__',   type: 'calendar', label: t('datetime'),     required: true,  system: true  },
];

// ── Lifecycle ──────────────────────────────────────────────────────────────
onMounted(load);

async function load() {
  loading.value = true;
  const { data, error: err } = await api.getForms();
  error.value    = err;
  forms.value    = data ?? [];
  loading.value  = false;
}

// ── Actions ────────────────────────────────────────────────────────────────
function openNew() {
  editing.value  = {
    name: '',
    submit_button_text: '',
    ui_styles: {
      primary_color: '#2563eb',
      panel_background: '#ffffff',
      panel_radius: '8px',
      button_radius: '6px',
      input_radius: '6px',
      title_font_size: '1.2rem',
      body_font_size: '0.95rem',
      slot_border_width: '2px',
      slot_border_color: '#e5e7eb',
    },
    fields: DEFAULT_FIELDS(),
  };
  previewStep.value = firstPreviewStep;
  activeField.value = null;
}

function openEdit(f) {
  editing.value  = JSON.parse(JSON.stringify(f));
  editing.value.submit_button_text = editing.value.submit_button_text ?? '';
  editing.value.ui_styles = {
    primary_color: '#2563eb',
    panel_background: '#ffffff',
    panel_radius: '8px',
    button_radius: '6px',
    input_radius: '6px',
    title_font_size: '1.2rem',
    body_font_size: '0.95rem',
    slot_border_width: '2px',
    slot_border_color: '#e5e7eb',
    ...(editing.value.ui_styles ?? {}),
  };
  previewStep.value = firstPreviewStep;
  activeField.value = null;
}

const previewStyleVars = computed(() => {
  const styles = editing.value?.ui_styles ?? {};
  return {
    '--erta-style-primary': styles.primary_color || '#2563eb',
    '--erta-style-panel-bg': styles.panel_background || '#ffffff',
    '--erta-style-panel-radius': styles.panel_radius || '8px',
    '--erta-style-button-radius': styles.button_radius || '6px',
    '--erta-style-input-radius': styles.input_radius || '6px',
    '--erta-style-title-size': styles.title_font_size || '1.2rem',
    '--erta-style-body-size': styles.body_font_size || '0.95rem',
    '--erta-style-slot-border-width': styles.slot_border_width || '2px',
    '--erta-style-slot-border-color': styles.slot_border_color || '#e5e7eb',
  };
});

function addField(type) {
  const field = {
    id:          'field_' + Date.now(),
    type,
    label:       fieldTypeLabel(type),
    required:    false,
    placeholder: '',
    help:        '',
    options:     type === 'select' ? [{ label: 'Option 1', value: 'opt_1' }] : undefined,
    system:      false,
  };
  if (!editing.value.fields) editing.value.fields = [];
  editing.value.fields.push(field);
  activeField.value = editing.value.fields.length - 1;
}

function removeField(idx) {
  editing.value.fields.splice(idx, 1);
  activeField.value = null;
}

function moveField(idx, dir) {
  const fields = editing.value.fields;
  const target = idx + dir;
  if (target < 0 || target >= fields.length) return;
  [fields[idx], fields[target]] = [fields[target], fields[idx]];
  activeField.value = target;
}

async function saveForm() {
  saveError.value = null;
  saving.value    = true;
  const { error } = await api.saveForm(editing.value);
  saving.value    = false;
  if (error) { saveError.value = error; return; }
  editing.value   = null;
  await load();
}

async function del(id) {
  if (! confirm(t('deleteConfirm'))) return;
  const { error: err } = await api.deleteForm(id);
  await load();
  if (err) error.value = err;
}
</script>
