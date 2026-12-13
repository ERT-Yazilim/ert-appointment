/**
 * useAdminApi — Admin REST API composable.
 * Extends the base API with admin-only endpoints.
 */

const BASE  = window.ertaAdminData?.restUrl ?? '/wp-json/erta/v1/';

const NONCE = window.ertaAdminData?.nonce   ?? '';

async function req(path, options = {}) {
    try {
        const res  = await fetch(`${BASE}${path}`, {
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': NONCE, ...(options.headers ?? {}) },
            ...options,
        });
        const json = await res.json();
        if (!res.ok) return { data: null, error: json?.error ?? json?.message ?? `HTTP ${res.status}` };
        return { data: json, error: null };
    } catch (e) {
        return { data: null, error: e.message };
    }
}

export function useAdminApi() {
    // ── Appointments ──────────────────────────────────────────────────────
    const listAppointments = (params = {}) => {
        const qs = new URLSearchParams(params).toString();
        return req(`admin/appointments${qs ? '?' + qs : ''}`);
    };
    const confirmAppointment   = (id)         => req(`appointments/${id}/confirm`,   { method: 'POST' });
    const unconfirmAppointment = (id)         => req(`appointments/${id}/unconfirm`, { method: 'POST' });
    const completeAppointment  = (id)         => req(`appointments/${id}/complete`,  { method: 'POST' });
    const markNoShow           = (id)         => req(`appointments/${id}/no-show`,   { method: 'POST' });
    const cancelAppointment    = (id, reason) => req(`appointments/${id}/cancel`,    { method: 'POST', body: JSON.stringify({ reason }) });
    const deleteAppointment    = (id)         => req(`appointments/${id}`,           { method: 'DELETE' });
    const rescheduleAppointment = (id, dt)    => req(`appointments/${id}/reschedule`,{ method: 'POST', body: JSON.stringify({ new_start_datetime: dt }) });
    const bulkAppointments = (action, ids)    => req('admin/appointments/bulk', { method: 'POST', body: JSON.stringify({ action, ids }) });

    // ── Settings ──────────────────────────────────────────────────────────
    const getSettings  = ()         => req('admin/settings');
    const saveSettings = (settings) => req('admin/settings', { method: 'POST', body: JSON.stringify({ settings }) });
    const repairInstallation = () => req('admin/settings/repair', { method: 'POST' });

    // ── Forms ─────────────────────────────────────────────────────────────
    const getForms    = ()     => req('admin/forms');
    const saveForm    = (data) => req('admin/forms' + (data.id ? `/${data.id}` : ''), {
        method: data.id ? 'PUT' : 'POST', body: JSON.stringify(data),
    });
    const deleteForm  = (id)   => req(`admin/forms/${id}`, { method: 'DELETE' });

    // ── Notification templates ────────────────────────────────────────────
    const getTemplates  = ()     => req('admin/notification-templates');
    const getPlaceholders = ()   => req('admin/notification-templates/placeholders');
    const saveTemplate  = (data) => req('admin/notification-templates' + (data.id ? `/${data.id}` : ''), {
        method: data.id ? 'PUT' : 'POST', body: JSON.stringify(data),
    });

    // ── Working hours ─────────────────────────────────────────────────────
    const getWorkingHours  = ()      => req('admin/working-hours');
    const saveWorkingHours = (hours) => req('admin/working-hours', { method: 'POST', body: JSON.stringify({ hours }) });

    // ── Breaks ────────────────────────────────────────────────────────────
    const getBreaks  = ()       => req('admin/breaks');
    const saveBreaks = (breaks) => req('admin/breaks', { method: 'POST', body: JSON.stringify({ breaks }) });

    // ── Special days ──────────────────────────────────────────────────────
    const getSpecialDays  = ()     => req('admin/special-days');
    const saveSpecialDays = (days) => req('admin/special-days', { method: 'POST', body: JSON.stringify({ days }) });

    return {
        listAppointments, confirmAppointment, unconfirmAppointment, completeAppointment, markNoShow, cancelAppointment, deleteAppointment, rescheduleAppointment, bulkAppointments,
        getSettings, saveSettings, repairInstallation,
        getForms, saveForm, deleteForm,
        getTemplates, getPlaceholders, saveTemplate,
        getWorkingHours, saveWorkingHours,
        getBreaks, saveBreaks,
        getSpecialDays, saveSpecialDays,
    };
}
