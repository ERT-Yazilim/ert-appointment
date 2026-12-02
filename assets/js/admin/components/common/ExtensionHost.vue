<!--
  Mounts an add-on extension into a host element and tears it down on leave.
  See composables/useExtensions.js for the extension contract.
-->
<template>
  <div ref="host" class="erta-extension-host"></div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from 'vue';
import { extensionContext } from '../../composables/useExtensions.js';

const props = defineProps({
  extension: { type: Object, required: true },
  context:   { type: Object, default: () => ({}) },
});

const host = ref(null);
let cleanup = null;

function unmountExtension() {
  if (typeof cleanup === 'function') {
    try { cleanup(); } catch (e) { /* extension cleanup failed; ignore */ }
  }
  cleanup = null;
  if (host.value) host.value.innerHTML = '';
}

function mountExtension() {
  unmountExtension();
  if (!host.value) return;
  const inner = document.createElement('div');
  host.value.appendChild(inner);
  cleanup = props.extension.mount(inner, extensionContext(props.context)) ?? null;
}

onMounted(mountExtension);
onBeforeUnmount(unmountExtension);
// Remount when the extension or the (computed, stable) context changes.
watch([() => props.extension, () => props.context], mountExtension);
</script>
