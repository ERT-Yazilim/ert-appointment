/**
 * Builds REST API URLs from the base that rest_url() returns.
 *
 * The base has two shapes, depending on the permalink settings:
 *   https://example.com/wp-json/erta/v1/
 *   https://example.com/index.php?rest_route=/erta/v1/   ("Plain")
 *
 * In the second one the route is a query parameter, so the path has to be
 * added to that parameter and the request's own parameters follow with "&".
 */

/**
 * @param {string} base   Value of rest_url( 'erta/v1/' ).
 * @param {string} path   Route below the base, without a query string.
 * @param {Object} params Query parameters; null and undefined are left out.
 * @returns {string}
 */
export function buildRestUrl(base, path, params = {}) {
    const url   = new URL(base, window.location.href);
    const route = url.searchParams.get('rest_route');

    if (route !== null) {
        url.searchParams.set('rest_route', joinPath(route, path));
    } else {
        url.pathname = joinPath(url.pathname, path);
    }

    for (const [key, value] of Object.entries(params)) {
        if (value !== null && value !== undefined) {
            url.searchParams.set(key, String(value));
        }
    }

    return url.toString();
}

function joinPath(base, path) {
    return `${base.replace(/\/+$/, '')}/${path.replace(/^\/+/, '')}`;
}
