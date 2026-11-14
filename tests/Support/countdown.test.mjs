import assert from 'node:assert/strict';
import test from 'node:test';
import { registrationStatus, registrationRefreshDelay } from '../../resources/js/lib/registration.ts';

const now = Date.parse('2026-12-01T01:00:00Z');
const option = (overrides = {}) => ({ id: 1, batch: 'Batch Uji', activity: 'Fun Run 5K', participant_type: 'Umum',
    state: 'scheduled', opens_at: '2026-12-01T02:00:00Z', closes_at: '2026-12-01T05:00:00Z', issued: 0, held: 0, available: 10, ...overrides });

test('polling tersebar, memakai backoff saat gagal, dan batas jadwal tetap diperiksa', () => {
    assert.equal(registrationRefreshDelay(false, false, null, now, 0), 30000);
    assert.equal(registrationRefreshDelay(false, false, null, now, 0.999), 34995);
    assert.equal(registrationRefreshDelay(false, true, null, now, 0), 3000);
    assert.equal(registrationRefreshDelay(true, true, null, now, 0), 45000);
    assert.equal(registrationRefreshDelay(false, false, now + 500, now, 0.5), 3500);
});

test('jadwal kosong tidak menyediakan tombol daftar', () => {
    const status = registrationStatus([], now);
    assert.equal(status.state, 'unscheduled');
    assert.equal(status.canRegister, false);
    assert.equal(status.upcoming, undefined);
});

test('instansi Umum belum siap tidak membuka pendaftaran atau countdown palsu', () => {
    const status = registrationStatus([option({ state: 'unavailable', available: 0 })], now);
    assert.equal(status.state, 'unavailable');
    assert.equal(status.canRegister, false);
    assert.equal(status.upcoming, undefined);
});

test('countdown memilih jadwal terdekat, bukan urutan alokasi', () => {
    const status = registrationStatus([option({ id: 2, opens_at: '2026-12-01T03:00:00Z' }), option()], now);
    assert.equal(status.upcoming.id, 1);
    assert.equal(status.nextTransition, Date.parse('2026-12-01T02:00:00Z'));
    assert.equal(status.canRegister, false);
});

test('hitungan nol menunggu konfirmasi status server dan tidak membuka tombol sendiri', () => {
    for (const time of [Date.parse('2026-12-01T02:00:00Z'), Date.parse('2026-12-01T02:00:01Z')]) {
        const status = registrationStatus([option()], time);
        assert.equal(status.needsRefresh, true);
        assert.equal(status.canRegister, false);
    }
});

test('batch terbuka mendapat prioritas terhadap countdown batch berikutnya', () => {
    const status = registrationStatus([option(), option({ id: 2, state: 'open', opens_at: '2026-12-01T00:00:00Z' })], now);
    assert.equal(status.canRegister, true);
    assert.equal(status.upcoming, undefined);
});

test('tombol dari status lama dihentikan tepat pada batas penutupan', () => {
    const status = registrationStatus([option({ state: 'open', opens_at: '2026-12-01T00:00:00Z' })], Date.parse('2026-12-01T05:00:00Z'));
    assert.equal(status.canRegister, false);
    assert.equal(status.needsRefresh, true);
});

test('batch ditutup meskipun jadwalnya mendatang tidak menjadi countdown', () => {
    const status = registrationStatus([option({ state: 'closed' })], now);
    assert.equal(status.state, 'closed');
    assert.equal(status.upcoming, undefined);
    assert.equal(status.canRegister, false);
});

test('slot ditahan dibedakan dari kuota habis dan bisa menampilkan jadwal berikutnya', () => {
    const held = option({ state: 'held', opens_at: '2026-12-01T00:00:00Z', available: 0, held: 10 });
    const status = registrationStatus([held, option({ id: 2 })], now);
    assert.equal(status.state, 'held');
    assert.equal(status.upcoming.id, 2);
    assert.equal(status.canRegister, false);
    assert.equal(registrationStatus([option({ state: 'sold_out', available: 0, issued: 10 })], now).state, 'sold_out');
});
