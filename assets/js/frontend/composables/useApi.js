/**
 * useApi — Composable for all WP REST API calls.
 *
 * Reads base URL and nonce from ertaData (localized by PHP Assets class).
 * All methods return { data, error } objects so callers handle errors explicitly.
 *
 * Availability: getGeneralCalendar(from, to), getGeneralSlots(date).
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

    // ── Availability ──────────────────────────────────────────────────────

    const getGeneralCalendar = (from, to) =>
        request(`availability/calendar?from=${from}&to=${to}`);

    const getGeneralSlots = (date) =>
        request(`availability/slots?date=${date}`);

    // Slots from a REST path (relative to erta/v1/) given by the API itself,
    // e.g. an appointment's reschedule_slots_path.
    const getSlotsAt = (path, date) => {
        const clean = String(path || '').replace(/^\/+/, '');
        if (!/^[a-z0-9_\-\/]+$/i.test(clean)) {
            return Promise.resolve({ data: null, error: 'Invalid path.' });
        }
        return request(`${clean}?date=${encodeURIComponent(date)}`);
    };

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
        // Availability
        getGeneralCalendar,
        getGeneralSlots,
        getSlotsAt,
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
