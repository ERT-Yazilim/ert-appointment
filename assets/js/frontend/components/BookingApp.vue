
<template>
  <div class="erta-booking-wizard" :style="wizardStyle">

    <!-- Progress bar -->
    <div
      v-if="!isComplete"
      class="erta-steps"
      role="progressbar"
      aria-valuemin="1"
      :aria-valuemax="store.visualTotalSteps"
      :aria-valuenow="store.visualCurrentStep"
    >
      <div
        v-for="n in store.visualTotalSteps"
        :key="n"
        class="erta-step"
        :class="{
          'erta-step--active':    n === store.visualCurrentStep,
          'erta-step--completed': n < store.visualCurrentStep,
        }"
      >{{ n }}</div>
    </div>

    <!-- Global error -->
    <div v-if="store.error" class="erta-alert erta-alert--error">
      {{ store.error }}
      <button class="erta-alert__close" @click="store.error = null">×</button>
    </div>

    <!-- Loading overlay -->
    <div v-if="store.loading" class="erta-loading">
      <span class="erta-spinner"></span>
      {{ t('loading') }}
    </div>

    <!-- Step 1: Calendar -->
    <CalendarStep
      v-else-if="store.currentStep === STEP_CALENDAR"
      :availableDates="store.availableDates"
      :fullDates="store.fullDates"
      :can-go-back="false"
      @load-month="onLoadMonth"
      @select="store.selectDate"
      @back="store.goBack"
    />

    <!-- Step 2: Time Slots -->
    <SlotsStep
      v-else-if="store.currentStep === STEP_SLOTS"
      :slots="store.slots"
      :date="store.selectedDate"
      @select="store.selectSlot"
      @back="store.goBack"
    />

    <!-- Step 3: Booking Form -->
    <FormStep
      v-else-if="store.currentStep === STEP_FORM"
      :form="store.form"
      :summary="bookingSummary"
      :intro-text="store.bookingMeta.booking_form_intro || ''"
      :intro-color="store.bookingMeta.booking_form_intro_color || ''"
      v-model="store.formData"
      @submit="handleSubmit"
      @back="store.goBack"
    />

    <!-- Step 4: Success -->
    <SuccessStep
      v-else-if="isComplete"
      :appointment="store.bookedAppointment"
      :appointment-location="store.bookedAppointment?.appointment_location || ''"
      :arrival-notice="store.bookedAppointment?.arrival_notice || ''"
      :post-booking-instructions="store.bookedAppointment?.post_booking_instructions || ''"
      :post-booking-color="store.bookedAppointment?.post_booking_instructions_color || store.bookingMeta.post_booking_instructions_color || ''"
      @book-again="store.reset"
    />

  </div>
</template>

<script setup>
import { computed, onMounted } from 'vue';
import { useBookingStore, STEP_CALENDAR, STEP_SLOTS, STEP_FORM, STEP_SUCCESS } from '../stores/bookingStore.js';
import CalendarStep   from './steps/CalendarStep.vue';
import SlotsStep      from './steps/SlotsStep.vue';
import FormStep       from './steps/FormStep.vue';
import SuccessStep    from './steps/SuccessStep.vue';

const props = defineProps({
  formOverrideId: { type: Number, default: null },
});

const store = useBookingStore();
const t     = (key) => store.i18n[key] ?? key;

const isComplete = computed(() => store.currentStep === STEP_SUCCESS);

const wizardStyle = computed(() => {
  const styles = store.form?.ui_styles ?? {};
  const vars = {};

  if (styles.primary_color) vars['--erta-style-primary'] = styles.primary_color;
  if (styles.panel_background) vars['--erta-style-panel-bg'] = styles.panel_background;
  if (styles.panel_radius) vars['--erta-style-panel-radius'] = styles.panel_radius;
  if (styles.button_radius) vars['--erta-style-button-radius'] = styles.button_radius;
  if (styles.input_radius) vars['--erta-style-input-radius'] = styles.input_radius;
  if (styles.title_font_size) vars['--erta-style-title-size'] = styles.title_font_size;
  if (styles.body_font_size) vars['--erta-style-body-size'] = styles.body_font_size;
  if (styles.slot_border_width) vars['--erta-style-slot-border-width'] = styles.slot_border_width;
  if (styles.slot_border_color) vars['--erta-style-slot-border-color'] = styles.slot_border_color;

  return vars;
});

const bookingSummary = computed(() => ({
  date:     store.selectedDate,
  time:     store.selectedSlot?.time,
  duration: store.selectedSlot?.duration_minutes,
}));

onMounted(() => {
  store.init({ formOverrideId: props.formOverrideId });
});

async function handleSubmit() {
  await store.submitBooking();
}

function onLoadMonth({ year, month }) {
  store.loadCalendarForFlow(year, month);
}
</script>
