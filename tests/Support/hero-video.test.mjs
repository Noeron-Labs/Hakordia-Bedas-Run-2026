import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const dataUrl = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const hooksUrl = dataUrl(`let fixture; export const setup=value=>fixture=value; export const useRef=()=>({current:fixture.video}); export const useEffect=effect=>{fixture.effect=effect};`);
const hooks = await import(hooksUrl);
const source = await readFile(new URL('../../resources/js/Components/HeroVideo.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === 'react' ? hooksUrl : pathToFileURL(require.resolve(name)).href)}`);
const { default: HeroVideo } = await import(dataUrl(compiled));

function setup({ reduced = false, blocked = false, ready = true, hidden = false, observer = true, idle = true, enabled = true } = {}) {
    const mediaEvents = new Map(), windowEvents = new Map(), documentEvents = new Map(), videoEvents = new Map(), tasks = new Map();
    let id = 0, intersection;
    const fixture = { plays: 0, pauses: 0, loads: 0, src: '' };
    fixture.video = {
        paused: true,
        get src() { return fixture.src; }, set src(value) { fixture.loads++; fixture.src = value; },
        getAttribute() { return this.src; },
        play() { fixture.plays++; if (!blocked) this.paused = false; return blocked ? Promise.reject(new Error('autoplay ditolak')) : Promise.resolve(); },
        pause() { fixture.pauses++; this.paused = true; },
        addEventListener: (event, callback) => videoEvents.set(event, callback), removeEventListener: event => videoEvents.delete(event),
    };
    const media = { matches: reduced, addEventListener: (event, callback) => mediaEvents.set(event, callback), removeEventListener: event => mediaEvents.delete(event) };
    globalThis.document = { readyState: ready ? 'complete' : 'loading', hidden, addEventListener: (event, callback) => documentEvents.set(event, callback), removeEventListener: event => documentEvents.delete(event) };
    globalThis.window = { matchMedia: () => media, addEventListener: (event, callback) => windowEvents.set(event, callback), removeEventListener: event => windowEvents.delete(event), setTimeout: callback => { tasks.set(++id, callback); return id; }, clearTimeout: key => tasks.delete(key) };
    if (idle) { window.requestIdleCallback = window.setTimeout; window.cancelIdleCallback = window.clearTimeout; }
    if (observer) {
        globalThis.IntersectionObserver = class {
            constructor(callback) { this.callback = callback; this.disconnected = false; intersection = this; }
            observe(element) { assert.equal(element, fixture.video); }
            disconnect() { this.disconnected = true; }
        };
        window.IntersectionObserver = IntersectionObserver;
    }
    hooks.setup(fixture);
    const video = HeroVideo({ enabled });
    const stop = fixture.effect();
    return { fixture, video, tasks, media, mediaEvents, windowEvents, documentEvents, videoEvents, stop,
        see(value) { intersection.callback([{ isIntersecting: value }]); },
        loaded() { document.readyState = 'complete'; windowEvents.get('load')(); },
        flush() { const callbacks = [...tasks.values()]; tasks.clear(); callbacks.forEach(callback => callback()); },
        get intersection() { return intersection; },
    };
}

test('mode lonjakan trafik mempertahankan poster tanpa mengunduh video atau memasang listener', () => {
    const t = setup({ enabled: false });
    t.flush();
    assert.equal(t.fixture.loads, 0);
    assert.equal(t.fixture.plays, 0);
    assert.equal(t.video.props.poster, '/assets/hero-poster.webp');
    assert.equal(t.tasks.size, 0);
    assert.equal(t.stop, undefined);
    for (const events of [t.windowEvents, t.documentEvents, t.mediaEvents, t.videoEvents]) assert.equal(events.size, 0);
});

test('poster dan konten awal didahulukan; video hanya mulai saat hero terlihat dan waktu idle tersedia', () => {
    const t = setup({ ready: false });
    t.see(true);
    assert.equal(t.tasks.size, 0);
    assert.equal(t.fixture.loads, 0);
    t.loaded();
    assert.equal(t.tasks.size, 1);
    assert.equal(t.fixture.loads, 0);
    t.flush();
    assert.equal(t.fixture.video.src, '/assets/hero-event.mp4');
    assert.equal(t.fixture.plays, 1);
    assert.equal(t.video.props.muted, true);
    assert.equal(t.video.props.autoPlay, undefined);
    assert.equal(t.video.props.preload, 'none');
    t.stop();
});

test('hero di luar layar dan tab tersembunyi menjeda video, lalu melanjutkan buffer yang sama', () => {
    const t = setup();
    t.flush();
    assert.equal(t.fixture.loads, 0);
    t.see(true); t.flush();
    t.see(false);
    assert.equal(t.fixture.video.paused, true);
    t.see(true);
    document.hidden = true; t.documentEvents.get('visibilitychange')();
    assert.equal(t.fixture.video.paused, true);
    document.hidden = false; t.documentEvents.get('visibilitychange')();
    assert.equal(t.fixture.video.paused, false);
    assert.equal(t.fixture.loads, 1);
    assert.equal(t.fixture.plays, 3);
    t.stop();
});

test('reduced motion hanya menampilkan poster dan tugas tertunda dibatalkan saat hero ditinggalkan', () => {
    const t = setup({ reduced: true });
    t.see(true); t.flush();
    assert.equal(t.fixture.loads, 0);
    t.media.matches = false; t.mediaEvents.get('change')();
    assert.equal(t.tasks.size, 1);
    t.see(false);
    assert.equal(t.tasks.size, 0);
    t.flush();
    assert.equal(t.fixture.loads, 0);
    t.see(true); t.flush();
    t.media.matches = true; t.mediaEvents.get('change')();
    assert.equal(t.fixture.video.paused, true);
    t.stop();
});

test('autoplay ditolak dan video gagal tidak merusak halaman atau mengulang unduhan', async () => {
    const t = setup({ blocked: true });
    t.see(true); t.flush();
    await Promise.resolve();
    assert.equal(t.fixture.plays, 1);
    t.videoEvents.get('error')();
    t.see(false); t.see(true); t.flush();
    assert.equal(t.fixture.plays, 1);
    assert.equal(t.fixture.loads, 1);
    assert.equal(t.video.props.poster, '/assets/hero-poster.webp');
    t.stop();
});

test('cleanup membatalkan tugas dan melepas seluruh observer/listener, termasuk callback terlambat', () => {
    const t = setup();
    t.see(true);
    const late = [...t.tasks.values()][0];
    t.stop(); late();
    assert.equal(t.fixture.loads, 0);
    assert.equal(t.tasks.size, 0);
    assert.equal(t.intersection.disconnected, true);
    for (const events of [t.windowEvents, t.documentEvents, t.mediaEvents, t.videoEvents]) assert.equal(events.size, 0);
});

test('browser tanpa idle callback/observer tetap dapat memutar video dengan fallback timer', () => {
    const t = setup({ observer: false, idle: false });
    assert.equal(t.fixture.loads, 0);
    t.flush();
    assert.equal(t.fixture.loads, 1);
    assert.equal(t.fixture.plays, 1);
    t.stop();
});
