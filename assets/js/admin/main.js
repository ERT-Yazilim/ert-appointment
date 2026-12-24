/**
 * ERT Appointment — Admin SPA Entry Point
 *
 * The loader imports this file as admin.js?ver=…, so nothing else may import
 * it: a page chunk that imported "../admin.js" without the query would load a
 * second copy, which mounted a second app over the first one. Keeping the
 * entry empty puts all shared code in hashed chunks, which every chunk
 * imports by the same URL.
 */

import('./bootstrap.js');
