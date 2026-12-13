/**
 * Example appointment date for previews: one week from now, in the admin
 * language.
 */
export function sampleDate() {
  const date = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000);
  // WordPress locales use an underscore (en_US); Intl needs a hyphen.
  const tag = String(window.ertaAdminData?.locale || 'en-US').replace(/_/g, '-');
  try {
    return new Intl.DateTimeFormat(tag, { dateStyle: 'long' }).format(date);
  } catch {
    return date.toISOString().slice(0, 10);
  }
}
