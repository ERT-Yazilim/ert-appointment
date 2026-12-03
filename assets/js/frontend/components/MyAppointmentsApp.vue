<template>
  <div class="erta-my-appointments">
    <h3 class="erta-section-title">{{ linkMode ? t('yourAppointment') : t('myAppointments') }}</h3>

    <!-- Tab: Upcoming / Past (list mode only) -->
    <div v-if="!linkMode" class="erta-tabs">
      <button
        class="erta-tab"
        :class="{ 'erta-tab--active': activeTab === 'upcoming' }"
        @click="activeTab = 'upcoming'"
      >{{ t('upcoming') }}</button>
      <button
        class="erta-tab"
        :class="{ 'erta-tab--active': activeTab === 'past' }"
        @click="activeTab = 'past'"
      >{{ t('past') }}</button>
    </div>

    <div v-if="notice" class="erta-alert erta-alert--success">{{ notice }}</div>

    <div v-if="loading" class="erta-loading"><span class="erta-spinner"></span></div>

    <div v-else-if="linkMode && linkInvalid" class="erta-alert erta-alert--error">
      {{ t('invalidManageLink') }}
    </div>

    <div v-else-if="!visibleItems.length" class="erta-empty">
      {{ t('noAppointments') }}
    </div>

    <div v-else class="erta-appt-list">
      <div
        v-for="appt in visibleItems"
        :key="appt.id"
        class="erta-appt-card"
      >
        <div class="erta-appt-card__header">
          <span class="erta-appt-card__date">{{ formatDate(appt.start_datetime) }}</span>
          <span class="erta-appt-card__time">{{ formatTime(appt.start_datetime) }}</span>
          <span class="erta-badge" :class="`erta-badge--${appt.status}`">{{ appt.status_label }}</span>
        </div>

        <div class="erta-appt-card__body">
          <p v-if="appt.provider_name" class="erta-appt-card__provider">{{ appt.provider_name }}</p>
        </div>

        <!-- Actions: what the customer may still do online (Settings → cancellation rules) -->
        <div v-if="appt.customer_can_cancel || appt.customer_can_reschedule" class="erta-appt-card__actions">
          <button
            v-if="appt.customer_can_reschedule"
            class="erta-btn erta-btn--sm erta-btn--ghost"
            @click="openReschedule(appt)"
          >{{ t('reschedule') }}</button>
          <button
            v-if="appt.customer_can_cancel"
            class="erta-btn erta-btn--sm erta-btn--danger"
            @click="openCancel(appt)"
          >{{ t('cancel') }}</button>
        </div>
        <p v-else-if="appt.is_cancellable && isUpcoming(appt)" class="erta-appt-card__note">
          {{ t('changesClosed') }}
        </p>
      </div>
    </div>

    <p v-if="linkMode && !linkInvalid && !loggedIn" class="erta-appt-card__note">
      {{ t('loginForAll') }}
    </p>

    <!-- Cancel modal -->
    <div v-if="cancelTarget" class="erta-modal-overlay" @click.self="cancelTarget = null">
      <div class="erta-modal">
        <h4>{{ t('cancelAppointment') }}</h4>
        <textarea
          v-model="cancelReason"
          class="erta-input"
          :placeholder="t('cancelReason')"
          rows="3"
        ></textarea>
        <div class="erta-modal-actions">
          <button class="erta-btn erta-btn--ghost" @click="cancelTarget = null">{{ t('back') }}</button>
          <button class="erta-btn erta-btn--danger" :disabled="busy" @click="confirmCancel">{{ t('confirm') }}</button>
        </div>
      </div>
    </div>

    <!-- Reschedule modal: pick a date, then one of that day's free slots -->
    <div v-if="rescheduleTarget" class="erta-modal-overlay" @click.self="rescheduleTarget = null">
      <div class="erta-modal">
        <h4>{{ t('rescheduleAppointment') }}</h4>
        <label class="erta-form-label">{{ t('pickNewDate') }}</label>
        <input type="date" class="erta-input" :min="todayIso" v-model="newDate" />

        <template v-if="newDate">
          <label class="erta-form-label">{{ t('pickNewTime') }}</label>
          <div v-if="slotsLoading" class="erta-loading"><span class="erta-spinner"></span></div>
          <div v-else-if="!slots.length" class="erta-empty">{{ t('noSlots') }}</div>
          <div v-else class="erta-slot-grid">
            <button
              v-for="slot in slots"
              :key="slot.datetime"
              type="button"
              class="erta-slot"
              :class="{ 'erta-slot--selected': newSlot === slot.datetime }"
              @click="newSlot = slot.datetime"
            >{{ slot.time }}</button>
          </div>
        </template>

        <div class="erta-modal-actions">
          <button class="erta-btn erta-btn--ghost" @click="rescheduleTarget = null">{{ t('back') }}</button>
          <button class="erta-btn erta-btn--primary" :disabled="!newSlot || busy" @click="confirmReschedule">{{ t('confirm') }}</button>
        </div>
      </div>
    </div>

    <!-- Inline error -->
    <div v-if="error" class="erta-alert erta-alert--error">{{ error }}</div>

  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useApi } from '../composables/useApi.js';
import { formatDateSafe, formatTimeSafe } from '../utils/locale.js';

const props = defineProps({
  userId:        { type: Number, default: 0 },
  appointmentId: { type: Number, default: 0 },
  token:         { type: String, default: '' },
});

const api = useApi();
const t   = (k) => window.ertaData?.i18n?.[k] ?? k;

// Signed-link mode: one appointment, opened from the email, no login needed.
const linkMode = props.appointmentId > 0 && props.token !== '';
const loggedIn = props.userId > 0 || document.body.classList.contains('logged-in');

// Rescheduling creates a new appointment record with its own link token;
// the API returns it so the page keeps working after a change.
const linkId    = ref(props.appointmentId);
const linkToken = ref(props.token);

const loading          = ref(true);
const busy             = ref(false);
const error            = ref(null);
const notice           = ref('');
const linkInvalid      = ref(false);
const appointments     = ref([]);
const activeTab        = ref('upcoming');
const cancelTarget     = ref(null);
const cancelReason     = ref('');
const rescheduleTarget = ref(null);
const newDate          = ref('');
const newSlot          = ref('');
const slots            = ref([]);
const slotsLoading     = ref(false);

const todayIso = (() => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
})();

function isUpcoming(appt) {
  return new Date(appt.start_datetime) >= new Date();
}

const visibleItems = computed(() => {
  if (linkMode) return appointments.value;
  return appointments.value.filter(a => (activeTab.value === 'upcoming' ? isUpcoming(a) : !isUpcoming(a)));
});

onMounted(load);

async function load() {
  loading.value = true;
  if (linkMode) {
    const { data, error: err } = await api.getAppointment(linkId.value, linkToken.value);
    loading.value = false;
    if (err || !data?.id) { linkInvalid.value = true; return; }
    appointments.value = [data];
    return;
  }
  const { data, error: err } = await api.getMyAppointments();
  loading.value = false;
  if (err) { error.value = err; return; }
  appointments.value = data?.items ?? [];
}

function formatDate(dt) {
  return formatDateSafe(dt);
}

function formatTime(dt) {
  return formatTimeSafe(dt, undefined, { hour: '2-digit', minute: '2-digit' });
}

function openCancel(appt) {
  error.value = null;
  notice.value = '';
  cancelTarget.value = appt;
  cancelReason.value = '';
}

function openReschedule(appt) {
  error.value = null;
  notice.value = '';
  rescheduleTarget.value = appt;
  newDate.value = '';
  newSlot.value = '';
  slots.value = [];
}

// Reload the day's slots whenever the date changes; only the latest request counts.
let slotRequest = 0;
watch(newDate, loadSlots);

async function loadSlots() {
  const req = ++slotRequest;
  newSlot.value = '';
  slots.value = [];
  const appt = rescheduleTarget.value;
  if (!appt || !newDate.value) { slotsLoading.value = false; return; }

  slotsLoading.value = true;
  const cal = appt.reschedule_calendar ?? { scope: 'general', id: 0 };
  let res;
  if (cal.scope === 'provider') {
    res = await api.getSlots(cal.id, newDate.value);
  } else if (cal.scope === 'department') {
    res = await api.getDepartmentSlots(cal.id, newDate.value);
  } else {
    res = await api.getGeneralSlots(newDate.value);
  }
  if (req !== slotRequest) return;
  slotsLoading.value = false;
  if (res.error) { error.value = res.error; return; }
  slots.value = (res.data?.slots ?? []).filter(s => s.available !== false && s.datetime);
}

async function confirmCancel() {
  if (!cancelTarget.value) return;
  busy.value = true;
  const { error: err } = await api.cancelAppointment(cancelTarget.value.id, cancelReason.value, linkMode ? linkToken.value : '');
  busy.value = false;
  cancelTarget.value = null;
  if (err) { error.value = err; return; }

  notice.value = t('appointmentCancelled');
  await load();
}

async function confirmReschedule() {
  if (!rescheduleTarget.value || !newSlot.value) return;
  busy.value = true;
  const { data, error: err } = await api.rescheduleAppointment(
    rescheduleTarget.value.id,
    newSlot.value,
    '',
    linkMode ? linkToken.value : ''
  );
  busy.value = false;
  if (err) { error.value = err; return; }

  rescheduleTarget.value = null;
  notice.value = t('appointmentRescheduled');

  if (linkMode && data?.id && data?.manage_token) {
    linkId.value = data.id;
    linkToken.value = data.manage_token;
    const url = new URL(window.location.href);
    url.searchParams.set('erta_appointment', String(data.id));
    url.searchParams.set('erta_token', data.manage_token);
    window.history.replaceState({}, '', url.toString());
  }
  await load();
}
</script>
