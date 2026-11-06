import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const url = text => `data:text/javascript;base64,${Buffer.from(text).toString('base64')}`;
const hooksUrl = url(`let state=[],refs=[],s=0,r=0,effects=[]; export const reset=()=>{state=[];refs=[];s=0;r=0;effects=[]}; export const render=()=>{s=0;r=0}; export const useState=initial=>{const i=s++;if(!(i in state))state[i]=initial;return[state[i],v=>state[i]=v]}; export const useRef=initial=>{const i=r++;return refs[i]??=( {current:initial})}; export const useEffect=effect=>{if(!effects.length)effects.push(effect)};export const mount=()=>effects[0]();`);
const readerUrl = url(`export class BrowserQRCodeReader { async decodeFromVideoDevice(device,video,callback){return globalThis.scannerFixture.decode(device,video,callback)} }`);
const uiUrl = url(`export const Notice=({children})=>children;`);
const source = await readFile(new URL('../../resources/js/Components/Scanner.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
    .replace('import("@zxing/browser")',`import(${JSON.stringify(readerUrl)})`)
    .replace(/from (['"])([^'"]+)\1/g,(_,q,name)=>`from ${JSON.stringify(name==='react'?hooksUrl:name==='./UI'?uiUrl:pathToFileURL(require.resolve(name)).href)}`);
const {default: Scanner}=await import(url(compiled));
const hooks=await import(hooksUrl);
const token='a'.repeat(64),other='b'.repeat(64);
const flush=async()=>{for(let n=0;n<8;n++)await Promise.resolve()};
function find(tree,predicate){if(!tree||typeof tree!=='object')return null;if(Array.isArray(tree))return tree.map(t=>find(t,predicate)).find(Boolean);return predicate(tree)?tree:find(tree.props?.children,predicate)}
function setup(props={}) {
    hooks.reset();
    const events=new Map(); let decodeCallback;
    const t={calls:[],stops:0,focus:0,props:{continuous:true,onScan:async code=>t.calls.push(code),...props}};
    t.controls={stop(){t.stops++}};
    globalThis.document={addEventListener:(name,fn)=>events.set(name,fn),removeEventListener:name=>events.delete(name)};
    globalThis.scannerFixture={decode:async(device,video,callback)=>{decodeCallback=callback;return t.controls}};
    t.render=()=>{hooks.render();return Scanner(t.props)};
    let tree=t.render();
    find(tree,n=>n.type==='video').props.ref.current={};
    find(tree,n=>n.type==='input').props.ref.current={focus(options){assert.equal(options.preventScroll,true);t.focus++}};
    t.cleanup=hooks.mount();
    t.start=async()=>{await find(t.render(),n=>n.type==='button'&&n.props.type==='button').props.onClick();await flush()};
    t.see=async code=>{decodeCallback({getText:()=>code});await flush()};
    t.key=(key,{editable=false,...extra}={})=>{const event={key,target:{closest:()=>editable?{}:null},preventDefault(){this.prevented=true},...extra};events.get('keydown')?.(event);return event};
    t.input=()=>find(t.render(),n=>n.type==='input');
    t.submit=async code=>{t.input().props.onChange({target:{value:code}});await find(t.render(),n=>n.type==='form').props.onSubmit({preventDefault(){}});await flush()};
    t.events=events;
    return t;
}

test('kamera photobooth tetap aktif; QR yang tetap di depan kamera tidak dikirim berulang',async()=>{
    const t=setup();await t.start();await t.see(token);await t.see(token);
    assert.deepEqual(t.calls,[token]);assert.equal(t.stops,0);
    assert.equal(find(t.render(),n=>n.type==='video').props.className,'');
    await t.see(other);assert.deepEqual(t.calls,[token,other]);
    t.props.onScan=async code=>t.calls.push('baru:'+code);t.render();
    await t.see(token);assert.equal(t.calls.at(-1),'baru:'+token);
    const now=Date.now;try{const start=now();Date.now=()=>start+2000;await t.see(token);assert.equal(t.calls.length,4)}finally{Date.now=now}
    t.cleanup();assert.equal(t.stops,1);assert.equal(t.events.size,0);
});

test('permintaan kamera belum selesai atau disabled tidak menerima scan kedua',async()=>{
    let finish;const t=setup({onScan:code=>{t.calls.push(code);return new Promise(resolve=>finish=resolve)}});
    await t.start();await t.see(token);await t.see(other);assert.deepEqual(t.calls,[token]);
    finish();await flush();
    t.props.disabled=true;t.render();await t.see(other);assert.equal(t.calls.length,1);
    assert.equal(t.input().props.readOnly,true);
    const stop=find(t.render(),n=>n.type==='button'&&n.props.type==='button');assert.equal(stop.props.disabled,false);
    stop.props.onClick();assert.equal(t.stops,1);t.cleanup();
});

test('mode non-continuous berhenti setelah scan dan input manual tidak menutup kamera continuous',async()=>{
    const race=setup({continuous:false});await race.start();await race.see(token);assert.equal(race.stops,1);
    assert.equal(find(race.render(),n=>n.type==='video').props.className,'scanner-hidden');race.cleanup();
    const booth=setup();await booth.start();await booth.submit(other);assert.equal(booth.stops,0);assert.equal(booth.focus,1);assert.equal(booth.input().props.value,'');booth.cleanup();
});

test('scanner fisik menerima Enter/Tab di luar isian dan tidak mengambil ketikan formulir/shortcut',async()=>{
    const t=setup();for(const letter of token)t.key(letter);assert.equal(t.key('Enter').prevented,true);await flush();
    for(const letter of other)t.key(letter);assert.equal(t.key('Tab').prevented,true);await flush();
    assert.deepEqual(t.calls,[token,other]);assert.equal(t.focus,2);
    for(const letter of token)t.key(letter,{editable:true});assert.equal(t.key('Enter',{editable:true}).prevented,undefined);
    for(const letter of token)t.key(letter);t.key('c',{ctrlKey:true});t.key('Enter');
    for(const letter of token+'a')t.key(letter);t.key('Enter');await flush();assert.equal(t.calls.length,2);
    t.cleanup();
});

test('Tab pada isian mengirim kode lengkap, Enter/form mendukung paste dan validasi lokal',async()=>{
    const t=setup();let prevented=false;
    t.input().props.onKeyDown({key:'Tab',currentTarget:{value:token},preventDefault(){prevented=true}});await flush();assert.equal(prevented,true);
    t.input().props.onKeyDown({key:'Enter',currentTarget:{value:''},preventDefault(){}});await flush();assert.equal(t.calls.length,1);
    await t.submit(other);await t.submit('bukan tiket');assert.deepEqual(t.calls,[token,other]);
    assert.ok(find(t.render(),n=>typeof n.props?.children==='string'&&n.props.children.includes('64 karakter')));
    const now=Date.now;try{let at=1000;Date.now=()=>at;for(const c of token.slice(0,32))t.key(c);at+=200;for(const c of token.slice(32))t.key(c);t.key('Enter');await flush();assert.equal(t.calls.length,2)}finally{Date.now=now}
    t.cleanup();
});

test('menghentikan atau meninggalkan halaman saat kamera sedang dibuka menghentikan stream terlambat',async()=>{
    const t=setup();let resolve;
    scannerFixture.decode=()=>new Promise(done=>resolve=done);
    const starting=t.start();await flush();t.cleanup();resolve(t.controls);await starting;assert.equal(t.stops,1);assert.equal(t.calls.length,0);
});

test('kamera gagal memberi fallback, dan callback gagal dapat dicoba ulang lewat input',async()=>{
    const t=setup({onScan:async()=>{throw new Error('gagal sintetis')}});
    scannerFixture.decode=async()=>{throw new Error('izin ditolak')};await t.start();
    assert.ok(find(t.render(),n=>typeof n.props?.children==='string'&&n.props.children.includes('Kamera belum')));
    await t.submit(token);assert.ok(find(t.render(),n=>typeof n.props?.children==='string'&&n.props.children.includes('pindai ulang')));
    t.props.onScan=async code=>t.calls.push(code);t.render();await t.submit(token);assert.deepEqual(t.calls,[token]);t.cleanup();
});
