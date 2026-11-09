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
const institution = url(`import {createElement as h} from ${JSON.stringify(react)}; export default function InstitutionField(){return h('label',null,'Instansi',h('input',{placeholder:'Semua instansi'}))}`);
const inertia = url('let errors={}; export const setErrors=value=>errors=value; export const usePage=()=>({props:{errors}}); export const router={get(){}}; export const useForm=data=>({data,errors:{},processing:false});');
const ui = url(`import {createElement as h} from ${JSON.stringify(react)};
    export const StaffLayout=({children})=>h('main',null,children);
    export const Field=({label,children,error})=>h('label',null,label,children,error&&h('small',{role:'alert'},error));
    export const Link=({children,href})=>h('a',{href},children); export const api=()=>{};
    export const Notice=({children})=>h('aside',null,children); export const wib=value=>value;`);
const hookSource = await readFile(new URL('../../resources/js/lib/useAutomaticFilters.ts',import.meta.url),'utf8');
const automatic = url(ts.transpileModule(hookSource,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext}}).outputText.replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(name==='@inertiajs/react'?inertia:pathToFileURL(require.resolve(name)).href)}`));
const source = await readFile(new URL('../../resources/js/Pages/Participants.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === '../lib/useAutomaticFilters' ? automatic : name === '../Components/InstitutionField' ? institution : name === '@inertiajs/react' ? inertia : name === '../Components/UI' ? ui : pathToFileURL(require.resolve(name)).href)}`);
const {default: Participants} = await import(url(compiled));
const hooks = await import(inertia);
const columns = Object.entries({name:'Nama peserta',bib:'Nomor BIB',lane:'Jalur',batch:'Batch',activity:'Kategori',institution_name:'Instansi',jersey_size:'Ukuran jersey',role:'Peran peserta',validation_status:'Status validasi',ticket_status:'Status tiket',pickup_status:'Status race pack',booth_status:'Status photo booth'}).map(([key,label])=>({key,label,group:'Operasional',width:20}));
const props = {
    columns, filters:{pickup:'not_collected'},
    tickets:{total:1,from:31,current_page:2,data:[{id:'sintetis',name:'Peserta <Sintetis>',nik:'0000000000000031',bib:'F5 520001',lane:'Umum',batch:'Batch sintetis',activity:'Fun Run 5K',institution_name:'Umum/Perorangan',jersey_size:'M',role:'Peserta utama',validation_status:'Valid',ticket_status:'Berlaku',pickup_status:'Belum diambil',booth_status:'Mengantre'}],links:[]},
    status_options:{validation:{pending:'Menunggu',valid:'Valid',rejected:'Ditolak'},ticket:{valid:'Berlaku',cancelled:'Tidak berlaku',unissued:'Belum terbit'},pickup:{collected:'Sudah diambil',not_collected:'Belum diambil',unissued:'Belum ada tiket'},booth:{none:'Belum tercatat',queued:'Mengantre',showing:'Sedang ditampilkan',done:'Selesai ditampilkan'}},
    selected_institution:null,batches:[],activities:[],
};

test('tabel hanya sepuluh kolom data dan aksi membuka halaman detail dengan konteks filter',()=>{
    hooks.setErrors({});
    const html=renderToStaticMarkup(createElement(Participants,props));
    for(const label of ['No','NIK','Nama','Nomor BIB','Jalur','Batch','Kategori','Instansi','Status Validasi','Status Race Pack','Lihat Detail']) assert.ok(html.includes(label),label);
    assert.match(html,/Peserta &lt;Sintetis&gt;/);
    assert.match(html,/0000000000000031/);
    assert.match(html,/<td class="participant-no">31<\/td>/);
    assert.equal((html.match(/<th scope="col"/g)||[]).length,11);
    assert.match(html,/peserta-ekspor\?pickup=not_collected/);
    assert.match(html,/detail-peserta\/sintetis\?pickup=not_collected&amp;page=2&amp;no=31/);
    assert.doesNotMatch(html,/Atur kolom tabel|Excel lengkap|Filter lanjutan|Terapkan filter|Riwayat penyakit|Tanggal lahir|answers_cipher|nik_hmac|Status photo booth<\/th>/);
});

test('filter tidak valid tampil dekat isian dan keadaan kosong tidak membuat peserta contoh',()=>{
    hooks.setErrors({q:'Pencarian maksimal 150 karakter.'});
    const html=renderToStaticMarkup(createElement(Participants,{...props,tickets:{total:0,data:[],links:[],from:null,current_page:1}}));
    assert.match(html,/role="alert">Pencarian maksimal 150 karakter/);
    assert.match(html,/Belum ada peserta yang sesuai/);
    assert.doesNotMatch(html,/Peserta &lt;Sintetis&gt;/);
});

test('filter pembatalan tersedia dan diteruskan ke ekspor serta tautan detail',()=>{
    hooks.setErrors({});
    const html=renderToStaticMarkup(createElement(Participants,{...props,filters:{cancellation:'not_cancelled'}}));
    for(const label of ['Status pembatalan','Tidak dibatalkan','Dibatalkan']) assert.ok(html.includes(label));
    assert.match(html,/peserta-ekspor\?cancellation=not_cancelled/);
    assert.match(html,/detail-peserta\/sintetis\?cancellation=not_cancelled&amp;page=2/);
});

test('badge Dibatalkan mengikuti status tiket, terpisah dari status validasi historis',()=>{
    hooks.setErrors({});
    for (const state of ['cancelled','valid','unissued']) {
        const html=renderToStaticMarkup(createElement(Participants,{...props,tickets:{...props.tickets,data:[{...props.tickets.data[0],ticket_state:state}]}}));
        assert.equal(html.includes('>Dibatalkan</span>'),state==='cancelled');
        assert.match(html,/status-valid">Valid<\/span>/);
        if(state==='cancelled') assert.match(html,/participant-name">Peserta &lt;Sintetis&gt;<span class="participant-validation status-rejected participant-cancelled">Dibatalkan/);
    }
});

const detailSource = await readFile(new URL('../../resources/js/Pages/ParticipantDetail.tsx', import.meta.url), 'utf8');
const detailCompiled = ts.transpileModule(detailSource,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
    .replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(name==='../Components/UI'?ui:name==='@inertiajs/react'?inertia:pathToFileURL(require.resolve(name)).href)}`);
const {default: ParticipantDetail}=await import(url(detailCompiled));
test('pembatalan pendaftaran menjelaskan paket, menolak race pack yang sudah diambil dan menampilkan audit setelah batal',()=>{
    const cancellation={url:'/admin/peserta/sintetis/batalkan',count:2,cancelled:false,collected:false,reason:null,at:null,actor:null};
    const render=value=>renderToStaticMarkup(createElement(ParticipantDetail,{participant:{name:'Peserta sintetis'},columns:[],back_url:'/admin/peserta',cancellation:{...cancellation,...value}}));
    assert.match(render({}),/2 peserta.*utama dan pendamping/);
    assert.match(render({}),/>Batalkan pendaftaran<\/button>/);
    const single = render({count:1});
    assert.match(single,/Pembatalan Pendaftaran/);
    assert.match(single,/1 peserta/);
    assert.doesNotMatch(single,/utama dan pendamping|Pembatalan Undangan/);
    const collected=render({collected:true});
    assert.match(collected,/race pack peserta atau pendamping sudah diambil/);
    assert.doesNotMatch(collected,/>Batalkan pendaftaran<\/button>/);
    const cancelled=render({cancelled:true,at:'2026-11-08',actor:'Admin Sintetis',reason:'Alasan <uji>'});
    assert.match(cancelled,/Tiket dan QR tidak berlaku/);
    assert.match(cancelled,/Admin Sintetis/);
    assert.match(cancelled,/Alasan &lt;uji&gt;/);
    assert.doesNotMatch(cancelled,/>Batalkan pendaftaran<\/button>/);
});
test('detail memiliki halaman sendiri, data dikelompokkan dan tautan kembali mempertahankan konteks',()=>{
    const html=renderToStaticMarkup(createElement(ParticipantDetail,{
        participant:{no:31,name:'Peserta <Sintetis>',bib:'F5 520001',activity:'Fun Run 5K',lane:'Umum',nik:'0000000000000031',birth_date:'2000-01-01',pickup_note:'Catatan <sintetis>'},
        columns:[{key:'nik',label:'NIK',group:'Identitas'},{key:'birth_date',label:'Tanggal Lahir',group:'Identitas'},{key:'pickup_note',label:'Catatan Petugas',group:'Race Pack'}],
        back_url:'/admin/peserta?pickup=not_collected&page=2',
    }));
    for(const text of ['Identitas','Race Pack','0000000000000031','01/01/2000','Catatan &lt;sintetis&gt;'])assert.ok(html.includes(text),text);
    assert.doesNotMatch(html,/No pada daftar/);
    assert.match(html,/Kembali ke Daftar Peserta/);
    assert.match(html,/href="\/admin\/peserta\?pickup=not_collected&amp;page=2"/);
});

test('Hubungan Peserta hanya tampil bila ada pasangan, termasuk pendamping dan pasangan belum memiliki BIB',()=>{
    const columns=[{key:'name',label:'Nama Lengkap Peserta',group:'Identitas'},{key:'role',label:'Peran Peserta',group:'Hubungan Peserta'},{key:'partner_name',label:'Nama Pasangan Peserta/Pendamping',group:'Hubungan Peserta'},{key:'partner_bib',label:'BIB Pasangan',group:'Hubungan Peserta'}];
    const render=participant=>renderToStaticMarkup(createElement(ParticipantDetail,{participant:{name:'Peserta Sintetis',role:'Peserta utama',...participant},columns,back_url:'/admin/peserta'}));
    for(const participant of [{partner_name:null,partner_bib:null},{partner_name:'',partner_bib:''}]) {
        const html=render(participant);
        assert.match(html,/Identitas/);
        assert.doesNotMatch(html,/Hubungan Peserta|Peran Peserta|Nama Pasangan Peserta\/Pendamping|BIB Pasangan/);
    }
    for(const participant of [{partner_name:'Pendamping Sintetis',partner_bib:'F2 70001'},{partner_name:'Pendamping Menunggu',partner_bib:null},{role:'Pendamping',partner_name:'Peserta Utama Sintetis',partner_bib:'M2 70002'}]) {
        const html=render(participant);
        assert.match(html,/Hubungan Peserta/);
        assert.ok(html.includes(participant.partner_name));
        assert.ok(html.includes(participant.role||'Peserta utama'));
    }
});
