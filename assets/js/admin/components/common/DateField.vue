<template>
  <input
    :class="inputClass"
    type="date"
    :value="modelValue"
    @change="onChange"
  />
</template>

<script setup>
const props = defineProps({
  modelValue: { type: String, default: '' },
  mode:       { type: String, default: 'auto' },   // kept for call-site compat, unused
  locale:     { type: String, default: 'en-US' },  // kept for call-site compat, unused
  inputClass: { type: String, default: 'erta-input' },
});

const emit = defineEmits(['update:modelValue', 'change']);

function onChange(e) {
  emit('update:modelValue', e.target.value);
  emit('change', e.target.value);
}
</script>
