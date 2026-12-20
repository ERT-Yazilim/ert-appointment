/**
 * useApi — Composable for all WP REST API calls.
 *
 * Reads base URL and nonce from ertaData (localized by PHP Assets class).
 * All methods return { data, error } objects so callers handle errors explicitly.
 *
 * Availability: getCalendar(from, to), getSlots(date).
 */

import { buildRestUrl } from '../../shared/restUrl.js';

const BASE  = window.ertaData?.restUrl ?? '/wp-json/erta/v1/';
const NONCE = window.ertaData?.nonce   ?? '';

/**
 * Generic fetch wrapper with WordPress nonce header.
 * @param {string} path Route without a query string.
 * @param {RequestInit} options
 * @param {Object} params Query parameters.
 * @returns {Promise<{data: any, error: string|null}>}
 */
async function request(path, options = {}, params = {}) {
    try {
        const response = await fetch(buildRestUrl(BASE, path, params), {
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

    const getCalendar = (from, to) =>
        request('availability/calendar', {}, { from, to });

    const getSlots = (date) =>
        request('availability/slots', {}, { date });

    // ── Forms ─────────────────────────────────────────────────────────────
    // Without an ID: the default form.
    const getForm = (formId = null) => {
        const id = Number(formId || 0);
        return request(id > 0 ? `forms/${id}` : 'forms/default');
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
        request(`appointments/${id}`, {}, token ? { token } : {});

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
        getCalendar,
        getSlots,
        // Forms
        getForm,
        // Appointments
        bookAppointment,
        getAppointment,
        cancelAppointment,
        rescheduleAppointment,
        getMyAppointments,
        confirmAppointment,
    };
}
