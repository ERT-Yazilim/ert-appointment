import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

const PRETTY = 'https://example.com/wp-json/erta/v1/';
const PLAIN  = 'https://example.com/index.php?rest_route=/erta/v1/';

let requests = [];

globalThis.window = {
    location: { href: 'https://example.com/?page_id=5' },
    ertaData: { restUrl: PLAIN, nonce: 'n' },
    ertaAdminData: { restUrl: PLAIN, nonce: 'n' },
};
globalThis.fetch = async (url) => {
    requests.push(new URL(url));
    return { ok: true, status: 200, json: async () => ({}) };
};

const { buildRestUrl } = await import('../../assets/js/shared/restUrl.js');
const { useApi }       = await import('../../assets/js/frontend/composables/useApi.js');
const { useAdminApi }  = await import('../../assets/js/admin/composables/useAdminApi.js');

beforeEach(() => { requests = []; });

test('pretty permalinks: path and parameters are appended', () => {
    assert.equal(
        buildRestUrl(PRETTY, 'availability/calendar', { from: '2027-01-01', to: '2027-01-31' }),
        'https://example.com/wp-json/erta/v1/availability/calendar?from=2027-01-01&to=2027-01-31'
    );
    assert.equal(buildRestUrl(PRETTY, 'forms/default'), 'https://example.com/wp-json/erta/v1/forms/default');
});

test('plain permalinks: the path goes into rest_route, parameters stay separate', () => {
    const url = new URL(buildRestUrl(PLAIN, 'availability/calendar', { from: '2027-01-01', to: '2027-01-31' }));

    assert.equal(url.pathname, '/index.php');
    assert.equal(url.searchParams.get('rest_route'), '/erta/v1/availability/calendar');
    assert.equal(url.searchParams.get('from'), '2027-01-01');
    assert.equal(url.searchParams.get('to'), '2027-01-31');
    assert.equal(url.href.split('?').length, 2);
});

test('a query string added to the base by another plugin is kept', () => {
    assert.equal(
        buildRestUrl(`${PRETTY}?lang=de`, 'availability/slots', { date: '2027-01-01' }),
        'https://example.com/wp-json/erta/v1/availability/slots?lang=de&date=2027-01-01'
    );
});

test('a relative base works and values are encoded', () => {
    const url = new URL(buildRestUrl('/wp-json/erta/v1/', 'admin/appointments', { search: 'a&b=ç ?', page: 2, skip: null, none: undefined }));

    assert.equal(url.pathname, '/wp-json/erta/v1/admin/appointments');
    assert.deepEqual([...url.searchParams], [['search', 'a&b=ç ?'], ['page', '2']]);
});

test('booking widget requests use valid routes with plain permalinks', async () => {
    const api = useApi();
    await api.getCalendar('2027-01-01', '2027-01-31');
    await api.getSlots('2027-01-04');
    await api.getAppointment(7, 'to+ken');
    await api.getAppointment(7);

    assert.deepEqual(requests.map((u) => [...u.searchParams]), [
        [['rest_route', '/erta/v1/availability/calendar'], ['from', '2027-01-01'], ['to', '2027-01-31']],
        [['rest_route', '/erta/v1/availability/slots'], ['date', '2027-01-04']],
        [['rest_route', '/erta/v1/appointments/7'], ['token', 'to+ken']],
        [['rest_route', '/erta/v1/appointments/7']],
    ]);
});

test('admin appointment list uses a valid route with plain permalinks', async () => {
    await useAdminApi().listAppointments({ page: 1, status: 'pending' });

    assert.deepEqual([...requests[0].searchParams], [
        ['rest_route', '/erta/v1/admin/appointments'], ['page', '1'], ['status', 'pending'],
    ]);
});
