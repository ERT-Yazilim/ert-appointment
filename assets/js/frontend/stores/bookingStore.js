/**
 * Booking store — Pinia
 *
 * Manages the multi-step booking wizard state.
 *
 * Booking modes and their step flows:
 *
 *  general
 *    Steps: Date → Time Slot → Form
 *    API:   GET /availability/slots, GET /availability/calendar
 *    Rules: NEVER use departmentId or providerId in queries.
 *           Provider is assigned internally by the backend.
 *
 *  provider_only  (default for new Lite installs)
 *    Steps: Provider → Date → Time Slot → Form
 *    API:   GET /providers/{id}/slots, GET /providers/{id}/calendar
 *    Rules: No departmentId. ProviderId required.
 *
 *  department_no_provider  (Pro)
 *    Steps: Department → Date → Time Slot → Form
 *    API:   GET /departments/{id}/slots, GET /departments/{id}/calendar
 *    Rules: DepartmentId required. ProviderId NEVER shown or sent as provider_selected.
 *           Slots from backend include an internal provider_id used only for booking.
 *
 *  department_with_provider  (Pro)
 *    Steps: Department → Provider (filtered by dept) → Date → Time Slot → Form
 *    API:   GET /providers/{id}/slots, GET /providers/{id}/calendar
 *    Rules: Both departmentId and providerId required.
 *           ProviderId must belong to the selected department.
 */

import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { useApi } from '../composables/useApi.js';

export const useBookingStore = defineStore('booking', () => {
    const api = useApi();

    const BOOKING_MODES = {
        GENERAL:                  'general',
        DEPARTMENT_NO_PROVIDER:   'department_no_provider',
        DEPARTMENT_WITH_PROVIDER: 'department_with_provider',
        PROVIDER_ONLY:            'provider_only',
    };

    const ALLOWED_MODES = Object.values(BOOKING_MODES);

    // ── State ────────────────────────────────────────────────────────────────

    const currentStep = ref(1);
    const totalSteps  = ref(5);
    const stepOffset  = ref(0);
    const skipDepartmentStep = ref(false);
    const skipProviderStep   = ref(false);
    const initOptions = ref({});

    const departments = ref([]);
    const providers   = ref([]);
    const slots       = ref([]);
    const form        = ref(null);
    const calendar    = ref({});
    // Open days on which every time is taken (from the calendar API's full_days).
    const fullDates   = ref([]);

    const selectedDepartment = ref(null);
    const selectedProvider   = ref(null);
    const selectedDate       = ref('');
    const selectedSlot       = ref(null);
    const formData           = ref({});

    const loading = ref(false);
    const error   = ref(null);

    const bookedAppointment = ref(null);
    const paymentUrl        = ref(null);
    const bookingMeta       = ref({});
    const bookingMode       = ref(BOOKING_MODES.PROVIDER_ONLY);

    // ── I18n ────────────────────────────────────────────────────────────────

    const baseI18n = computed(() => window.ertaData?.i18n ?? {});
    const i18n = computed(() => {
        const merged = { ...(baseI18n.value ?? {}) };
        const deptLabel = String(form.value?.department_label ?? '').trim();
        const provLabel  = String(form.value?.provider_label ?? '').trim();
        if (deptLabel) merged.selectDepartment = deptLabel;
        if (provLabel)  merged.selectProvider   = provLabel;
        return merged;
    });

    // ── Computed flags ───────────────────────────────────────────────────────

    const departmentsEnabled = computed(() => departments.value.length > 0);

    /**
     * Whether the booking flow includes a department selection step.
     * Only for Pro department modes AND when departments are actually loaded.
     */
    const showsDepartmentStep = computed(() =>
        ( bookingMode.value === BOOKING_MODES.DEPARTMENT_NO_PROVIDER ||
          bookingMode.value === BOOKING_MODES.DEPARTMENT_WITH_PROVIDER ) &&
        departmentsEnabled.value
    );

    /**
     * Whether the booking flow includes a provider selection step.
     */
    const showsProviderStep = computed(() =>
        bookingMode.value === BOOKING_MODES.DEPARTMENT_WITH_PROVIDER ||
        bookingMode.value === BOOKING_MODES.PROVIDER_ONLY
    );

    /**
     * True when the mode uses department slots API (no provider in UI).
     */
    const isDeptNoProvider = computed(() =>
        bookingMode.value === BOOKING_MODES.DEPARTMENT_NO_PROVIDER
    );

    /**
     * True when slots are fetched globally (no provider or department filter).
     */
    const isGeneralMode = computed(() =>
        bookingMode.value === BOOKING_MODES.GENERAL
    );

    const availableDates = computed(() =>
        Object.entries(calendar.value)
            .filter(([, count]) => count > 0)
            .map(([date]) => date)
    );

    const visualTotalSteps   = computed(() => Math.max(1, totalSteps.value - stepOffset.value));
    const visualCurrentStep  = computed(() => Math.max(1, currentStep.value - stepOffset.value));

    // ── Reset ────────────────────────────────────────────────────────────────

    function resetState() {
        selectedDepartment.value = null;
        selectedProvider.value   = null;
        selectedDate.value       = '';
        selectedSlot.value       = null;
        formData.value           = {};
        bookedAppointment.value  = null;
        paymentUrl.value         = null;
        bookingMeta.value        = {};
        providers.value          = [];
        slots.value              = [];
        calendar.value           = {};
        fullDates.value          = [];
    }

    function normalizeBookingMode(rawMode) {
        const mode = String(rawMode || '').trim();
        return ALLOWED_MODES.includes(mode) ? mode : BOOKING_MODES.PROVIDER_ONLY;
    }

    // ── Flow recalculation ───────────────────────────────────────────────────

    function recalculateFlow() {
        // Skip dept step if: mode doesn't use it OR no departments loaded.
        skipDepartmentStep.value = !showsDepartmentStep.value;

        // Skip provider step if: mode doesn't use it.
        skipProviderStep.value = !showsProviderStep.value;

        if (!showsProviderStep.value) {
            selectedProvider.value = null;
        }

        stepOffset.value =
            (skipDepartmentStep.value ? 1 : 0) +
            (skipProviderStep.value   ? 1 : 0);

        // Navigate to the correct first step.
        if (showsDepartmentStep.value && !selectedDepartment.value) {
            currentStep.value = 1;
            return;
        }
        if (showsProviderStep.value && !selectedProvider.value) {
            currentStep.value = 2;
            return;
        }
        currentStep.value = 3; // Jump to calendar.
    }

    // ── Init ─────────────────────────────────────────────────────────────────

    async function init(options = {}) {
        initOptions.value = { ...options };
        loading.value = true;
        error.value   = null;

        resetState();
        skipDepartmentStep.value = false;
        skipProviderStep.value   = false;
        stepOffset.value         = 0;
        totalSteps.value         = 5;

        const requestedMode = options.generalBooking
            ? BOOKING_MODES.GENERAL
            : options.bookingMode;
        bookingMode.value = normalizeBookingMode(requestedMode);

        try {
            // The departments REST route is registered by an add-on; without one
            // the request would 404, so only call it when the feature is present.
            if (window.ertaData?.departmentsAvailable) {
                const { data: depts } = await api.getDepartments();
                departments.value = depts ?? [];
            } else {
                departments.value = [];
            }

            // Pre-select department if specified via shortcode attribute.
            if (options.preselectedDepartment) {
                const dept = departments.value.find(
                    d => d.slug === options.preselectedDepartment
                );
                if (dept) selectedDepartment.value = dept;
            }

            // Load providers based on mode:
            //   PROVIDER_ONLY            → all providers (for the selection step)
            //   DEPARTMENT_WITH_PROVIDER → all providers; filtered later by dept
            //   GENERAL                  → load silently (for slot aggregation)
            //   DEPARTMENT_NO_PROVIDER   → never load at init (fetched after dept select)
            if (bookingMode.value === BOOKING_MODES.PROVIDER_ONLY) {
                await loadProviders(null);
            } else if (bookingMode.value === BOOKING_MODES.DEPARTMENT_WITH_PROVIDER) {
                await loadProviders(selectedDepartment.value?.id ?? null);
            } else if (bookingMode.value === BOOKING_MODES.GENERAL) {
                // No UI provider list needed — backend handles aggregation.
                providers.value = [];
            }
            // DEPARTMENT_NO_PROVIDER: providers loaded lazily after dept selection.

            // Apply pre-selected provider (provider_only / dept_with_provider only).
            if (options.preselectedProvider && showsProviderStep.value) {
                const pid      = Number(options.preselectedProvider);
                const provider = providers.value.find(p => Number(p.id) === pid);
                if (provider) selectedProvider.value = provider;
            }

            recalculateFlow();
            await loadForm(options.formOverrideId ?? null);

        } finally {
            loading.value = false;
        }
    }

    // ── Data loaders ─────────────────────────────────────────────────────────

    async function loadProviders(departmentId = null) {
        const { data, error: err } = await api.getProviders(departmentId);
        if (err) { error.value = err; return; }
        providers.value = data ?? [];
    }

    function mergeFullDays(data) {
        const days = Array.isArray(data?.full_days) ? data.full_days : [];
        const inRange = new Set(Object.keys(data?.availability ?? {}));
        fullDates.value = [
            ...fullDates.value.filter(d => !inRange.has(d)),
            ...days,
        ];
    }

    async function loadCalendarForFlow(year, month) {
        const pad      = v => String(v).padStart(2, '0');
        const from     = `${year}-${pad(month)}-01`;
        const lastDay  = new Date(year, month, 0).getDate();
        const to       = `${year}-${pad(month)}-${pad(lastDay)}`;

        let result;

        if (isGeneralMode.value) {
            // general mode — use /availability/calendar
            result = await api.getGeneralCalendar(from, to);
            if (!result.error) {
                calendar.value = { ...calendar.value, ...(result.data?.availability ?? {}) };
                mergeFullDays(result.data);
                bookingMeta.value = { ...bookingMeta.value, ...(result.data?.meta ?? {}) };
            }

        } else if (isDeptNoProvider.value && selectedDepartment.value?.id) {
            // department_no_provider — use /departments/{id}/calendar
            result = await api.getDepartmentCalendar(selectedDepartment.value.id, from, to);
            if (!result.error) {
                calendar.value = { ...calendar.value, ...(result.data?.availability ?? {}) };
                mergeFullDays(result.data);
                bookingMeta.value = { ...bookingMeta.value, ...(result.data?.meta ?? {}) };
            }

        } else if (showsProviderStep.value && selectedProvider.value?.id) {
            // provider_only or department_with_provider with a chosen provider
            result = await api.getCalendar(selectedProvider.value.id, from, to);
            if (!result.error) {
                calendar.value = { ...calendar.value, ...(result.data?.availability ?? {}) };
                mergeFullDays(result.data);
                bookingMeta.value = { ...bookingMeta.value, ...(result.data?.meta ?? {}) };
            }

        } else {
            // No selection yet or unrecognised mode — clear calendar.
            calendar.value = {};
        }

        if (result?.error) error.value = result.error;
    }

    async function loadSlotsForFlow(date) {
        loading.value = true;
        slots.value   = [];

        if (isGeneralMode.value) {
            // general — /availability/slots
            const { data, error: err } = await api.getGeneralSlots(date);
            loading.value = false;
            if (err) { error.value = err; return; }
            // getGeneralSlots already returns toArray() format from AvailabilityService.
            slots.value   = data?.slots ?? [];
            bookingMeta.value = { ...bookingMeta.value, ...(data?.meta ?? {}) };

        } else if (isDeptNoProvider.value && selectedDepartment.value?.id) {
            // department_no_provider — /departments/{id}/slots
            const { data, error: err } = await api.getDepartmentSlots(
                selectedDepartment.value.id, date
            );
            loading.value = false;
            if (err) { error.value = err; return; }
            // Slots include internal provider_id — kept for use in submitBooking.
            slots.value   = data?.slots ?? [];
            bookingMeta.value = { ...bookingMeta.value, ...(data?.meta ?? {}) };

        } else if (showsProviderStep.value && selectedProvider.value?.id) {
            // provider_only or department_with_provider — /providers/{id}/slots
            const { data, error: err } = await api.getSlots(
                selectedProvider.value.id, date
            );
            loading.value = false;
            if (err) { error.value = err; return; }
            slots.value = (data?.slots ?? []).map(s => ({
                ...s,
                provider_id: selectedProvider.value.id,
            }));
            bookingMeta.value = { ...bookingMeta.value, ...(data?.meta ?? {}) };

        } else {
            loading.value = false;
            slots.value   = [];
        }
    }

    async function loadForm(formIdOverride = null) {
        let result;
        if (formIdOverride) {
            result = await api.getFormById(formIdOverride);
        } else if (showsProviderStep.value && selectedProvider.value?.id) {
            result = await api.getForm('provider', selectedProvider.value.id);
        } else if (selectedDepartment.value?.id) {
            result = await api.getForm('department', selectedDepartment.value.id);
        } else {
            result = await api.getForm('global');
        }

        if (result.error) { error.value = result.error; form.value = null; return; }
        form.value = result.data;
    }

    // ── Submit ───────────────────────────────────────────────────────────────

    async function submitBooking() {
        loading.value = true;
        error.value   = null;

        const slotProviderId = selectedSlot.value?.provider_id ?? null;

        // provider_selected = true only when the user explicitly chose a provider.
        const providerSelected   = showsProviderStep.value && Boolean(selectedProvider.value?.id);
        const departmentSelected = showsDepartmentStep.value && Boolean(selectedDepartment.value?.id);

        // In dept_no_provider mode the slot carries an internal provider_id
        // (returned by /departments/{id}/slots). We pass it as resolved_provider_id
        // so the backend can check slot availability, but provider_id = null and
        // provider_selected = false so it is never exposed to the customer.
        const resolvedProviderId = providerSelected
            ? (selectedProvider.value?.id ?? null)
            : (slotProviderId ?? 0); // 0 = truly provider-less (general/none modes)

        const payload = {
            provider_id:          providerSelected ? resolvedProviderId : null,
            resolved_provider_id: resolvedProviderId,
            department_id:        departmentSelected ? selectedDepartment.value?.id : null,
            start_datetime:       selectedSlot.value?.datetime,
            customer_name:        formData.value.customer_name,
            customer_email:       formData.value.customer_email,
            customer_phone:       formData.value.customer_phone ?? '',
            notes:                formData.value.notes ?? '',
            form_data:            formData.value,
            selection: {
                department_selected: departmentSelected,
                // provider_selected: false in dept_no_provider mode — ensures backend
                // does not return provider_name/id to the customer in the response.
                provider_selected:   providerSelected,
            },
        };

        const { data, error: err } = await api.bookAppointment(payload);
        loading.value = false;

        if (err) { error.value = err; return false; }

        bookedAppointment.value = data;
        if (data?.payment_url) paymentUrl.value = data.payment_url;

        currentStep.value = 6;
        return true;
    }

    // ── Navigation helpers ───────────────────────────────────────────────────

    function selectDepartment(department) {
        selectedDepartment.value = department;
        selectedProvider.value   = null;
        selectedDate.value       = '';
        selectedSlot.value       = null;
        calendar.value           = {};
        bookingMeta.value        = {};

        // Load providers filtered to this department (dept_with_provider mode).
        if (showsProviderStep.value) {
            loadProviders(department?.id ?? null);
        }

        currentStep.value = showsProviderStep.value ? 2 : 3;
        loadForm();
    }

    function selectProvider(provider) {
        selectedProvider.value = provider;
        selectedDate.value     = '';
        selectedSlot.value     = null;
        calendar.value         = {};
        bookingMeta.value      = {};
        currentStep.value      = 3;
        loadForm();
    }

    function selectDate(date) {
        selectedDate.value = date;
        selectedSlot.value = null;
        currentStep.value  = 4;
        loadSlotsForFlow(date);
    }

    function selectSlot(slot) {
        selectedSlot.value = {
            ...slot,
            provider_id: slot.provider_id ?? selectedProvider.value?.id ?? null,
        };
        currentStep.value = 5;
    }

    function goBack() {
        if (currentStep.value <= 1) return;

        let nextStep = currentStep.value - 1;
        while (nextStep > 0) {
            if (nextStep === 1 && skipDepartmentStep.value) { nextStep--; continue; }
            if (nextStep === 2 && skipProviderStep.value)   { nextStep--; continue; }
            break;
        }

        if (nextStep > 0) currentStep.value = nextStep;
    }

    async function reset() {
        await init(initOptions.value ?? {});
    }

    // ── Public API ───────────────────────────────────────────────────────────

    return {
        currentStep,
        totalSteps,
        stepOffset,
        skipDepartmentStep,
        skipProviderStep,
        visualCurrentStep,
        visualTotalSteps,
        departments,
        providers,
        slots,
        form,
        calendar,
        selectedDepartment,
        selectedProvider,
        selectedDate,
        selectedSlot,
        formData,
        loading,
        error,
        bookedAppointment,
        paymentUrl,
        bookingMeta,
        bookingMode,
        i18n,
        departmentsEnabled,
        showsDepartmentStep,
        showsProviderStep,
        isDeptNoProvider,
        isGeneralMode,
        availableDates,
        fullDates,
        init,
        loadProviders,
        loadCalendarForFlow,
        loadSlotsForFlow,
        loadForm,
        submitBooking,
        selectDepartment,
        selectProvider,
        selectDate,
        selectSlot,
        goBack,
        reset,
    };
});
