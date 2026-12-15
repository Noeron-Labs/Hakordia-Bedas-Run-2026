import assert from 'node:assert/strict';
import test from 'node:test';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';
const require = createRequire(import.meta.url);
const url = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const hookUrl = url(`let slots=[],index=0;
 export const reset=()=>{slots=[];index=0};export const start=()=>{index=0};
 export const useState=initial=>{const i=index++;if(!(i in slots))slots[i]=initial;return[slots[i],value=>{slots[i]=typeof value==='function'?value(slots[i]):value}]};
 export const useEffect=(effect,deps)=>{const i=index++;const old=slots[i];if(!old||deps.some((v,n)=>!Object.is(v,old.deps[n])))slots[i]={deps,effect,cleanup:old?.cleanup,changed:true}};
 export const commit=()=>{for(const s of slots)if(s?.changed){s.changed=false;s.cleanup?.();s.cleanup=s.effect()}};
 export const unmount=()=>{for(const s of slots)s?.cleanup?.()};`);
const inertiaUrl = url(`let component='Home';export const setup=v=>component=v;export const usePage=()=>({component});`);
const source = await readFile(new URL('../../resources/js/Components/LandingAdmission.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } }).outputText.replace(/from (['"])([^'"]+)\1/g, (_, q, name) => `from ${JSON.stringify(name === 'react' ? hookUrl : name === '@inertiajs/react' ? inertiaUrl : pathToFileURL(require.resolve(name)).href)}`);
const Component = (await import(url(compiled))).default;
const hooks = await import(hookUrl), inertia = await import(inertiaUrl);
const flush = async () => { for (let i=0;i<8;i++) await Promise.resolve(); };
function setup(t, results, cookie = 'hakordia_outside=1', page = 'Home') {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout', 'setInterval'], now: 100000 });
    const requests = [], locations = [], listeners = {};
    globalThis.document = { cookie, hidden: false, addEventListener: (e,f) => listeners[e]=f, removeEventListener: e => delete listeners[e] };
    globalThis.window = { setTimeout, setInterval, addEventListener: (e,f) => listeners[e]=f, removeEventListener: e => delete listeners[e], location: { replace: p => locations.push(p) } };
    globalThis.fetch = async (path, options) => { requests.push({ path, options }); const value=results.shift(); if(value instanceof Error)throw value;return{ok:true,json:async()=>value}; };
    hooks.reset();inertia.setup(page);
    const render = () => { hooks.start();const tree=Component({children:createElement('div',null,'Status normal')});hooks.commit();return renderToStaticMarkup(tree); };
    t.after(()=>{hooks.unmount();delete globalThis.window;delete globalThis.document;delete globalThis.fetch;});
    return { requests, locations, listeners, render };
}
test('pengunjung biasa dan halaman selain Home tidak membuat permintaan antrean', async t => {
    const f=setup(t, [], '');assert.match(f.render(),/Status normal/);await flush();assert.equal(f.requests.length,0);
    hooks.unmount();hooks.reset();inertia.setup('Register');document.cookie='hakordia_outside=1';f.render();await flush();assert.equal(f.requests.length,0);
});
test('pesan persis, countdown mengikuti server, dan percobaan hanya setelah jeda', async t => {
    const f=setup(t,[{state:'full',retry_after:52},{state:'waiting',position:1}]);f.render();await flush();
    let html=f.render();assert.match(html,/Antrean Sedang Penuh/);
    assert.match(html,/<p class="launch-message">Mohon tetap berada di halaman ini dan jangan menutup atau me-refresh halaman\. Saat ini antrean sedang mencapai kapasitas maksimum\.<\/p>/);
    assert.match(html,/<p class="launch-message">Mohon bersabar, sistem akan secara otomatis memasukkan Anda ke dalam antrean apabila tersedia kapasitas\.<\/p>/);
    assert.match(html,/00:52/);
    assert.equal(f.requests[0].path,'/antrean/pulihkan');assert.equal(f.requests[0].options.credentials,'same-origin');
    t.mock.timers.tick(51000);await flush();assert.equal(f.requests.length,1);
    t.mock.timers.tick(1000);await flush();assert.deepEqual(f.locations,['/waiting-room.html']);
});
test('refresh menampilkan sisa cooldown server dan tidak mempercepat masuk', async t => {
    const f=setup(t,[{state:'full',retry_after:17},{state:'admitted'}]);f.render();await flush();assert.match(f.render(),/00:17/);
    f.listeners.online();await flush();assert.equal(f.requests.length,1);
    t.mock.timers.tick(17000);await flush();assert.deepEqual(f.locations,['/daftar']);
});
test('tiket habis atau tanda menunggu palsu menghentikan percobaan otomatis', async t => {
    const f=setup(t,[{state:'sold_out'}]);f.render();await flush();assert.match(f.render(),/Status normal/);
    t.mock.timers.tick(120000);await flush();assert.equal(f.requests.length,1);assert.deepEqual(f.locations,[]);
});
test('permintaan lambat dibatalkan dan percobaan berikutnya memakai signal baru', async t => {
    const f=setup(t,[new Error('network'),{state:'full',retry_after:45}]);f.render();await flush();
    t.mock.timers.tick(61000);await flush();assert.equal(f.requests.length,2);
    assert.notEqual(f.requests[0].options.signal,f.requests[1].options.signal);assert.equal(f.requests[1].options.signal.aborted,false);
});
