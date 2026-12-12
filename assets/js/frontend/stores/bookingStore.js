/**
 * Booking store — Pinia
 *
 * Manages the booking wizard state.
 *
 * Steps: Date → Time Slot → Form → Success
 * API:   GET /availability/calendar, GET /availability/slots, POST /appointments
 */

import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { useApi } from '../composables/useApi.js';

export const STEP_CALENDAR = 1;
export const STEP_SLOTS    = 2;
export const STEP_FORM     = 3;
export const STEP_SUCCESS  = 4;

export const useBookingStore = defineStore('booking', () => {
    const api = useApi();

    // ── State ────────────────────────────────────────────────────────────────

    const currentStep = ref(STEP_CALENDAR);
    const totalSteps  = ref(STEP_FORM);
    const initOptions = ref({});

    const slots       = ref([]);
    const form        = ref(null);
    const calendar    = ref({});
    // Open days on which every time is taken (from the calendar API's full_days).
    const fullDates   = ref([]);

    const selectedDate = ref('');
    const selectedSlot = ref(null);
    const formData     = ref({});

    const loading = ref(false);
    const error   = ref(null);

    const bookedAppointment = ref(null);
    const bookingMeta       = ref({});

    // ── I18n ────────────────────────────────────────────────────────────────

    const i18n = computed(() => window.ertaData?.i18n ?? {});

    // ── Computed ─────────────────────────────────────────────────────────────

    const availableDates = computed(() =>
        Object.entries(calendar.value)
            .filter(([, count]) => count > 0)
            .map(([date]) => date)
    );

    const visualTotalSteps  = computed(() => totalSteps.value);
    const visualCurrentStep = computed(() => Math.min(currentStep.value, totalSteps.value));

    // ── Reset ────────────────────────────────────────────────────────────────

    function resetState() {
        selectedDate.value      = '';
        selectedSlot.value      = null;
        formData.value          = {};
        bookedAppointment.value = null;
        bookingMeta.value       = {};
        slots.value             = [];
        calendar.value          = {};
        fullDates.value         = [];
        currentStep.value       = STEP_CALENDAR;
    }

    // ── Init ─────────────────────────────────────────────────────────────────

    async function init(options = {}) {
        initOptions.value = { ...options };
        loading.value = true;
        error.value   = null;

        resetState();

        try {
            await loadForm(options.formOverrideId ?? null);
        } finally {
            loading.value = false;
        }
    }

    // ── Data loaders ─────────────────────────────────────────────────────────

    function mergeFullDays(data) {
        const days = Array.isArray(data?.full_days) ? data.full_days : [];
        const inRange = new Set(Object.keys(data?.availability ?? {}));
        fullDates.value = [
            ...fullDates.value.filter(d => !inRange.has(d)),
            ...days,
        ];
    }

    async function loadCalendarForFlow(year, month) {
        const pad     = v => String(v).padStart(2, '0');
        const from    = `${year}-${pad(month)}-01`;
        const lastDay = new Date(year, month, 0).getDate();
        const to      = `${year}-${pad(month)}-${pad(lastDay)}`;

        const result = await api.getGeneralCalendar(from, to);
        if (result.error) {
            error.value = result.error;
            return;
        }

        calendar.value = { ...calendar.value, ...(result.data?.availability ?? {}) };
        mergeFullDays(result.data);
        bookingMeta.value = { ...bookingMeta.value, ...(result.data?.meta ?? {}) };
    }

    async function loadSlotsForFlow(date) {
        loading.value = true;
        slots.value   = [];

        const { data, error: err } = await api.getGeneralSlots(date);
        loading.value = false;
        if (err) { error.value = err; return; }

        slots.value = data?.slots ?? [];
        bookingMeta.value = { ...bookingMeta.value, ...(data?.meta ?? {}) };
    }

    async function loadForm(formIdOverride = null) {
        const result = formIdOverride
            ? await api.getFormById(formIdOverride)
            : await api.getForm('global');

        if (result.error) { error.value = result.error; form.value = null; return; }
        form.value = result.data;
    }

    // ── Submit ───────────────────────────────────────────────────────────────

    async function submitBooking() {
        loading.value = true;
        error.value   = null;

        const payload = {
            start_datetime: selectedSlot.value?.datetime,
            customer_name:  formData.value.customer_name,
            customer_email: formData.value.customer_email,
            customer_phone: formData.value.customer_phone ?? '',
            notes:          formData.value.notes ?? '',
            form_data:      formData.value,
        };

        const { data, error: err } = await api.bookAppointment(payload);
        loading.value = false;

        if (err) { error.value = err; return false; }

        bookedAppointment.value = data;
        currentStep.value = STEP_SUCCESS;
        return true;
    }

    // ── Navigation helpers ───────────────────────────────────────────────────

    function selectDate(date) {
        selectedDate.value = date;
        selectedSlot.value = null;
        currentStep.value  = STEP_SLOTS;
        loadSlotsForFlow(date);
    }

    function selectSlot(slot) {
        selectedSlot.value = { ...slot };
        currentStep.value  = STEP_FORM;
    }

    function goBack() {
        if (currentStep.value > STEP_CALENDAR && currentStep.value < STEP_SUCCESS) {
            currentStep.value = currentStep.value - 1;
        }
    }

    async function reset() {
        await init(initOptions.value ?? {});
    }

    // ── Public API ───────────────────────────────────────────────────────────

    return {
        currentStep,
        totalSteps,
        visualCurrentStep,
        visualTotalSteps,
        slots,
        form,
        calendar,
        selectedDate,
        selectedSlot,
        formData,
        loading,
        error,
        bookedAppointment,
        bookingMeta,
        i18n,
        availableDates,
        fullDates,
        init,
        loadCalendarForFlow,
        loadSlotsForFlow,
        loadForm,
        submitBooking,
        selectDate,
        selectSlot,
        goBack,
        reset,
    };
});
