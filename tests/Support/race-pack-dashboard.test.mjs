import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const url = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const react = pathToFileURL(require.resolve('react')).href;
const ui = url(`import {createElement as h} from ${JSON.stringify(react)}; export const StaffLayout=({children})=>h('main',null,children); export const Field=({label,children})=>h('label',null,label,children); export const Link=({children,href})=>h('a',{href},children); export const Notice=({children})=>h('aside',null,children); export const wib=value=>value;`);
const inertia = url('export const usePage=()=>({props:{errors:{}}});');
const automatic = url('export default ({applied})=>({filters:applied,update(){},reset(){},busy:false,blocked:false,failure:"",retry(){}});');
async function page(name) {
    const source = await readFile(new URL(`../../resources/js/Pages/${name}.tsx`, import.meta.url), 'utf8');
    const code = ts.transpileModule(source, {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
        .replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(name==='../Components/UI'?ui:name==='@inertiajs/react'?inertia:name==='../lib/useAutomaticFilters'?automatic:pathToFileURL(require.resolve(name)).href)}`);
    return (await import(url(code))).default;
}
const Dashboard = await page('RacePackDashboard');
const Detail = await page('RacePackDetail');
const row = {id:'sintetis',name:'Peserta <Sintetis>',bib:'M5 50001',lane:'Umum',batch:'Batch Sintetis',activity:'Fun Run 5K',institution_name:'Umum/Perorangan',jersey_size:'M',collected_at:null,staff:null,method_label:'Belum diambil',receiver_name:null};
const props = {summary:{total:1,collected:0,remaining:1,today:0,updated_at:'2026-11-09',jersey_groups:[{lane:'public',label:'Umum',total:1,jerseys:[{size:'M',total:1,collected:0,remaining:1}]}]},participants:{data:[row],total:1,from:31,current_page:2,links:[]},filters:{lane:'public',pickup:'not_collected'},batches:[],activities:[],staff:[]};

test('dashboard menampilkan ringkasan, distribusi jersey dan filter petugas tanpa data pribadi peserta',()=>{
    const html=renderToStaticMarkup(createElement(Dashboard,props));
    for(const text of ['Peserta bertiket berlaku','Sudah mengambil','Belum mengambil','Pengambilan hari ini','Distribusi jersey per ukuran','Total kebutuhan','Belum diserahkan','Nama peserta atau BIB','Pengambilan saya','Mulai Scan','Perbarui Data']) assert.ok(html.includes(text),text);
    assert.match(html,/Peserta &lt;Sintetis&gt;/);
    assert.match(html,/href="\/petugas\/race-pack\/peserta\/sintetis\?lane=public&amp;pickup=not_collected&amp;page=2"/);
    assert.doesNotMatch(html,/NIK|Riwayat penyakit|Tanggal lahir|Alamat peserta/);
});
test('distribusi jersey menampilkan tabel dan total terpisah untuk Umum dan Undangan',()=>{
    const html=renderToStaticMarkup(createElement(Dashboard,{...props,filters:{},summary:{...props.summary,total:3,collected:1,remaining:2,jersey_groups:[...props.summary.jersey_groups,{lane:'internal',label:'Undangan',total:2,jerseys:[{size:'M',total:2,collected:1,remaining:1}]}]}}));
    const groups=[...html.matchAll(/<section class="race-pack-jersey-group"[\s\S]*?<\/section>/g)].map(match=>match[0]);
    assert.equal(groups.length,2);
    assert.match(groups[0],/Peserta Umum/);
    assert.match(groups[0],/Rekap ukuran jersey Umum/);
    assert.match(groups[0],/1 jersey/);
    assert.match(groups[0],/<td>1<\/td><td>0<\/td><td><strong>1<\/strong>/);
    assert.match(groups[1],/Peserta Undangan/);
    assert.match(groups[1],/Rekap ukuran jersey Undangan/);
    assert.match(groups[1],/2 jersey/);
    assert.match(groups[1],/<td>2<\/td><td>1<\/td><td><strong>1<\/strong>/);
});
test('dashboard kosong menjaga progres nol dan menampilkan pesan kosong',()=>{
    const html=renderToStaticMarkup(createElement(Dashboard,{...props,summary:{...props.summary,total:0,collected:0,remaining:0,jersey_groups:[{lane:'public',label:'Umum',total:0,jerseys:[]},{lane:'internal',label:'Undangan',total:0,jerseys:[]}]},participants:{...props.participants,data:[],total:0,from:null}}));
    assert.match(html,/0<span>%/);
    assert.match(html,/Tidak ada peserta yang sesuai/);
    assert.match(html,/Belum ada data ukuran jersey/);
    assert.doesNotMatch(html,/NaN|Infinity/);
});
test('detail menampilkan data wakil dan catatan dengan escaping serta konteks kembali',()=>{
    const html=renderToStaticMarkup(createElement(Detail,{participant:{...row,collected_at:'2026-11-09',staff:'Petugas Sintetis',method_label:'Diwakilkan',receiver_name:'Wakil Sintetis',representative_whatsapp:'081234567899',note:'Catatan <uji>'},back_url:'/petugas/race-pack/dashboard?staff=me&page=2'}));
    for(const value of ['Wakil Sintetis','081234567899','Catatan &lt;uji&gt;','Petugas Sintetis','Umum/Perorangan']) assert.ok(html.includes(value),value);
    assert.match(html,/href="\/petugas\/race-pack\/dashboard\?staff=me&amp;page=2"/);
    assert.doesNotMatch(html,/NIK|Koreksi pengambilan|Riwayat penyakit/);
});
