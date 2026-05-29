<template>
  <input
    :class="inputClass"
    type="text"
    :placeholder="placeholder"
    :value="displayValue"
    @input="onInput"
    @blur="commit"
    @keydown.enter.prevent="commit"
  />
</template>

<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
  modelValue: { type: String, default: '' },
  mode: { type: String, default: 'auto' },
  locale: { type: String, default: 'en-US' },
  inputClass: { type: String, default: 'erta-input' },
});

const emit = defineEmits(['update:modelValue', 'change']);

function resolveMode(mode, locale) {
  if (mode === 'dmy' || mode === 'mdy' || mode === 'ymd') return mode;
  const norm = String(locale || '').replace('_', '-').toLowerCase();
  if (norm.startsWith('en-us')) return 'mdy';
  if (norm.startsWith('ja') || norm.startsWith('ko') || norm.startsWith('zh') || norm.startsWith('sv')) return 'ymd';
  return 'dmy';
}

const effectiveMode = computed(() => resolveMode(props.mode, props.locale));

const placeholder = computed(() => {
  if (effectiveMode.value === 'mdy') return 'mm/dd/yyyy';
  if (effectiveMode.value === 'ymd') return 'yyyy-mm-dd';
  return 'dd/mm/yyyy';
});

function pad2(n) {
  return String(n).padStart(2, '0');
}

function isValidDateParts(y, m, d) {
  if (!Number.isInteger(y) || !Number.isInteger(m) || !Number.isInteger(d)) return false;
  if (m < 1 || m > 12 || d < 1 || d > 31) return false;
  const dt = new Date(y, m - 1, d);
  return dt.getFullYear() === y && dt.getMonth() === m - 1 && dt.getDate() === d;
}

function isoFromParts(y, m, d) {
  return `${String(y)}-${pad2(m)}-${pad2(d)}`;
}

function formatIsoToDisplay(iso, mode) {
  if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
  const [yy, mm, dd] = iso.split('-');
  if (mode === 'mdy') return `${mm}/${dd}/${yy}`;
  if (mode === 'ymd') return `${yy}-${mm}-${dd}`;
  return `${dd}/${mm}/${yy}`;
}

function parseDisplayToIso(input, mode) {
  const raw = String(input || '').trim();
  if (!raw) return '';

  // Always accept ISO input regardless of selected mode.
  const isoMatch = raw.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
  if (isoMatch) {
    const y = Number(isoMatch[1]);
    const m = Number(isoMatch[2]);
    const d = Number(isoMatch[3]);
    return isValidDateParts(y, m, d) ? isoFromParts(y, m, d) : null;
  }

  let y;
  let m;
  let d;

  if (mode === 'ymd') {
    const match = raw.match(/^(\d{4})[./-](\d{1,2})[./-](\d{1,2})$/);
    if (!match) return null;
    y = Number(match[1]);
    m = Number(match[2]);
    d = Number(match[3]);
  } else {
    const match = raw.match(/^(\d{1,2})[./-](\d{1,2})[./-](\d{4})$/);
    if (!match) return null;

    if (mode === 'mdy') {
      m = Number(match[1]);
      d = Number(match[2]);
      y = Number(match[3]);
    } else {
      d = Number(match[1]);
      m = Number(match[2]);
      y = Number(match[3]);
    }
  }

  if (!isValidDateParts(y, m, d)) return null;
  return isoFromParts(y, m, d);
}

const displayValue = ref(formatIsoToDisplay(props.modelValue, effectiveMode.value));

watch(
  () => [props.modelValue, effectiveMode.value],
  () => {
    displayValue.value = formatIsoToDisplay(props.modelValue, effectiveMode.value);
  }
);

function onInput(e) {
  displayValue.value = e.target.value;
}

function commit() {
  const parsed = parseDisplayToIso(displayValue.value, effectiveMode.value);
  if (parsed === null) {
    displayValue.value = formatIsoToDisplay(props.modelValue, effectiveMode.value);
    return;
  }

  emit('update:modelValue', parsed);
  emit('change', parsed);
  displayValue.value = formatIsoToDisplay(parsed, effectiveMode.value);
}
</script>
