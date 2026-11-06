import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import ts from 'typescript';

const source = await readFile(new URL('../../resources/js/lib/storyMotion.ts', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext } }).outputText;
const { watchStory } = await import(`data:text/javascript;base64,${Buffer.from(compiled).toString('base64')}`);

function setup(reduced = false) {
    const events = new Map(), mediaEvents = new Map(), frames = new Map(), log = [];
    let sequence = 0, observer;
    const media = { matches: reduced, addEventListener: (key, fn) => mediaEvents.set(key, fn), removeEventListener: key => mediaEvents.delete(key) };
    const nodes = ['tentang', 'aktivitas'].map((id, i) => ({
        dataset: { scene: id }, classes: new Set(), values: new Map(),
        getBoundingClientRect() { log.push('read'); return { top: i * 400, height: 800 }; },
        classList: { add(name) { nodes[i].classes.add(name); }, toggle(name, enabled) { if (enabled) nodes[i].classes.add(name); else nodes[i].classes.delete(name); } },
        style: { setProperty(name, value) { log.push('write'); nodes[i].values.set(name, value); }, removeProperty(name) { nodes[i].values.delete(name); } },
    }));
    globalThis.IntersectionObserver = class {
        constructor(callback) { this.callback = callback; this.observed = []; this.disconnected = false; observer = this; }
        observe(node) { this.observed.push(node); }
        unobserve(node) { this.observed = this.observed.filter(item => item !== node); }
        disconnect() { this.disconnected = true; }
    };
    globalThis.window = { IntersectionObserver, innerHeight: 800, matchMedia: () => media, addEventListener: (key, fn) => events.set(key, fn), removeEventListener: key => events.delete(key) };
    globalThis.requestAnimationFrame = fn => { frames.set(++sequence, fn); return sequence; };
    globalThis.cancelAnimationFrame = id => frames.delete(id);
    const reveal = { dataset: {}, classes: new Set(), classList: { add(name) { reveal.classes.add(name); } } };
    const root = { dataset: {}, querySelectorAll: selector => selector === '[data-scene]' ? nodes : [reveal] };
    const stop = watchStory(root);
    return { root, nodes, media, mediaEvents, events, frames, observer, log, reveal, stop, flush() { const tasks = [...frames.values()]; frames.clear(); tasks.forEach(fn => fn()); } };
}

test('scroll bebas memperbarui bagian terlihat dan dibatasi satu frame', () => {
    const t = setup();
    t.observer.callback(t.nodes.map((target, i) => ({ target, isIntersecting: true, intersectionRatio: i ? .8 : .2 })));
    t.events.get('scroll')(); t.events.get('scroll')();
    assert.equal(t.frames.size, 1);
    t.flush();
    assert.deepEqual(t.log, ['read', 'read', 'write', 'write']);
    assert.equal(t.nodes[1].values.get('--scene-progress'), '-0.500');
    t.observer.callback([{ target: t.nodes[0], isIntersecting: false, intersectionRatio: 0 }]);
    t.log.length = 0; t.flush();
    assert.deepEqual(t.log, ['read', 'write']);
    t.stop();
});

test('reduced motion menonaktifkan parallax dan bisa diubah saat halaman terbuka', () => {
    const t = setup(true);
    t.observer.callback([{ target: t.nodes[0], isIntersecting: true, intersectionRatio: 1 }]);
    t.events.get('scroll')();
    assert.equal(t.root.dataset.motion, 'off');
    assert.equal(t.frames.size, 0);
    t.media.matches = false; t.mediaEvents.get('change')(); t.flush();
    assert.equal(t.root.dataset.motion, 'on');
    assert.ok(t.nodes[0].values.has('--scene-progress'));
    t.media.matches = true; t.mediaEvents.get('change')();
    assert.equal(t.root.dataset.motion, 'off');
    assert.equal(t.nodes[0].values.size, 0);
    t.stop();
});

test('unmount melepas observer, listener dan frame; browser tanpa observer memakai konten biasa', () => {
    const t = setup();
    t.stop();
    assert.equal(t.observer.disconnected, true);
    assert.equal(t.events.size, 0);
    assert.equal(t.mediaEvents.size, 0);
    assert.equal(t.frames.size, 0);
    assert.equal(t.root.dataset.motion, undefined);
    globalThis.window = {};
    assert.doesNotThrow(() => watchStory(t.root)());
    assert.doesNotThrow(() => watchStory(null)());
});

test('elemen masuk ditampilkan sekali dan dilepas dari observer tanpa ikut loop parallax', () => {
    const t = setup();
    assert.ok(t.observer.observed.includes(t.reveal));
    t.observer.callback([{ target: t.reveal, isIntersecting: true }]);
    assert.ok(t.reveal.classes.has('is-revealed'));
    assert.ok(!t.observer.observed.includes(t.reveal));
    t.flush();
    assert.deepEqual(t.log, []);
    t.stop();
});
