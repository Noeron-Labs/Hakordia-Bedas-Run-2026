import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const dataUrl = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const hooksUrl = dataUrl(`let fixture;
    export const setup=value=>fixture=value;
    export const useRef=()=>({current:fixture.video});
    export const useState=()=>[fixture.playing,value=>{fixture.state=value}];
    export const useEffect=effect=>{fixture.effect=effect};`);
const hooks = await import(hooksUrl);
const source = await readFile(new URL('../../resources/js/Components/HeroVideo.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === 'react' ? hooksUrl : pathToFileURL(require.resolve(name)).href)}`);
const { default: HeroVideo } = await import(dataUrl(compiled));

function setup({ reduced = false, playing = false, blocked = false } = {}) {
    const listeners = new Map();
    const media = { matches: reduced, addEventListener: (event, callback) => listeners.set(event, callback), removeEventListener: event => listeners.delete(event) };
    const fixture = { playing, state: null, plays: 0, pauses: 0 };
    fixture.video = {
        src: '',
        getAttribute() { return this.src; },
        play() { fixture.plays++; return blocked ? Promise.reject(new Error('autoplay ditolak')) : Promise.resolve(); },
        pause() { fixture.pauses++; },
    };
    globalThis.window = { matchMedia: query => { assert.equal(query, '(prefers-reduced-motion: reduce)'); return media; } };
    hooks.setup(fixture);
    const element = HeroVideo();
    const video = element.props.children;
    const stop = fixture.effect();
    return { fixture, media, listeners, video, stop };
}

test('video dimuat tanpa suara, status mengikuti pemutaran dan cleanup melepas listener', () => {
    const t = setup({ playing: true });
    assert.equal(t.fixture.video.src, '/assets/hero-event.mp4');
    assert.equal(t.fixture.plays, 1);
    assert.equal(t.video.props.muted, true);
    t.video.props.onPlay();
    assert.equal(t.fixture.state, true);
    t.video.props.onPause();
    assert.equal(t.fixture.state, false);
    t.stop();
    assert.equal(t.listeners.size, 0);
    assert.equal(t.fixture.pauses, 1);
});

test('reduced motion tidak memuat video; perubahan preferensi dapat memulai pemutaran', () => {
    const t = setup({ reduced: true });
    assert.equal(t.fixture.video.src, '');
    assert.equal(t.fixture.plays, 0);
    t.media.matches = false;
    t.listeners.get('change')();
    assert.equal(t.fixture.video.src, '/assets/hero-event.mp4');
    assert.equal(t.fixture.plays, 1);
    t.stop();
});

test('perubahan preferensi mengendalikan video dan penolakan autoplay tidak merusak halaman', async () => {
    const t = setup({ blocked: true });
    await Promise.resolve();
    assert.equal(t.fixture.state, false);
    t.media.matches = true;
    t.listeners.get('change')();
    assert.equal(t.fixture.pauses, 1);
    t.media.matches = false;
    t.listeners.get('change')();
    await Promise.resolve();
    assert.equal(t.fixture.plays, 2);
    assert.equal(t.fixture.state, false);
    t.stop();
});
