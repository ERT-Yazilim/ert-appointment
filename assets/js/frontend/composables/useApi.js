/**
 * useApi — Composable for all WP REST API calls.
 *
 * Reads base URL and nonce from ertaData (localized by PHP Assets class).
 * All methods return { data, error } objects so callers handle errors explicitly.
 *
 * Availability endpoints are split by booking mode:
 *
 *   provider_only / department_with_provider:
 *     getCalendar(providerId, from, to)
 *     getSlots(providerId, date)
 *
 *   general (no department, no provider shown to customer):
 *     getGeneralCalendar(from, to)
 *     getGeneralSlots(date)
 *
 *   department_no_provider (Pro):
 *     getDepartmentCalendar(departmentId, from, to)
 *     getDepartmentSlots(departmentId, date)
 */

const BASE  = window.ertaData?.restUrl ?? '/wp-json/erta/v1/';
const NONCE = window.ertaData?.nonce   ?? '';

/**
 * Generic fetch wrapper with WordPress nonce header.
 * @param {string} path
 * @param {RequestInit} options
 * @returns {Promise<{data: any, error: string|null}>}
 */
async function request(path, options = {}) {
    try {
        const response = await fetch(`${BASE}${path}`, {
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': NONCE,
                ...(options.headers ?? {}),
            },
            ...options,
        });

        const json = await response.json();

        if (!response.ok) {
            return { data: null, error: json?.message ?? `HTTP ${response.status}` };
        }

        return { data: json, error: null };
    } catch (err) {
        return { data: null, error: err.message ?? 'Network error' };
    }
}

// ─── Composable ─────────────────────────────────────────────────────────────

export function useApi() {

    // ── Departments ───────────────────────────────────────────────────────
    const getDepartments = () => request('departments');

    // ── Providers ─────────────────────────────────────────────────────────
    // For provider_only: no departmentId.
    // For department_with_provider: pass departmentId to filter by department.
    const getProviders = (departmentId = null) => {
        const qs = departmentId ? `?department_id=${departmentId}` : '';
        return request(`providers${qs}`);
    };

    // ── Availability — Provider-scoped ────────────────────────────────────
    // Used for: provider_only, department_with_provider

    const getCalendar = (providerId, from, to) =>
        request(`providers/${providerId}/calendar?from=${from}&to=${to}`);

    const getSlots = (providerId, date) =>
        request(`providers/${providerId}/slots?date=${date}`);

    // ── Availability — General mode ───────────────────────────────────────
    // Used for: general (no department, no provider in the UI flow)
    // Backend merges all providers internally.

    const getGeneralCalendar = (from, to) =>
        request(`availability/calendar?from=${from}&to=${to}`);

    const getGeneralSlots = (date) =>
        request(`availability/slots?date=${date}`);

    // ── Availability — Department mode (Pro) ──────────────────────────────
    // Used for: department_no_provider
    // Backend merges all providers in the department. Slots include an
    // internal provider_id used during booking, not shown in the UI.

    const getDepartmentCalendar = (departmentId, from, to) =>
        request(`departments/${departmentId}/calendar?from=${from}&to=${to}`);

    const getDepartmentSlots = (departmentId, date) =>
        request(`departments/${departmentId}/slots?date=${date}`);

    // ── Forms ─────────────────────────────────────────────────────────────
    const getForm = (scope = 'global', scopeId = null) => {
        const path = scopeId ? `forms/${scope}/${scopeId}` : `forms/${scope}`;
        return request(path);
    };

    const getFormById = (formId) => {
        const numericId = Number(formId || 0);
        if (!numericId) {
            return Promise.resolve({ data: null, error: 'Invalid form ID.' });
        }
        return request(`forms/id/${numericId}`);
    };

    // ── Appointments ──────────────────────────────────────────────────────
    const bookAppointment = (payload) =>
        request('appointments', {
            method: 'POST',
            body: JSON.stringify(payload),
        });

    // `token` is the signed manage link token from the appointment email; it
    // lets a customer who is not logged in act on that one appointment.
    const getAppointment = (id, token = '') =>
        request(`appointments/${id}${token ? `?token=${encodeURIComponent(token)}` : ''}`);

    const cancelAppointment = (id, reason = '', token = '') =>
        request(`appointments/${id}/cancel`, {
            method: 'PUT',
            body: JSON.stringify({ reason, ...(token ? { token } : {}) }),
        });

    // newStartDatetime: site-local "YYYY-MM-DDTHH:MM:SS", as the slot API returns it.
    const rescheduleAppointment = (id, newStartDatetime, notes = '', token = '') =>
        request(`appointments/${id}/reschedule`, {
            method: 'PUT',
            body: JSON.stringify({ new_start_datetime: newStartDatetime, notes, ...(token ? { token } : {}) }),
        });

    const getMyAppointments = () => request('my-appointments');

    const confirmAppointment = (id) =>
        request(`appointments/${id}/confirm`, { method: 'PUT' });

    return {
        // Departments & providers
        getDepartments,
        getProviders,
        // Availability — provider-scoped
        getCalendar,
        getSlots,
        // Availability — general mode
        getGeneralCalendar,
        getGeneralSlots,
        // Availability — department mode (Pro)
        getDepartmentCalendar,
        getDepartmentSlots,
        // Forms
        getForm,
        getFormById,
        // Appointments
        bookAppointment,
        getAppointment,
        cancelAppointment,
        rescheduleAppointment,
        getMyAppointments,
        confirmAppointment,
    };
}
