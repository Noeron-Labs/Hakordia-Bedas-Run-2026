import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {createRequire} from 'node:module';
import {pathToFileURL} from 'node:url';
import test from 'node:test';
import {renderToStaticMarkup} from 'react-dom/server';
import ts from 'typescript';
const require=createRequire(import.meta.url),url=source=>`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const react=pathToFileURL(require.resolve('react')).href;
const hookUrl=url(`let values=[],i=0;export const reset=()=>{values=[];i=0};export const render=()=>{i=0};export const useEffect=effect=>effect();export const useRef=value=>{const n=i++;return values[n]??={current:value}};export const useState=initial=>{const n=i++;if(!(n in values))values[n]=initial;return[values[n],v=>values[n]=v]};`);
const inertiaUrl=url(`let f;export const setup=value=>f=value;export const useForm=()=>({data:f.data,errors:f.errors,processing:f.processing,setData:(key,value)=>f.data[key]=value,transform:fn=>f.transform=fn,post:(path,options)=>{f.calls.push({path,body:f.transform(f.data),options});f.processing=true}});export const router={on:(event,listener)=>{f.before=listener;return()=>{}},reload:options=>f.reloads.push(options)};`);
const uiUrl=url(`import{createElement as h}from ${JSON.stringify(react)};export const StaffLayout=({children})=>h('main',null,children);export const Field=({label,children,error})=>h('label',null,label,children,error&&h('small',{role:'alert'},error));export const Notice=({children})=>h('aside',null,children);export const Link=({children,href})=>h('a',{href},children);export const wib=value=>value;`);
const source=await readFile(new URL('../../resources/js/Pages/ReviewDetail.tsx',import.meta.url),'utf8');
const compiled=ts.transpileModule(source,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
 .replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(name==='react'?hookUrl:name==='@inertiajs/react'?inertiaUrl:name==='../Components/UI'?uiUrl:pathToFileURL(require.resolve(name)).href)}`);
const {default:ReviewDetail}=await import(url(compiled));const hooks=await import(hookUrl),inertia=await import(inertiaUrl);
function find(tree,fn){if(!tree||typeof tree!=='object')return null;if(Array.isArray(tree))return tree.map(child=>find(child,fn)).find(Boolean);return fn(tree)?tree:find(tree.props?.children,fn)}
const render=props=>{hooks.render();return ReviewDetail(props)};
function setup(pair=false,status='pending'){
 hooks.reset();const f={calls:[],reloads:[],data:{reason:''},errors:{},processing:false};inertia.setup(f);
 const member={id:'primary',name:'Nama <Sintetis>',role:'Peserta utama',consented_at:'2026-11-06T00:00:00Z',consent_version:'v1',answers:{name:'Nama <Sintetis>',nik:'0000000000000001',gender:'Perempuan',birth_date:'2000-01-01',whatsapp:'081234567890',address:'Alamat <sintetis>\nBaris kedua',is_disabled:false,has_companion:pair,consent:true,medical_history:'Riwayat <sintetis>'}};
 const props={submission:{id:'primary',name:member.name,status,created_at:member.consented_at,reviewed_at:null,rejection_reason:'Alasan sintetis',members:[member,...pair?[{...member,id:'child',name:'Pendamping Sintetis',role:'Pendamping',answers:{...member.answers,name:'Pendamping Sintetis',nik:'0000000000000002'}}]:[]]},back_url:'/admin/validasi?institution=3&sort=institution_asc&page=2',decision_url:'/admin/validasi/primary?institution=3&sort=institution_asc&page=2'};
 return{f,props};
}
const approve=tree=>find(tree,node=>node.type==='button'&&node.props.onClick&&Array.isArray(node.props.children)&&node.props.children.includes('Valid & Terbitkan Tiket'));
test('detail tunggal berupa satu tabel Data/Isi, berurutan, checkbox Ya/Tidak dan teks pribadi tetap di-escape',()=>{
 const{props}=setup();const html=renderToStaticMarkup(render(props));assert.equal((html.match(/<table/g)||[]).length,1);assert.match(html,/>Isi</);assert.doesNotMatch(html,/participant-detail-group|<h3/);
 let index=-1;for(const label of ['Nama lengkap','NIK','Jalur','Batch','Kategori','Instansi','Jenis kelamin','Tanggal lahir','Nomor WhatsApp','Kontak darurat','Provinsi','Kota/Kabupaten','Kecamatan','Kelurahan/Desa','Detail alamat','Ukuran jersey','Golongan darah','Riwayat penyakit','Penyandang disabilitas','Membawa pendamping','Persetujuan peserta','Waktu persetujuan']){const next=html.indexOf(label,index+1);assert.ok(next>index,label);index=next}
 assert.match(html,/01\/01\/2000/);assert.match(html,/Riwayat &lt;sintetis&gt;/);assert.match(html,/Tidak diisi/);assert.match(html,/aria-label="Seluruh data pendaftaran"/);assert.match(html,/>Tidak<\/td>/);assert.match(html,/>Ya<\/td>/);
});
test('paket utama/pendamping ditampilkan dalam dua kolom dan klik ganda hanya mengirim satu keputusan',()=>{
 const{f,props}=setup(true);const tree=render(props);const html=renderToStaticMarkup(tree);assert.match(html,/Peserta utama/);assert.match(html,/Pendamping Sintetis/);assert.match(html,/0000000000000002/);assert.match(html,/dua tiket/);
 approve(tree).props.onClick();approve(tree).props.onClick();assert.equal(f.calls.length,1);assert.equal(f.calls[0].path,props.decision_url);assert.equal(f.calls[0].body.decision,'valid');
 assert.equal(f.before({detail:{visit:{method:'get',url:new URL('http://localhost/admin/validasi')}}}),false);assert.equal(f.before({detail:{visit:{method:'post',url:new URL('http://localhost/keluar')}}}),false);assert.equal(f.before({detail:{visit:{method:'post',url:new URL('http://localhost/admin/validasi/primary')}}}),undefined);
 const busy=render(props);assert.equal(approve(tree).props.disabled,false);assert.match(renderToStaticMarkup(busy),/Memproses/);assert.doesNotMatch(renderToStaticMarkup(busy),/href="\/admin\/validasi/);assert.ok(find(busy,node=>node.type==='textarea').props.disabled);
});
test('penolakan menyertakan alasan dan hasil tidak pasti harus diperiksa sebelum keputusan berikutnya',()=>{
 const{f,props}=setup();let tree=render(props);find(tree,node=>node.type==='textarea').props.onChange({target:{value:'Alasan sintetis'}});find(tree,node=>node.type==='form').props.onSubmit({preventDefault(){}});
 assert.deepEqual(f.calls[0].body,{reason:'Alasan sintetis',decision:'rejected'});assert.equal(f.calls[0].options.onNetworkError(),false);f.processing=false;f.calls[0].options.onFinish();tree=render(props);
 assert.match(renderToStaticMarkup(tree),/Hasil keputusan belum dapat dipastikan/);assert.equal(approve(tree).props.disabled,true);
 const check=find(tree,node=>node.type==='button'&&node.props.children==='Periksa status');check.props.onClick();check.props.onClick();assert.equal(f.reloads.length,1);assert.deepEqual(f.reloads[0].only,['submission']);f.reloads[0].onSuccess();f.reloads[0].onFinish();assert.equal(approve(render(props)).props.disabled,false);
});
test('keputusan final hanya menampilkan hasil dan menyediakan navigasi kembali dengan konteks',()=>{
 for(const status of ['valid','rejected']){const{props}=setup(false,status);const html=renderToStaticMarkup(render(props));assert.doesNotMatch(html,/Valid &amp; Terbitkan Tiket|Tolak Pendaftaran/);assert.match(html,/institution=3&amp;sort=institution_asc&amp;page=2/);assert.match(html,status==='valid'?/Tiket sudah diterbitkan/:/Alasan sintetis/)}
});


test('surat wali dapat diunduh per anggota paket tanpa menampilkan path penyimpanan',()=>{
 const{props}=setup(true);props.submission.members[0].guardian_consent_url='/admin/validasi/primary/surat-wali';props.submission.members[1].guardian_consent_url='/admin/validasi/child/surat-wali';const html=renderToStaticMarkup(render(props));assert.match(html,/href="\/admin\/validasi\/primary\/surat-wali"/);assert.match(html,/href="\/admin\/validasi\/child\/surat-wali"/);assert.equal((html.match(/Unduh surat persetujuan/g)||[]).length,2);assert.doesNotMatch(html,/guardian-consents|\.enc/);
});
