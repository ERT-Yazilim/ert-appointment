/**
 * A calendar date as YYYY-MM-DD, read from the browser's own clock.
 *
 * Date#toISOString() gives the date in UTC. East of UTC that is still
 * yesterday for the first hours after midnight (three hours in Turkey),
 * so "today" must never be taken from it.
 *
 * @param {Date} [date] Defaults to now.
 * @returns {string}
 */
export function localIsoDate(date = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}
