/**
 * Admin locale helpers. The admin screens follow the WordPress user's
 * language (determine_locale()), never the browser's.
 */

/**
 * BCP 47 tag of the admin language: WordPress uses an underscore (en_US),
 * Intl needs a hyphen (en-US).
 */
export function adminLocaleTag() {
  return String(window.ertaAdminData?.locale || 'en-US').replace(/_/g, '-');
}

/**
 * Formats an appointment date and time, e.g. "Dec 28, 2026, 10:00 AM".
 */
export function formatDateTime(value) {
  if (!value) return '';
  const date = new Date(value);
  const options = { dateStyle: 'medium', timeStyle: 'short' };
  try {
    return date.toLocaleString(adminLocaleTag(), options);
  } catch {
    return date.toLocaleString('en-US', options);
  }
}
