import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import fs from 'node:fs/promises';
const html = await fs.readFile(new URL('../../public/waiting-room.html', import.meta.url), 'utf8');
const script = await fs.readFile(new URL('../../public/assets/admission.js', import.meta.url), 'utf8');
function setup(results) {
    const calls = [], requests = [], timers = new Map(), listeners = {};
    let serial = 0, now = 0;
    const status = {}, position = {}, retry = { addEventListener: (e, fn) => listeners[e] = fn };
    const document = { hidden: false, getElementById: id => ({ status, position, retry })[id], addEventListener: (e, fn) => listeners[e] = fn };
    vm.runInNewContext(script, {
        document, window: { addEventListener: (e, fn) => listeners[e] = fn }, location: { replace: path => calls.push(path) },
        fetch: async (url, options) => { requests.push([url, options]); const next = results.shift(); if (next instanceof Error) throw next; return { ok: true, json: async () => next }; },
        AbortController, Intl, Date: { now: () => now }, Math: { random: () => .5, min: Math.min },
        setTimeout: (fn, delay) => { timers.set(++serial, { fn, delay }); return serial; }, clearTimeout: key => timers.delete(key),
    });
    return { calls, requests, status, position, retry, listeners, document, async tick() { const [key, item] = [...timers][0]; timers.delete(key); now += item.delay; await item.fn(); } };
}
test('antrean menampilkan posisi dan masuk hanya setelah izin server, tanpa refresh formulir berulang', async () => {
    const t = setup([{ state: 'waiting', position: 12 }, { state: 'admitted' }]);
    assert.equal(t.requests.length, 0);
    await t.tick(); assert.equal(t.position.textContent, '12'); assert.deepEqual(t.calls, []);
    assert.equal(t.requests[0][0], '/antrean/status'); assert.equal(t.requests[0][1].credentials, 'same-origin');
    await t.tick(); assert.deepEqual(t.calls, ['/daftar']);
    t.listeners.online(); assert.equal(t.calls.length, 1);
    assert.match(html, /belum memesan kuota atau menjamin tiket/);
});
test('kegagalan dan keadaan paused tidak memberi izin masuk dan memakai backoff', async () => {
    const t = setup([new Error('offline'), { state: 'paused', position: 0 }, { state: 'admitted' }]);
    await t.tick(); assert.match(t.status.textContent, /Koneksi/); assert.deepEqual(t.calls, []);
    await t.tick(); assert.match(t.status.textContent, /disiapkan/); assert.deepEqual(t.calls, []);
    await t.tick(); assert.deepEqual(t.calls, ['/daftar']);
});
test('slot penuh atau jadwal tidak aktif mengembalikan peserta ke landing tanpa memanggil formulir', async () => {
    for (const state of ['full', 'held', 'sold_out', 'closed', 'scheduled', 'unavailable']) {
        const t = setup([{ state }]);
        await t.tick();
        assert.deepEqual(t.calls, ['/#pendaftaran']);
        assert.match(t.status.textContent, /Kembali/);
        t.listeners.online();
        assert.equal(t.requests.length, 1);
    }
});
