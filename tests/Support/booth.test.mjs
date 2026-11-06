import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import ts from 'typescript';

const require=createRequire(import.meta.url),url=code=>`data:text/javascript;base64,${Buffer.from(code).toString('base64')}`;
const react=pathToFileURL(require.resolve('react')).href;
const hooksUrl=url(`let state=[],refs=[],s=0,r=0,effect;export const reset=()=>{state=[];refs=[];s=0;r=0;effect=null};export const render=()=>{s=0;r=0};export const useState=initial=>{const i=s++;if(!(i in state))state[i]=initial;return[state[i],v=>state[i]=v]};export const useRef=initial=>{const i=r++;return refs[i]??={current:initial}};export const useEffect=fn=>effect=fn;export const mount=()=>effect();`);
const uiUrl=url(`import {createElement as h} from ${JSON.stringify(react)};let handler;export const setup=fn=>handler=fn;export const api=(...args)=>handler(...args);export const Notice=({children})=>h('aside',null,children);export const StaffLayout=({children})=>h('main',null,children);`);
const scannerUrl=url(`export default function Scanner(){return null}`);
const source=await readFile(new URL('../../resources/js/Pages/Booth.tsx',import.meta.url),'utf8');
const compiled=ts.transpileModule(source,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText.replace(/from (['"])([^'"]+)\1/g,(_,q,name)=>`from ${JSON.stringify(name==='react'?hooksUrl:name==='../Components/UI'?uiUrl:name==='../Components/Scanner'?scannerUrl:pathToFileURL(require.resolve(name)).href)}`);
const {default:Booth}=await import(url(compiled)),hooks=await import(hooksUrl),ui=await import(uiUrl);
function find(tree,predicate){if(!tree||typeof tree!=='object')return null;if(Array.isArray(tree))return tree.map(t=>find(t,predicate)).find(Boolean)??null;return predicate(tree)?tree:find(tree.props?.children,predicate)}
const flush=async()=>{for(let i=0;i<8;i++)await Promise.resolve()};
const empty={current:null,entries:[]};
const participant={id:'ticket-sintetis',name:'Peserta Sintetis',bib:'F5 50001',activity:'BEDAS RUN 5K',status:'showing'};
const showing={current:participant,entries:[participant]};
function setup(){hooks.reset();const t={};t.render=()=>{hooks.render();return Booth({booths:[{id:1,name:'Booth satu'},{id:2,name:'Booth dua'}]})};t.scan=code=>find(t.render(),n=>n.type?.name==='Scanner').props.onScan(code);t.control=()=>find(t.render(),n=>n.type==='button'&&n.props.children==='Poster Utama').props.onClick();return t}

test('scan langsung memakai satu POST, kamera continuous, tanpa kontrol next/GET tambahan',async()=>{
    const t=setup(),calls=[];ui.setup(async(...args)=>{calls.push(args);return showing});
    assert.equal(find(t.render(),n=>n.type?.name==='Scanner').props.continuous,true);
    await t.scan('kode-sintetis');assert.equal(calls.length,1);assert.equal(calls[0][0],'/petugas/booth/1/antrean');
    assert.equal(calls[0][1].token,'kode-sintetis');assert.match(calls[0][1].request_key,/^[a-f0-9-]{36}$/);
    assert.ok(find(t.render(),n=>n.type==='h2'&&n.props.children===participant.name));
    assert.equal(find(t.render(),n=>n.type==='button'&&n.props.children==='Peserta Berikutnya'),null);
});

test('scan/kontrol bersamaan diblokir; retry jaringan memakai request key sama',async()=>{
    const t=setup(),calls=[];let reject;
    ui.setup((...args)=>{calls.push(args);return new Promise((resolve,failed)=>reject=failed)});
    const pending=t.scan('kode-satu');await t.scan('kode-dua');await t.control();assert.equal(calls.length,1);
    assert.equal(find(t.render(),n=>n.type==='select').props.disabled,true);
    reject(new Error('Jaringan terputus'));await pending;
    assert.ok(find(t.render(),n=>typeof n.props?.children==='string'&&n.props.children.includes('pindai ulang')));
    ui.setup(async(...args)=>{calls.push(args);return showing});await t.scan('kode-satu');
    assert.equal(calls[0][1].request_key,calls[1][1].request_key);
    await t.scan('kode-dua');assert.notEqual(calls[1][1].request_key,calls[2][1].request_key);
});

test('poll lama tidak menimpa hasil scan terbaru dan timer dilepas saat pindah halaman',async()=>{
    const t=setup(),timers=new Map();let counter=0,resolve;
    const originalSet=globalThis.setTimeout,originalClear=globalThis.clearTimeout;
    globalThis.setTimeout=fn=>{timers.set(++counter,fn);return counter};globalThis.clearTimeout=id=>timers.delete(id);
    try{
        ui.setup(()=>new Promise(done=>resolve=done));t.render();const cleanup=hooks.mount();
        ui.setup(async()=>showing);await t.scan('kode-satu');resolve(empty);await flush();
        assert.ok(find(t.render(),n=>n.type==='h2'&&n.props.children===participant.name));
        assert.equal(timers.size,1);cleanup();assert.equal(timers.size,0);
    }finally{globalThis.setTimeout=originalSet;globalThis.clearTimeout=originalClear}
});

test('pilihan booth membersihkan hasil lama, kontrol menerima state langsung dan tanpa booth tidak scan',async()=>{
    const t=setup(),calls=[];ui.setup(async(...args)=>{calls.push(args);return showing});await t.scan('kode-satu');
    find(t.render(),n=>n.type==='select').props.onChange({target:{value:'2'}});
    assert.equal(find(t.render(),n=>n.type==='h2'&&n.props.children===participant.name),null);
    await t.scan('kode-dua');assert.equal(calls.at(-1)[0],'/petugas/booth/2/antrean');
    ui.setup(async(...args)=>{calls.push(args);return empty});await t.control();assert.equal(calls.at(-1)[0],'/petugas/booth/2/kontrol');
    assert.equal(find(t.render(),n=>n.type==='h2'&&n.props.children===participant.name),null);
    hooks.reset();hooks.render();const none=Booth({booths:[]});assert.equal(find(none,n=>n.type?.name==='Scanner'),null);
});
