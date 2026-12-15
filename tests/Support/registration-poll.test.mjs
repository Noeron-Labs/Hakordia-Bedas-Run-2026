import assert from 'node:assert/strict';
import test from 'node:test';
import {readFile} from 'node:fs/promises';
import {createRequire} from 'node:module';
import {pathToFileURL} from 'node:url';
import ts from 'typescript';
const require=createRequire(import.meta.url),url=source=>`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const hooksUrl=url(`let f;export const setup=v=>f=v;export const current=()=>f;export const createContext=()=>({Provider:'provider'});export const useContext=()=>null;export const useRef=v=>({current:v});export const useState=v=>[v,()=>{}];export const useEffect=fn=>f.effects.push(fn);`);
const hooks=await import(hooksUrl);
const inertiaUrl=url(`import {current} from '${hooksUrl}';export const usePage=()=>({props:current().props});export const Link='a';export const router={reload:opts=>{current().calls.push(opts);opts.onSuccess();opts.onFinish();}};`);
const timeUrl=url(`export const useServerNow=()=>Date.now();export const wib=v=>v;`);
const source=await readFile(new URL('../../resources/js/Components/Registration.tsx',import.meta.url),'utf8');
const compiled=ts.transpileModule(source,{compilerOptions:{target:ts.ScriptTarget.ES2022,jsx:ts.JsxEmit.ReactJSX,module:ts.ModuleKind.ESNext}}).outputText.replace(/from (['"])([^'"]+)\1/g,(_,q,name)=>`from ${JSON.stringify(name==='react'?hooksUrl:name==='@inertiajs/react'?inertiaUrl:name==='./LandingAdmission'?url('export default function LandingAdmission({children}){return children}') :name==='../lib/time'?timeUrl:name==='../lib/registration'?new URL('../../resources/js/lib/registration.ts',import.meta.url).href:pathToFileURL(require.resolve(name)).href)}`);
const {RegistrationProvider}=await import(url(compiled));
function setup(reservation=null) {
 const f={effects:[],calls:[],tasks:new Map(),events:new Map(),props:{options:[],server_time:new Date().toISOString(),reservation}};
 let id=0;
 globalThis.document={visibilityState:'visible',addEventListener:(e,fn)=>f.events.set(e,fn),removeEventListener:e=>f.events.delete(e)};
 globalThis.window={setTimeout:(fn,delay)=>{f.delay=delay;f.tasks.set(++id,fn);return id;},clearTimeout:n=>f.tasks.delete(n),addEventListener:document.addEventListener,removeEventListener:document.removeEventListener};
 globalThis.clearTimeout=window.clearTimeout;
 hooks.setup(f);f.provider=RegistrationProvider({children:null});f.cleanup=f.effects[0]();return f;
}
test('status publik hanya dipoll berkala dengan jitter dan props yang dibatasi',()=>{
 const f=setup();assert.equal(f.tasks.size,1);assert.ok(f.delay>=30000&&f.delay<35000);
 [...f.tasks.values()][0]();assert.equal(f.calls.length,1);assert.deepEqual(f.calls[0].only,['options','server_time','invitation','public_institution']);
 assert.equal(f.calls[0].async,true);f.cleanup();assert.equal(f.tasks.size,0);assert.equal(f.events.size,0);
});
test('pemilik reservasi tidak melakukan polling atau refresh status saat mengisi formulir',()=>{
 const f=setup({id:'held-test'});assert.equal(f.tasks.size,0);assert.equal(f.events.size,0);f.provider.props.value.refresh();assert.equal(f.calls.length,0);
});
test('tab tersembunyi tidak mengirim polling',()=>{
 const f=setup();document.visibilityState='hidden';[...f.tasks.values()][0]();assert.equal(f.calls.length,0);f.cleanup();
});
