import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const source = await readFile(new URL('../../resources/js/lib/landingLoad.ts', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext } }).outputText;
const { prepareLanding } = await import(`data:text/javascript;base64,${Buffer.from(compiled).toString('base64')}`);
const partial = await readFile(new URL('../../resources/views/partials/landing-preloader.blade.php', import.meta.url), 'utf8');
const script = partial.match(/<script>([\s\S]*?)<\/script>/)[1];
const flush = () => new Promise(resolve => setImmediate(resolve));

function deferred() {
    let resolve, reject;
    const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
    return { promise, resolve, reject };
}

function setupImages(loader = true, fonts = Promise.resolve(), withHeader = false) {
    const logo = deferred(), poster = deferred(), listeners = new Map(), events = [];
    const headerLogo = deferred(), headerListeners = new Map();
    let header = null;
    class ImageMock {
        dataset = {};
        complete = false;
        decode() { return poster.promise; }
    }
    globalThis.HTMLImageElement = ImageMock;
    const downloads = [];
    globalThis.Image = class extends ImageMock {
        set src(value) { downloads.push(value); }
    };
    globalThis.document = {
        fonts: { ready: fonts },
        querySelector: () => header,
        getElementById: () => loader ? {} : null,
        dispatchEvent: event => events.push(event.type),
    };
    const cached = new ImageMock(); cached.complete = true;
    const pending = new ImageMock();
    const root = {
        dataset: {},
        querySelectorAll: () => [cached, pending],
        querySelector: () => ({ decode: () => logo.promise }),
        addEventListener: (name, callback, capture) => { assert.equal(capture, true); listeners.set(name, callback); },
        removeEventListener: (name, callback, capture) => { assert.equal(capture, true); assert.equal(listeners.get(name), callback); listeners.delete(name); },
    };
    const headerImage = new ImageMock();
    headerImage.decode = () => headerLogo.promise;
    if (withHeader) header = {
        dataset: {},
        querySelectorAll: () => [headerImage],
        querySelector: () => headerImage,
        addEventListener: (name, callback) => headerListeners.set(name, callback),
        removeEventListener: name => headerListeners.delete(name),
    };
    const stop = prepareLanding(root);
    return { logo, poster, root, events, listeners, downloads, cached, pending, ImageMock, stop, header, headerImage, headerLogo, headerListeners };
}

test('loader menunggu logo dan poster hero, lalu selesai tanpa menunggu gambar lazy atau video', async () => {
    const t = setupImages();
    assert.deepEqual(t.downloads, ['/assets/hero-poster.webp']);
    t.logo.resolve(); await flush();
    assert.deepEqual(t.events, []);
    t.poster.resolve(); await flush();
    assert.deepEqual(t.events, ['hakordia:landing-ready']);
    assert.equal(t.pending.dataset.loaded, undefined);
    t.stop();
});

test('loader menunggu font utama siap setelah gambar hero, kegagalan font tidak mengunci halaman', async () => {
    for (const failed of [false, true]) {
        const fonts = deferred();
        const t = setupImages(true, fonts.promise);
        t.logo.resolve(); t.poster.resolve(); await flush();
        assert.deepEqual(t.events, []);
        if (failed) fonts.reject(new Error('font gagal'));
        else fonts.resolve();
        await flush();
        assert.deepEqual(t.events, ['hakordia:landing-ready']);
        t.stop();
    }
});

test('logo navbar ikut ditunggu dan skeleton/listener header dibersihkan saat navigasi', async () => {
    const t = setupImages(true, Promise.resolve(), true);
    assert.equal(t.header.dataset.images, 'on');
    t.logo.resolve(); t.poster.resolve(); await flush();
    assert.deepEqual(t.events, []);
    t.headerListeners.get('load')({ target: t.headerImage });
    assert.equal(t.headerImage.dataset.loaded, 'true');
    t.headerLogo.resolve(); await flush();
    assert.deepEqual(t.events, ['hakordia:landing-ready']);
    t.stop();
    assert.equal(t.header.dataset.images, undefined);
    assert.equal(t.headerListeners.size, 0);
});

test('kegagalan salah satu gambar hero tetap menyelesaikan loader', async () => {
    const t = setupImages();
    t.logo.reject(new Error('gambar gagal'));
    t.poster.resolve(); await flush();
    assert.deepEqual(t.events, ['hakordia:landing-ready']);
    t.stop();
});

test('gambar cache, gambar baru saat ganti kategori dan gambar gagal tetap terlihat serta cleanup melepas listener', async () => {
    const t = setupImages(false);
    assert.equal(t.root.dataset.images, 'on');
    assert.equal(t.cached.dataset.loaded, 'true');
    assert.equal(t.pending.dataset.loaded, undefined);
    t.listeners.get('load')({ target: t.pending });
    assert.equal(t.pending.dataset.loaded, 'true');
    const replacement = new t.ImageMock();
    t.listeners.get('error')({ target: replacement });
    assert.equal(replacement.dataset.loaded, 'true');
    t.listeners.get('load')({ target: {} });
    assert.deepEqual(t.downloads, []);
    assert.deepEqual(t.events, []);
    t.stop();
    assert.equal(t.root.dataset.images, undefined);
    assert.equal(t.listeners.size, 0);
    assert.deepEqual(t.events, ['hakordia:landing-ready']);
});

test('navigasi sebelum hero siap menutup loader sekali dan mengabaikan callback gambar terlambat', async () => {
    const t = setupImages();
    t.stop();
    t.logo.resolve(); t.poster.resolve(); await flush();
    assert.deepEqual(t.events, ['hakordia:landing-ready']);
    assert.equal(typeof prepareLanding(null), 'function');
});

function setupOverlay() {
    const listeners = new Map(), timers = new Map(), classes = new Set();
    let sequence = 0, removed = 0;
    const content = { inert: false, setAttribute() {}, removeAttribute() {} };
    const loader = { hidden: true, dataset: {}, setAttribute() {}, remove() { removed++; } };
    const document = {
        getElementById: id => id === 'app' ? content : loader,
        documentElement: { classList: { add: name => classes.add(name), remove: name => classes.delete(name) } },
        addEventListener: (name, callback) => listeners.set(name, callback),
        removeEventListener: name => listeners.delete(name),
    };
    const window = {
        setTimeout: (callback, delay) => { timers.set(++sequence, { callback, delay }); return sequence; },
        clearTimeout: id => timers.delete(id),
    };
    vm.runInNewContext(script, { document, window });
    return { listeners, timers, classes, content, loader, get removed() { return removed; },
        run(delay) {
            for (const [id, task] of [...timers]) if (task.delay === delay) { timers.delete(id); task.callback(); }
        },
    };
}

test('overlay melepas keyboard dan scroll segera setelah hero siap tanpa durasi minimum buatan', () => {
    const t = setupOverlay();
    assert.equal(t.loader.hidden, false);
    assert.equal(t.content.inert, true);
    assert.equal(t.classes.has('landing-loading'), true);
    const ready = t.listeners.get('hakordia:landing-ready');
    ready(); ready();
    assert.equal(t.loader.dataset.ready, 'true');
    assert.equal(t.content.inert, false);
    assert.equal(t.classes.size, 0);
    assert.equal(t.listeners.size, 0);
    assert.equal([...t.timers.values()].some(task => task.delay === 4500), false);
    t.run(200);
    assert.equal(t.removed, 1);
});

test('bundle JavaScript gagal atau gambar lambat tetap melepas loader setelah 4,5 detik', async () => {
    const t = setupOverlay();
    t.run(4500); t.run(200);
    assert.equal(t.removed, 1);
    assert.equal(t.content.inert, false);
    assert.equal(t.classes.size, 0);
    assert.equal(t.listeners.size, 0);
    assert.match(partial, /aria-live="polite" hidden/);
    assert.match(partial, /prefers-reduced-motion: reduce/);
    assert.match(partial, /animation: none/);
    const blade = await readFile(new URL('../../resources/views/app.blade.php', import.meta.url), 'utf8');
    assert.match(blade, /\$page\['component'\].*=== 'Home'/);
    assert.match(blade, /preload.*hero-poster.webp/);
});
