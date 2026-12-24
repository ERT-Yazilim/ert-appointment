// Istanbul is three hours ahead of UTC all year, so the first three hours of a
// day there still belong to the previous day in UTC.
process.env.TZ = 'Europe/Istanbul';

const { test } = await import('node:test');
const assert   = (await import('node:assert/strict')).default;
const { localIsoDate } = await import('../../assets/js/shared/localDate.js');

test('the test runs in a time zone ahead of UTC', () => {
    assert.equal(new Date('2026-12-24T22:30:00Z').getHours(), 1);
});

test('just after midnight the date is the local one, not the UTC one', () => {
    const halfPastOne = new Date('2026-12-24T22:30:00Z'); // 25 December, 01:30 in Istanbul

    assert.equal(halfPastOne.toISOString().slice(0, 10), '2026-12-24');
    assert.equal(localIsoDate(halfPastOne), '2026-12-25');
});

test('the first day of a month stays in that month', () => {
    const firstOfMonth = new Date(2026, 11, 1, 0, 30); // 1 December, 00:30 local time

    assert.equal(firstOfMonth.toISOString().slice(0, 10), '2026-11-30');
    assert.equal(localIsoDate(firstOfMonth), '2026-12-01');
});

test('later in the day both dates agree', () => {
    assert.equal(localIsoDate(new Date('2026-12-25T12:00:00Z')), '2026-12-25');
});

test('month and day are zero-padded', () => {
    assert.equal(localIsoDate(new Date(2027, 0, 5, 9, 0)), '2027-01-05');
});

test('the new year starts at local midnight', () => {
    assert.equal(localIsoDate(new Date('2026-12-31T21:00:00Z')), '2027-01-01');
});

test('without an argument it returns today', () => {
    const ymd = (d) => [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-');
    const before = ymd(new Date());
    const today  = localIsoDate();
    const after  = ymd(new Date());

    assert.ok(today === before || today === after, today); // "after" differs only if midnight passes in between
});
