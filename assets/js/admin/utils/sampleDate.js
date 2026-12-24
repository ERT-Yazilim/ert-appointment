import { adminLocaleTag } from './adminLocale.js';
import { localIsoDate } from '../../shared/localDate.js';

/**
 * Example appointment date for previews: one week from now, in the admin
 * language.
 */
export function sampleDate() {
  const date = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000);
  const tag = adminLocaleTag();
  try {
    return new Intl.DateTimeFormat(tag, { dateStyle: 'long' }).format(date);
  } catch {
    return localIsoDate(date);
  }
}
