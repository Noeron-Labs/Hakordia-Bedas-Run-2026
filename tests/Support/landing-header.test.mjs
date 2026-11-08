import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {createRequire} from 'node:module';
import {pathToFileURL} from 'node:url';
import {renderToStaticMarkup} from 'react-dom/server';
import test from 'node:test';
import ts from 'typescript';

const require=createRequire(import.meta.url),url=code=>`data:text/javascript;base64,${Buffer.from(code).toString('base64')}`;
const react=pathToFileURL(require.resolve('react')).href;
const hooksUrl=url(`let refs=[],state=false,r=0,effect;export const reset=()=>{refs=[];state=false;r=0;effect=null};export const render=()=>{r=0};export const useRef=initial=>refs[r++]??=( {current:initial});export const useState=()=>[state,value=>state=value];export const useEffect=fn=>effect=fn;export const mount=()=>effect();`);
const inertiaUrl=url(`import{createElement as h}from ${JSON.stringify(react)};export const Link=({children,...props})=>h('a',props,children);`);
const registrationUrl=url(`import{createElement as h}from ${JSON.stringify(react)};let open=true;export const setup=value=>open=value;export const RegistrationLink=({className})=>open?h('a',{href:'/daftar',className},'Daftar Gratis'):h('a',{href:'/#pendaftaran',className:'registration-nav-link'},'Segera Dibuka');`);
const source=await readFile(new URL('../../resources/js/Components/LandingHeader.tsx',import.meta.url),'utf8');
const compiled=ts.transpileModule(source,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText.replace(/from (['"])([^'"]+)\1/g,(_,q,name)=>`from ${JSON.stringify(name==='react'?hooksUrl:name==='@inertiajs/react'?inertiaUrl:name==='./Registration'?registrationUrl:pathToFileURL(require.resolve(name)).href)}`);
const {default:Header}=await import(url(compiled)),hooks=await import(hooksUrl),registration=await import(registrationUrl);
function find(tree,predicate){if(!tree||typeof tree!=='object')return null;if(Array.isArray(tree))return tree.map(t=>find(t,predicate)).find(Boolean)??null;return predicate(tree)?tree:find(tree.props?.children,predicate)}
const render=()=>{hooks.render();return Header()};
function setup(observer=true){
    hooks.reset();registration.setup(true);
    const events=new Map();let io;const t={focused:0};
    globalThis.window={};
    if(observer){globalThis.IntersectionObserver=class{constructor(callback){this.callback=callback;io=this}observe(target){this.target=target}disconnect(){this.disconnected=true}};window.IntersectionObserver=IntersectionObserver}
    globalThis.document={addEventListener:(event,fn)=>events.set(event,fn),removeEventListener:event=>events.delete(event)};
    const tree=render();
    find(tree,n=>n.props?.className==='landing-header-marker').props.ref.current={id:'marker'};
    t.mobile={open:false,contains:target=>target==='inside',querySelector:()=>({focus(){t.focused++}})};
    find(tree,n=>n.type==='details').props.ref.current=t.mobile;
    t.cleanup=hooks.mount();t.events=events;t.io=io;return t;
}

test('navbar mempertahankan logo resmi, navigasi lengkap dan CTA mengikuti status pendaftaran',()=>{
    const t=setup();let html=renderToStaticMarkup(render());
    assert.match(html,/class="site-header landing-header" data-scrolled="false"/);
    assert.doesNotMatch(html,/landing-header-date|12 Desember 2026/);
    assert.match(html,/src="\/assets\/hakordia-2026.webp" width="960" height="355"/);
    for(const label of ['Timeline','Kegiatan','Race Kit','Panduan','FAQ','Unduh Dokumen','Cek Tiket'])assert.equal((html.match(new RegExp('>'+label+'(?:<|$)','g'))||[]).length,2,label);
    assert.match(html,/href="\/daftar"[^>]*>Daftar Gratis/);
    assert.match(html,/aria-label="Menu navigasi" aria-controls="landing-mobile-menu"/);
    registration.setup(false);html=renderToStaticMarkup(render());assert.match(html,/href="\/#pendaftaran"[^>]*>Segera Dibuka/);assert.doesNotMatch(html,/href="\/daftar"/);
    t.cleanup();
});

test('peralihan scroll memakai observer tanpa listener scroll/resize dan dapat kembali ke posisi awal',()=>{
    const t=setup();assert.equal(t.io.target.id,'marker');
    const state=()=>find(render(),n=>n.type==='header').props['data-scrolled'];
    t.io.callback([{isIntersecting:false,boundingClientRect:{top:900}}]);assert.equal(state(),false);
    t.io.callback([{isIntersecting:false,boundingClientRect:{top:-80}}]);assert.equal(state(),true);
    t.io.callback([{isIntersecting:true,boundingClientRect:{top:0}}]);assert.equal(state(),false);
    assert.deepEqual([...t.events.keys()],['pointerdown']);
    t.cleanup();assert.equal(t.io.disconnected,true);assert.equal(t.events.size,0);
});

test('menu mobile menutup lewat pilihan, Escape dan klik luar tanpa mengambil fokus klik luar',()=>{
    const t=setup();let tree=render();
    t.mobile.open=true;find(tree,n=>n.type==='a'&&n.props.href==='/#timeline').props.onClick();assert.equal(t.mobile.open,false);
    t.mobile.open=true;let prevented=false;find(tree,n=>n.type==='details').props.onKeyDown({key:'Escape',preventDefault(){prevented=true}});assert.equal(t.mobile.open,false);assert.equal(prevented,true);assert.equal(t.focused,1);
    t.mobile.open=true;t.events.get('pointerdown')({target:'inside'});assert.equal(t.mobile.open,true);
    t.events.get('pointerdown')({target:'outside'});assert.equal(t.mobile.open,false);assert.equal(t.focused,1);
    t.cleanup();
});

test('browser tanpa observer tetap menampilkan navigasi dan membersihkan listener',()=>{
    const t=setup(false);assert.match(renderToStaticMarkup(render()),/landing-header/);t.cleanup();assert.equal(t.events.size,0);
});
