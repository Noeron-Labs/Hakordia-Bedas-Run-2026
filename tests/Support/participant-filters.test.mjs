import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';
const require=createRequire(import.meta.url);
const url=source=>`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const react=pathToFileURL(require.resolve('react')).href;
const hookUrl=url(`let slots=[],index=0;
 export const reset=()=>{slots=[];index=0}; export const start=()=>{index=0};
 export const useState=initial=>{const i=index++;if(!(i in slots))slots[i]=typeof initial==='function'?initial():initial;return[slots[i],value=>{slots[i]=typeof value==='function'?value(slots[i]):value}]};
 export const useId=()=>{const i=index++;return slots[i]??='select-'+i};
 export const useRef=initial=>{const i=index++;return slots[i]??= {current:initial}};
 export const useEffect=(effect,deps)=>{const i=index++;const previous=slots[i];if(!previous||deps.some((v,n)=>!Object.is(v,previous.deps[n])))slots[i]={deps,effect,cleanup:previous?.cleanup,changed:true}};
 export const commit=()=>{for(const slot of slots)if(slot?.changed){slot.changed=false;slot.cleanup?.();slot.cleanup=slot.effect()}};
 export const unmount=()=>{for(const slot of slots)slot?.cleanup?.()};`);
const inertiaUrl=url(`let fixture;export const setup=value=>fixture=value;export const usePage=()=>({url:fixture.url,props:{errors:{}}});
 export const router={get(path,data,options){const call={path,data,options};fixture.calls.push(call);fixture.active=call},cancelAll(options){fixture.cancels.push(options);const call=fixture.active;if(call){call.cancelled=true;call.options.onCancel();call.options.onFinish();fixture.active=null}}};`);
const uiUrl=url(`import {createElement as h} from ${JSON.stringify(react)};export const StaffLayout=({children})=>h('main',null,children);export const Field=({label,children,error})=>h('label',null,label,children,error);export const Link=({href,children})=>h('a',{href},children);export const Notice=({children})=>h('aside',null,children);export const wib=value=>value;`);
const institutionStub=url('export default function InstitutionField(){return null}');
const searchStub=url('export default function SearchSelect(){return null}');
async function compile(file,replacements){const source=await readFile(new URL(file,import.meta.url),'utf8');const js=ts.transpileModule(source,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText.replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(replacements[name]||pathToFileURL(require.resolve(name)).href)}`);return(await import(url(js))).default}
const automaticSource=await readFile(new URL('../../resources/js/lib/useAutomaticFilters.ts',import.meta.url),'utf8');
const automaticUrl=url(ts.transpileModule(automaticSource,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext}}).outputText.replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(name==='react'?hookUrl:inertiaUrl)}`));
const Participants=await compile('../../resources/js/Pages/Participants.tsx',{'react':hookUrl,'@inertiajs/react':inertiaUrl,'../Components/UI':uiUrl,'../Components/InstitutionField':institutionStub,'../lib/useAutomaticFilters':automaticUrl});
const InstitutionField=await compile('../../resources/js/Components/InstitutionField.tsx',{'react':hookUrl,'./SearchSelect':searchStub});
const hooks=await import(hookUrl),inertia=await import(inertiaUrl);
function render(component,props){hooks.start();const tree=component(props);hooks.commit();return tree}
function find(tree,predicate){if(!tree||typeof tree!=='object')return null;if(Array.isArray(tree))return tree.map(child=>find(child,predicate)).find(Boolean);return predicate(tree)?tree:find(tree.props?.children,predicate)}
const text=tree=>renderToStaticMarkup(tree);
function setup(){hooks.reset();const fixture={url:'/admin/peserta?page=2',calls:[],cancels:[],active:null,props:{filters:{},tickets:{current_page:2,from:31,total:31,data:[],links:[{url:'/admin/peserta?page=1',label:'1',active:false}]},status_options:{validation:{pending:'Menunggu',valid:'Valid'},pickup:{collected:'Sudah diambil'}},batches:[{id:2,name:'Batch kedua'}],activities:[],selected_institution:null}};inertia.setup(fixture);return fixture}
const input=(tree,value)=>find(tree,node=>node.props?.label==='Nama atau BIB').props.children.props.onChange({target:{value}});
const select=(tree,label,value)=>find(tree,node=>node.props?.label===label).props.children.props.onChange({target:{value}});
const button=(tree,label)=>find(tree,node=>node.type==='button'&&node.props.children===label);
function finish(f,call=f.active){f.props={...f.props,filters:call.data,tickets:{...f.props.tickets,current_page:1,from:1}};f.url='/admin/peserta?'+new URLSearchParams(call.data);call.options.onFinish();f.active=null}

test('ketikan cepat menjadi satu request setelah 400 ms; select membatalkan jadwal ketikan dan memakai query terbaru',t=>{
 t.mock.timers.enable({apis:['setTimeout']});const f=setup();let tree=render(Participants,f.props);assert.equal(f.calls.length,0);
 for(const q of ['R','Ri','Rifqi']){input(tree,q);tree=render(Participants,f.props);t.mock.timers.tick(100)}
 assert.equal(f.calls.length,0);t.mock.timers.tick(299);assert.equal(f.calls.length,0);t.mock.timers.tick(1);assert.equal(f.calls.length,1);assert.deepEqual(f.calls[0].data,{q:'Rifqi'});
 assert.deepEqual(f.calls[0].options.only,['tickets','filters','selected_institution']);assert.equal(f.calls[0].options.replace,true);assert.equal(f.calls[0].data.page,undefined);
 input(render(Participants,f.props),'Rifqi Hamzah');select(render(Participants,f.props),'Batch','2');assert.equal(f.calls.length,2);assert.deepEqual(f.calls[1].data,{q:'Rifqi Hamzah',batch:'2'});assert.equal(f.calls[0].cancelled,true);
 t.mock.timers.tick(500);assert.equal(f.calls.length,2);select(render(Participants,f.props),'Batch','2');assert.equal(f.calls.length,2);
 hooks.unmount();
});

test('hasil lama tidak mengakhiri loading terbaru; ekspor dan pagination hanya aktif setelah hasil sesuai filter',t=>{
 t.mock.timers.enable({apis:['setTimeout']});const f=setup();let tree=render(Participants,f.props);select(tree,'Status validasi','pending');const old=f.calls[0];
 select(render(Participants,f.props),'Status validasi','valid');assert.equal(old.cancelled,true);old.options.onFinish();old.options.onNetworkError();tree=render(Participants,f.props);
 assert.match(text(tree),/Memuat peserta/);assert.equal(button(tree,'Ekspor Excel (.xlsx)').props.disabled,true);assert.match(text(tree),/aria-disabled="true"/);assert.doesNotMatch(text(tree),/Koneksi terputus/);
 finish(f);tree=render(Participants,f.props);assert.match(text(tree),/peserta-ekspor\?validation=valid/);assert.doesNotMatch(text(tree),/Memuat peserta|aria-disabled="true"/);hooks.unmount();
});

test('reset menghapus timer menjadi satu request dan gagal jaringan bisa diulang tanpa ekspor hasil lama',t=>{
 t.mock.timers.enable({apis:['setTimeout']});const f=setup();let tree=render(Participants,f.props);input(tree,'Nama');button(render(Participants,f.props),'Reset filter').props.onClick();assert.equal(f.calls.length,1);button(render(Participants,f.props),'Reset filter').props.onClick();assert.equal(f.calls.length,1);assert.deepEqual(f.calls[0].data,{});t.mock.timers.tick(500);assert.equal(f.calls.length,1);
 assert.equal(f.active.options.onNetworkError(),false);f.active.options.onFinish();tree=render(Participants,f.props);assert.match(text(tree),/Koneksi terputus/);assert.equal(button(tree,'Ekspor Excel (.xlsx)').props.disabled,true);
 button(tree,'Coba lagi').props.onClick();assert.equal(f.calls.length,2);finish(f);hooks.unmount();
});

test('kembali lewat history membatalkan ketikan tertunda dan unmount menghentikan request',t=>{
 t.mock.timers.enable({apis:['setTimeout']});const f=setup();input(render(Participants,f.props),'Baru');f.props={...f.props,filters:{q:'Lama'}};f.url='/admin/peserta?q=Lama';render(Participants,f.props);t.mock.timers.tick(500);assert.equal(f.calls.length,0);
 assert.equal(find(render(Participants,f.props),node=>node.props?.label==='Nama atau BIB').props.children.props.value,'Lama');
 select(render(Participants,f.props),'Jalur','public');hooks.unmount();assert.equal(f.calls[0].cancelled,true);
});

const flush=async()=>{await Promise.resolve();await Promise.resolve();await Promise.resolve()};
test('pilihan instansi report dimuat saat dicari setelah 300 ms, paginated dan respons lama diabaikan',async t=>{
 t.mock.timers.enable({apis:['setTimeout']});hooks.reset();const original=globalThis.fetch;const requests=[];
 globalThis.fetch=(path,options)=>new Promise(resolve=>requests.push({path,options,resolve}));const props={report:true,required:false,value:'1',name:'Terpilih',onChange(){throw new Error('Mengetik tidak boleh mengubah filter peserta')}};
 try{
  render(InstitutionField,props);t.mock.timers.tick(500);assert.equal(requests.length,0);
  const choice=()=>find(render(InstitutionField,props),node=>node.type?.name==='SearchSelect');choice().props.onSearch('Ab');render(InstitutionField,props);t.mock.timers.tick(299);assert.equal(requests.length,0);t.mock.timers.tick(1);assert.equal(requests.length,1);
  choice().props.onSearch('Bandung');render(InstitutionField,props);assert.equal(requests[0].options.signal.aborted,true);t.mock.timers.tick(300);assert.equal(requests.length,2);assert.match(requests[1].path,/master-instansi\/pilihan\?q=Bandung/);
  requests[1].resolve({ok:true,json:async()=>({options:[{id:2,name:'Bandung',active:false}],has_more:true})});await flush();assert.ok(choice().props.options.some(row=>row.name==='Bandung (Nonaktif)'));assert.equal(choice().props.clearOnSearch,false);
  requests[0].resolve({ok:true,json:async()=>({options:[{id:9,name:'Respons lama',active:true}],has_more:false})});await flush();assert.equal(choice().props.options.some(row=>row.name==='Respons lama'),false);
  choice().props.onLoadMore();render(InstitutionField,props);t.mock.timers.tick(0);assert.match(requests[2].path,/page=2/);
  requests[2].resolve({ok:true,json:async()=>({options:[{id:3,name:'Bandung lain',active:true}],has_more:false})});await flush();assert.ok(choice().props.options.some(row=>row.id==='2'));assert.ok(choice().props.options.some(row=>row.id==='3'));assert.equal(choice().props.options.some(row=>row.id===''),false);assert.equal(choice().props.selectedLabel,'Terpilih');
 }finally{hooks.unmount();globalThis.fetch=original}
});

const SearchSelect=await compile('../../resources/js/Components/SearchSelect.tsx',{'react':hookUrl});
test('mengetik pada select laporan mempertahankan pilihan; select pendaftaran tetap membersihkan pilihan',()=>{
 const original=globalThis.document;globalThis.document={getElementById:()=>null};
 try{for(const clearOnSearch of [false,true]){
  hooks.reset();const changes=[],queries=[];const props={label:'Instansi',value:'1',selectedLabel:'Instansi Terpilih',options:[],required:false,clearOnSearch,onChange:value=>changes.push(value),onSearch:value=>queries.push(value)};
  let tree=render(SearchSelect,props);find(tree,node=>node.type==='input').props.onChange({target:{value:'Bandung'}});
  assert.deepEqual(changes,clearOnSearch?[null]:[]);assert.deepEqual(queries,['Bandung']);
  tree=render(SearchSelect,props);find(tree,node=>node.type==='input').props.onKeyDown({key:'Escape'});
  assert.equal(find(render(SearchSelect,props),node=>node.type==='input').props.value,'Instansi Terpilih');hooks.unmount();
 }}finally{globalThis.document=original}
});

const ReviewSubmissions=await compile('../../resources/js/Pages/ReviewSubmissions.tsx',{'@inertiajs/react':inertiaUrl,'../Components/UI':uiUrl,'../Components/InstitutionField':institutionStub,'../lib/useAutomaticFilters':automaticUrl});
test('validasi memakai debounce/cancel yang sama, sort instansi dan tautan detail baru berkonteks',t=>{
 t.mock.timers.enable({apis:['setTimeout']});const f=setup();f.url='/admin/validasi';f.props={filters:{status:'pending',sort:'oldest'},allocations:[],selected_institution:null,submissions:{current_page:2,total:1,data:[{id:'sintetis',name:'Utama',institution_name:'Instansi',lane:'internal',status:'pending',created_at:'2026-11-06T00:00:00Z',participant_count:2}],links:[{url:'/admin/validasi?page=1',label:'1',active:false}]}};
 let tree=render(ReviewSubmissions,f.props);assert.equal(f.calls.length,0);assert.match(text(tree),/detail-validasi\/sintetis\?status=pending&amp;sort=oldest&amp;page=2/);assert.match(text(tree),/Peserta utama \+ pendamping/);assert.doesNotMatch(text(tree),/Valid &amp; Terbitkan Tiket|Terapkan/);
 find(tree,node=>node.props?.label==='Cari nama').props.children.props.onChange({target:{value:'Rifqi'}});t.mock.timers.tick(200);assert.equal(f.calls.length,0);
 select(render(ReviewSubmissions,f.props),'Urutkan','institution_asc');assert.equal(f.calls.length,1);assert.deepEqual(f.calls[0].data,{q:'Rifqi',status:'pending',sort:'institution_asc'});assert.equal(f.calls[0].path,'/admin/validasi');assert.deepEqual(f.calls[0].options.only,['submissions','filters','selected_institution']);
 t.mock.timers.tick(500);assert.equal(f.calls.length,1);tree=render(ReviewSubmissions,f.props);assert.doesNotMatch(text(tree),/href="\/admin\/detail-validasi/);button(tree,'Reset filter').props.onClick();assert.equal(f.calls.length,2);assert.deepEqual(f.calls[1].data,{status:'pending',sort:'oldest'});assert.equal(f.calls[0].cancelled,true);hooks.unmount();
});
