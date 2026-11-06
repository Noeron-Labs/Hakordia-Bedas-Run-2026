import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';
const require = createRequire(import.meta.url), url = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const react = pathToFileURL(require.resolve('react')).href;
const hooksUrl = url(`let values=[],i=0,effects=[];export const reset=()=>{values=[];i=0;effects=[]};export const render=()=>{i=0;effects=[]};export const run=()=>effects.map(effect=>effect());export const useEffect=effect=>effects.push(effect);export const useId=()=> 'import-'+i++;export const useRef=value=>{const n=i++;return values[n]??={current:value}};export const useState=initial=>{const n=i++;if(!(n in values))values[n]=typeof initial==='function'?initial():initial;return[values[n],v=>values[n]=v]};`);
const inertiaUrl = url(`let f,forms=[],i=0;export const setup=value=>{f=value;forms=[]};export const render=()=>i=0;export const usePage=()=>({props:{errors:{}}});export const useForm=initial=>{const n=i++;return forms[n]??={data:initial,errors:{},processing:false,clearErrors(){this.errors={}},reset(){this.data=initial},setData(key,value){this.data[key]=value},transform(fn){this.transformer=fn},post(path,options){f.calls.push({method:'post',path,body:this.transformer?this.transformer(this.data):this.data,options})},delete(path,options){f.calls.push({method:'delete',path,body:this.transformer?this.transformer(this.data):this.data,options})}}};export const router={on:(event,callback)=>{f.before=callback;return()=>{}},get:(path,data,options)=>f.calls.push({method:'get',path,data,options})};`);
const uiUrl = url(`import{createElement as h}from ${JSON.stringify(react)};export const StaffLayout=({children})=>h('main',null,children);export const Field=({label,children,error})=>h('label',null,label,children,error&&h('small',null,error));export const Notice=({children})=>h('aside',null,children);export const Link=({children,href,className,...props})=>h('a',{href,className,'aria-current':props['aria-current'],'aria-label':props['aria-label']},children);`);
async function load(file, map={}) {
    const source = await readFile(new URL('../../resources/js/'+file, import.meta.url), 'utf8');
    return url(ts.transpileModule(source, {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText.replace(/from (['"])([^'"]+)\1/g, (_,quote,name)=>`from ${JSON.stringify(map[name] || (name==='react'?hooksUrl:name==='@inertiajs/react'?inertiaUrl:name.endsWith('/UI')?uiUrl:pathToFileURL(require.resolve(name)).href))}`));
}
const modalUrl = await load('Components/InstitutionImportPreview.tsx');
const {default: Modal} = await import(modalUrl);
const {default: Page} = await import(await load('Pages/Institutions.tsx', {'../Components/InstitutionImportPreview':modalUrl}));
const hooks = await import(hooksUrl), inertia = await import(inertiaUrl);
function find(tree,predicate){if(!tree||typeof tree!=='object')return null;if(Array.isArray(tree))return tree.map(child=>find(child,predicate)).find(Boolean)||null;return predicate(tree)?tree:find(tree.props?.children,predicate)}
const modal = tree => find(tree,node=>node.type===Modal);
const render = props => { hooks.render(); inertia.render(); return Page(props); };
const fixture = () => ({id:'synthetic-preview',expires_at:Date.now()/1000+1800,page:1,total:61,counts:{new:60,existing:0,duplicate:0,invalid:1,blank:3},rows:[{row:2,name:'Instansi <Sintetis>',status:'invalid',reason:'Formula tidak diperbolehkan.'}],result:null});
function setup(preview=fixture()) { hooks.reset();const f={calls:[]};inertia.setup(f);return {f,props:{institutions:{data:[],total:0,links:[]},filters:{q:'Sintetis',page:2},preview}}; }
const button=(tree,text)=>find(tree,node=>node.type==='button'&&node.props.children===text);

test('modal menyajikan ringkasan, tabel berlabel, pagination dan blokir konfirmasi untuk baris bermasalah',()=>{
    hooks.reset(); const preview=fixture(); const tree=Modal({preview,busy:'',uncertain:false});
    const html=renderToStaticMarkup(tree);assert.match(html,/<dialog[^>]*aria-modal="true"[^>]*aria-labelledby=/);assert.match(html,/MASTER INSTANSI/);assert.match(html,/Instansi &lt;Sintetis&gt;/);assert.match(html,/3 baris kosong dilewati/);assert.match(html,/Halaman 1 \/ 2/);assert.match(html,/scope="col"/);
    assert.ok(button(tree,'Konfirmasi Impor').props.disabled);assert.equal(button(tree,'Batal Impor').props.disabled,false);assert.equal(button(tree,'Sebelumnya').props.disabled,true);assert.equal(button(tree,'Berikutnya').props.disabled,false);
});
test('dialog membuka modal native, mengunci scroll, Escape hanya menutup dan mengembalikan fokus',()=>{
    hooks.reset();let shown=0,closed=0,focused=0,dismissed=0,headingFocused=0;
    const previous={isConnected:true,focus(){focused++}};globalThis.document={activeElement:previous,body:{style:{overflow:'auto'}}};
    const tree=Modal({preview:fixture(),busy:'',uncertain:false,onClose:()=>dismissed++});
    tree.props.ref.current={showModal(){shown++},close(){closed++}};
    find(tree,node=>node.type==='h2').props.ref.current={focus(){headingFocused++}};
    const cleanup=hooks.run()[0];assert.equal(shown,1);assert.equal(headingFocused,1);assert.equal(document.body.style.overflow,'hidden');
    let prevented=0;tree.props.onCancel({preventDefault(){prevented++}});assert.equal(prevented,1);assert.equal(dismissed,1);
    cleanup();assert.equal(closed,1);assert.equal(document.body.style.overflow,'auto');assert.equal(focused,1);delete globalThis.document;
});
test('menutup dan membuka kembali pratinjau tidak mengirim request pembatalan',()=>{
    const {f,props}=setup();let tree=render(props);assert.ok(modal(tree));modal(tree).props.onClose();tree=render(props);assert.equal(modal(tree),null);assert.equal(f.calls.length,0);
    button(tree,'Lihat Pratinjau').props.onClick();tree=render(props);assert.ok(modal(tree));assert.equal(f.calls.length,0);
});
test('Batal Impor mengirim ID satu kali, mengunci navigasi dan membersihkan file setelah berhasil',()=>{
    const {f,props}=setup();let tree=render(props);hooks.run();const file=find(tree,node=>node.type==='input'&&node.props.type==='file');file.props.ref.current={value:'instansi.xlsx'};
    const m=modal(tree);m.props.onCancel();m.props.onCancel();assert.equal(f.calls.length,1);const call=f.calls[0];assert.equal(call.method,'delete');assert.equal(call.path,'/admin/master-instansi/pratinjau');assert.deepEqual(call.body,{preview_id:'synthetic-preview'});
    assert.equal(f.before({detail:{visit:{method:'get',url:new URL('http://localhost/admin/peserta')}}}),false);
    tree=render(props);assert.equal(modal(tree).props.busy,'cancel');modal(tree).props.onClose();assert.ok(modal(render(props)));
    call.options.onSuccess();call.options.onFinish();assert.equal(file.props.ref.current.value,'');assert.equal(modal(render({...props,preview:null})),null);
});
test('konfirmasi klik ganda satu request; status tidak pasti mengunci tindakan sampai pemeriksaan server',()=>{
    const preview={...fixture(),counts:{...fixture().counts,invalid:0}};const {f,props}=setup(preview);let tree=render(props);const m=modal(tree);m.props.onConfirm();m.props.onConfirm();assert.equal(f.calls.length,1);assert.equal(f.calls[0].method,'post');assert.equal(f.calls[0].path,'/admin/master-instansi/impor');
    f.calls[0].options.onNetworkError();f.calls[0].options.onFinish();tree=render(props);assert.equal(modal(tree).props.uncertain,true);modal(tree).props.onCancel();modal(tree).props.onConfirm();assert.equal(f.calls.length,1);
    modal(tree).props.onCheck();modal(tree).props.onCheck();assert.equal(f.calls.length,2);const check=f.calls[1];assert.deepEqual(check.options.only,['preview','institutions']);assert.deepEqual(check.data,{q:'Sintetis',page:2,preview_page:1});
    check.options.onSuccess({props:{preview:{...preview,result:{inserted:60,skipped:0}}}});check.options.onFinish();assert.equal(modal(render({...props,preview:{...preview,result:{inserted:60,skipped:0}}})),null);
});
test('pagination memuat hanya preview tanpa kehilangan filter/halaman master dan dapat diulang setelah gagal',()=>{
    const {f,props}=setup();let tree=render(props);modal(tree).props.onPage(2);modal(tree).props.onPage(2);assert.equal(f.calls.length,1);const call=f.calls[0];assert.deepEqual(call.options.only,['preview']);assert.equal(call.options.preserveState,true);assert.equal(call.options.replace,true);assert.deepEqual(call.data,{q:'Sintetis',page:2,preview_page:2});
    call.options.onNetworkError();call.options.onFinish();tree=render(props);assert.match(modal(tree).props.error,/Koneksi terputus/);modal(tree).props.onPage(2);assert.equal(f.calls.length,2);
});
test('selama mutasi semua tombol modal terkunci dan Escape tidak menutup',()=>{
    hooks.reset();let dismissed=0;const tree=Modal({preview:fixture(),busy:'commit',uncertain:false,onClose:()=>dismissed++});
    assert.ok(button(tree,'Mengimpor…').props.disabled);assert.ok(button(tree,'Batal Impor').props.disabled);assert.ok(find(tree,node=>node.type==='button'&&node.props['aria-label']==='Tutup pratinjau').props.disabled);tree.props.onCancel({preventDefault(){}});assert.equal(dismissed,0);
});
test('unggah berhasil otomatis membuka modal; file baru menyembunyikan pratinjau lama',()=>{
    const {f,props}=setup(null);let tree=render(props);assert.equal(modal(tree),null);const form=find(tree,node=>node.type==='form');form.props.onSubmit({preventDefault(){}});assert.equal(f.calls.length,1);assert.equal(f.calls[0].path,'/admin/master-instansi/pratinjau');assert.equal(f.calls[0].options.forceFormData,true);
    f.calls[0].options.onSuccess();f.calls[0].options.onFinish();const incoming={...props,preview:fixture()};tree=render(incoming);assert.ok(modal(tree));modal(tree).props.onClose();tree=render(incoming);
    find(tree,node=>node.type==='input'&&node.props.type==='file').props.onChange({target:{files:[{name:'pengganti.xlsx'}]}});assert.equal(modal(render(incoming)),null);
});

test('pagination instansi memiliki label Indonesia, panah, halaman aktif, batas nonaktif dan elipsis',()=>{
    const {props}=setup(null);
    props.institutions.links=[{url:null,label:'pagination.previous',active:false},{url:'?q=Sintetis&page=1',label:'1',active:true},{url:null,label:'...',active:false},{url:'?q=Sintetis&page=17',label:'17',active:false},{url:'?q=Sintetis&page=2',label:'pagination.next',active:false}];
    const tree=render(props),nav=find(tree,node=>node.type==='nav'&&node.props['aria-label']==='Halaman instansi');
    const html=renderToStaticMarkup(nav);
    assert.match(html,/Sebelumnya/);assert.match(html,/Berikutnya/);assert.doesNotMatch(html,/pagination\.previous|pagination\.next/);
    assert.match(html,/aria-current="page"/);assert.match(html,/aria-label="Halaman 1"/);assert.match(html,/aria-disabled="true"/);assert.match(html,/institution-page-gap[^>]*aria-hidden="true">…/);
    assert.equal((html.match(/<svg/g)||[]).length,2);assert.match(html,/href="\?q=Sintetis&amp;page=2"/);
    props.institutions.links[0].url='?page=16';props.institutions.links[4].url=null;
    const last=renderToStaticMarkup(find(render(props),node=>node.type==='nav'&&node.props['aria-label']==='Halaman instansi'));
    assert.match(last,/<span class="institution-page" aria-disabled="true">Berikutnya/);
});
