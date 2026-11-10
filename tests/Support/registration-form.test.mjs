import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const dataUrl = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const react = pathToFileURL(require.resolve('react')).href;
// Render halaman nyata; transport Inertia dan layout tidak memerlukan browser pada pemeriksaan field.
const stubs = {
    '@inertiajs/react': dataUrl(`
        let errors={}, submissionErrors={}, companionEnabled=false, disabilityEnabled=false, submissionForm;
        export const setSubmissionErrors=value=>{submissionErrors=value};
        export const setCompanionEnabled=value=>{companionEnabled=value;disabilityEnabled=value};
        export const setDisabilityEnabled=value=>{disabilityEnabled=value};
        export const getSubmissionForm=()=>submissionForm;
        export const setErrors=value=>{errors=value};
        export const router={}; export const usePage=()=>({props:{errors:{}}});
        export const useForm=data=>{
            const form={data:"has_companion" in data?{...data,is_disabled:disabilityEnabled,has_companion:companionEnabled}:data,
                errors:"nik" in data?errors:submissionErrors,processing:false,
                setData(key,value){if(typeof key==='function')this.data=key(this.data);else this.data[key]=value},clearErrors(){this.errors={}}};
            if("has_companion" in data)submissionForm=form;
            return form;
        };`),
    '../Components/UI': dataUrl(`import {createElement as h} from ${JSON.stringify(react)};
        export const PublicLayout=({children})=>h('main',null,children); export const StaffLayout=PublicLayout; export const api=()=>{};
        export const Field=({label,children,error,hint})=>h('label',null,label,children,hint&&h('small',null,hint),error&&h('small',{role:'alert'},error));
        export const Notice=({children})=>h('aside',null,children);
        export const Link=({children})=>h('a',null,children);
        export const ArrowRight=()=>null, states={open:'Dibuka'}, useServerNow=()=>Date.now(), duration=()=>'', wib=()=>'';`),
    '../Components/Registration': dataUrl('export const RegistrationAccess=({children})=>children;'),
    '../Components/Turnstile': dataUrl('export default ()=>null;'),
    '../Components/ParticipantNameField': dataUrl('export default ()=>null;'),
    '../lib/participantName': dataUrl("export const inspectName=name=>({titles:false,initial:name==='H. Ahmad Sintetis'});"),
};
const automaticSource = await readFile(new URL('../../resources/js/lib/useAutomaticFilters.ts',import.meta.url),'utf8');
stubs['../lib/useAutomaticFilters'] = dataUrl(ts.transpileModule(automaticSource,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext}}).outputText.replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(name==='@inertiajs/react'?stubs[name]:pathToFileURL(require.resolve(name)).href)}`));
const alertSource = await readFile(new URL('../../resources/js/Components/RegistrationAlert.tsx', import.meta.url), 'utf8');
const alertModule = dataUrl(ts.transpileModule(alertSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(pathToFileURL(require.resolve(name)).href)}`));
stubs['../Components/RegistrationAlert'] = alertModule;
const { default: RegistrationAlert } = await import(alertModule);
const selectSource = await readFile(new URL('../../resources/js/Components/SearchSelect.tsx', import.meta.url), 'utf8');
const selectModule = dataUrl(ts.transpileModule(selectSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(pathToFileURL(require.resolve(name)).href)}`));
const institutionSource = await readFile(new URL('../../resources/js/Components/InstitutionField.tsx', import.meta.url), 'utf8');
stubs['../Components/InstitutionField'] = dataUrl(ts.transpileModule(institutionSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === './SearchSelect' ? selectModule : pathToFileURL(require.resolve(name)).href)}`));
const addressSource = await readFile(new URL('../../resources/js/Components/AddressFields.tsx', import.meta.url), 'utf8');
const addressModule = dataUrl(ts.transpileModule(addressSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === './SearchSelect' ? selectModule : pathToFileURL(require.resolve(name)).href)}`));
stubs['../Components/AddressFields'] = addressModule;
const { default: AddressFields, GenderField, emptyRegions } = await import(addressModule);
const nameFieldSource = await readFile(new URL('../../resources/js/Components/ParticipantNameField.tsx', import.meta.url), 'utf8');
stubs['../Components/ParticipantNameField'] = dataUrl(ts.transpileModule(nameFieldSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText.replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === './UI' ? stubs['../Components/UI'] : stubs[name] || pathToFileURL(require.resolve(name)).href)}`));
const guardianSource = await readFile(new URL('../../resources/js/lib/guardianConsent.ts', import.meta.url), 'utf8');
stubs['../lib/guardianConsent'] = dataUrl(ts.transpileModule(guardianSource, {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext}}).outputText);
const { guardianConsentRequired } = await import(stubs['../lib/guardianConsent']);
const fieldsSource = await readFile(new URL('../../resources/js/Components/ParticipantFields.tsx', import.meta.url), 'utf8');
stubs['../Components/ParticipantFields'] = dataUrl(ts.transpileModule(fieldsSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText.replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name.replace('./', '../Components/')] || stubs[name] || pathToFileURL(require.resolve(name)).href)}`));
const {default: ParticipantFields, emptyParticipant} = await import(stubs['../Components/ParticipantFields']);
const source = await readFile(new URL('../../resources/js/Pages/Register.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name] || pathToFileURL(require.resolve(name)).href)}`);
const { default: Register } = await import(dataUrl(compiled));
const props = { event_date: '2026-12-12', name_policy: {}, public_institution: { name: 'Umum/Perorangan' }, options: [{ id: 1, batch: 'Batch Sintetis', activity: 'Fun Run 5K', participant_type: 'Umum', state: 'open' }], institutions: [], settings: { jersey_sizes: ['M'], reservation_minutes: 10 }, reservation: null, consent: [], local_bypass: true, server_time: new Date().toISOString() };
const render = extra => renderToStaticMarkup(createElement(Register, { ...props, ...extra }));
const { setErrors } = await import(stubs['@inertiajs/react']);

for (const invitation of [null, { name: 'Undangan Sintetis', institution_id: null }]) {
    test(`field identitas dan perlindungan tetap tersedia pada formulir ${invitation ? 'Undangan' : 'Umum'}`, () => {
        const html = render({ invitation });
        assert.match(html, /NIK \(16 digit\)/);
        assert.match(html, /<input[^>]*pattern="\[0-9\]\{16\}"[^>]*required/);
        assert.match(html, /Nomor HP \/ WhatsApp aktif/);
        assert.match(html, /<input[^>]*type="tel"[^>]*required/);
        if (invitation) assert.match(html, /Lanjutkan Isi Data/);
        else assert.match(html, /Mode development/);
        assert.doesNotMatch(html, /Pendaftaran belum siap/);
        if (invitation) { assert.match(html, /role="combobox"/); assert.doesNotMatch(html, /Ketik nama instansi Anda/); }
        else {
            assert.doesNotMatch(html, /Kategori: Fun Run 5K|Instansi: Umum\/Perorangan|Kategori dan instansi peserta Umum ditentukan otomatis/);
            assert.doesNotMatch(html, /<input[^>]*maxLength="150"/);
        }
    });
}

test('NIK draf pribadi dikunci dan WhatsApp terisi tanpa memberikan persetujuan otomatis', () => {
    const html = render({ invitation: { name: 'Undangan pribadi', institution_id: null, institution_name: 'Instansi Sintetis' }, draft: { nik: '0000000000000100', whatsapp: '081234567890' } });
    assert.match(html, /<input[^>]*readOnly=""[^>]*value="0000000000000100"/);
    assert.match(html, /value="081234567890"/);
    assert.doesNotMatch(html, /checked=""/);
});

test('kesalahan NIK dari server muncul dekat isian dan menandai isian tidak valid', () => {
    const message = 'NIK ini sudah terdaftar. Gunakan tautan tiket yang telah disimpan atau hubungi panitia.';
    setErrors({ nik: message });
    try {
        const html = render();
        assert.match(html, /<input[^>]*pattern="\[0-9\]\{16\}"[^>]*aria-invalid="true"/);
        assert.ok(html.includes(`<small role="alert">${message}</small></label>`));
        assert.doesNotMatch(html, /<aside>NIK ini sudah terdaftar/);
    } finally {
        setErrors({});
    }
});


test('modal HAKORDIA memberi nama/deskripsi aksesibel dan pesan server tetap berupa teks', () => {
    const html = renderToStaticMarkup(createElement(RegistrationAlert, { message: '<script>uji</script>', onClose() {} }));
    assert.match(html, /<dialog[^>]*role="alertdialog"[^>]*aria-modal="true"[^>]*aria-labelledby="[^"]+"[^>]*aria-describedby="[^"]+"/);
    assert.match(html, /HAKORDIA BEDAS RUN 2026/);
    assert.match(html, /Pendaftaran belum berhasil/);
    assert.match(html, /&lt;script&gt;uji&lt;\/script&gt;/);
    assert.doesNotMatch(html, /<script>/);
    assert.match(html, /type="button"[^>]*autofocus=""[^>]*>Perbaiki data/);
});


test('alamat menyediakan empat combobox berlabel dan jenis kelamin memakai radio wajib tanpa pilihan awal', () => {
    const html = renderToStaticMarkup(createElement(AddressFields, { value: emptyRegions, errors: {}, onChange() {} }));
    assert.equal((html.match(/role="combobox"/g) || []).length, 4);
    for (const label of ['Provinsi', 'Kota/Kabupaten', 'Kecamatan', 'Kelurahan/Desa']) assert.ok(html.includes(label));
    assert.equal((html.match(/disabled=""/g) || []).length, 6);
    const gender = renderToStaticMarkup(createElement(GenderField, { value: '', onChange() {} }));
    assert.equal((gender.match(/type="radio"/g) || []).length, 2);
    assert.equal((gender.match(/required=""/g) || []).length, 2);
    assert.doesNotMatch(gender, /checked=""/);
});

for (const invitation of [null, { name: 'Undangan Sintetis', institution_id: null }]) {
    test(`size chart lengan pendek langsung tersedia pada formulir ${invitation ? 'Undangan' : 'Umum'}`, () => {
        const html = render({ invitation, reservation: { id: 'hold-sintetis', allocation_id: 1, institution_id: null, institution_name: 'Umum/Perorangan', nik: '0000000000000001', whatsapp: '081234567890', duration_minutes: 10, expires_at: new Date(Date.now() + 600000).toISOString() } });
        assert.match(html, /<section class="jersey-size-guide"[^>]*aria-labelledby="jersey-size-title"/);
        assert.doesNotMatch(html, /<details class="jersey-size-guide"|<summary[^>]*>.*Panduan ukuran jersey/);
        assert.match(html, /src="\/assets\/jersey-size-chart-short-sleeve.webp"[^>]*width="1600"[^>]*height="1600"/);
        assert.match(html, /<th scope="row">S<\/th><td>64<\/td><td>50<\/td><td>21<\/td><td>16.5<\/td>/);
        assert.match(html, /<th scope="row">5XL<\/th><td>75<\/td><td>64<\/td><td>28<\/td><td>20<\/td>/);
        assert.doesNotMatch(html, /<th scope="row">XS<\/th>/);
    });
}

const loadPage = async name => {
    const source = await readFile(new URL(`../../resources/js/Pages/${name}.tsx`, import.meta.url), 'utf8');
    const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
        .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name] || pathToFileURL(require.resolve(name)).href)}`);
    return import(dataUrl(compiled));
};
// Use the real ticket markup in lookup results, including its QR/download gates.
stubs['../lib/downloadTicketImage'] = dataUrl(ts.transpileModule(await readFile(new URL('../../resources/js/lib/downloadTicketImage.ts', import.meta.url), 'utf8'), {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext}}).outputText);
const ticketSource = await readFile(new URL('../../resources/js/Pages/Ticket.tsx', import.meta.url), 'utf8');
stubs['./Ticket'] = dataUrl(ts.transpileModule(ticketSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name] || pathToFileURL(require.resolve(name)).href)}`));
const {default: CheckTicket} = await loadPage('CheckTicket');
const {TicketContent} = await import(stubs['./Ticket']);
const {default: Submission} = await loadPage('Submission');
const {default: ReviewSubmissions} = await loadPage('ReviewSubmissions');
const check = (result, race_pack_info) => renderToStaticMarkup(createElement(CheckTicket, {result, race_pack_info, local_bypass: true}));
test('kartu tiket memuat batch dan informasi race pack dalam kartu serta mempertahankan QR terpisah dari dekorasi', () => {
    const html = renderToStaticMarkup(createElement(TicketContent, {ticket: {name:'Peserta Sintetis',bib:'M5 50001',activity:'Fun Run 5K',batch:'Batch 3 Sintetis',status:'valid'},access:'synthetic-access',race_pack_info:'10 Desember 2026\nLokasi <sintetis>'}));
    const card = html.match(/<article class="digital-ticket">([\s\S]*?)<\/article>/)[1];
    for(const text of ['Batch pendaftaran','Batch 3 Sintetis','Pengambilan race pack','10 Desember 2026','Lokasi &lt;sintetis&gt;','Hari acara']) assert.ok(card.includes(text),text);
    assert.match(card,/src="\/tiket\/synthetic-access\/gambar"/);
    assert.doesNotMatch(card,/<script>/);
    assert.match(html,/<button[^>]*disabled=""[^>]*>[\s\S]*Unduh Tiket PNG/);
});
test('cek tiket hanya meminta NIK dan tidak memperlihatkan QR untuk pengajuan pending/ditolak', () => {
    for (const result of [{status: 'pending'}, {status: 'rejected', reason: 'Persyaratan tidak terpenuhi.'}]) {
        const html = check(result);
        assert.match(html, /NIK \(16 digit\)/);
        assert.match(html, /pattern="\[0-9\]\{16\}"/);
        assert.doesNotMatch(html, /Kode akses|Perbaiki Data|digital-ticket-image|ticket-qr|Unduh Tiket PNG/);
        assert.match(html, result.status === 'pending' ? /Menunggu validasi admin/ : /Persyaratan tidak terpenuhi/);
    }
    const html = check({status: 'valid', access: 'synthetic-token', ticket: {name: 'Peserta Sintetis', bib: 'M5 520001', activity: 'Fun Run 5K', status: 'valid'}});
    assert.match(html, /Valid · Data sudah disetujui admin/);
    assert.match(html, /M5 520001/);
    assert.match(html, /src="\/tiket\/synthetic-token\/gambar"/);
    assert.match(html, /Unduh Tiket PNG/);
});
test('bukti pengajuan tanpa tiket mengarahkan peserta ke halaman Cek Tiket', () => {
    const html = renderToStaticMarkup(createElement(Submission, {submission: {id: 'synthetic', status: 'pending', created_at: '2026-11-04', rejection_reason: null}, ticket_url: null}));
    assert.match(html, /Pendaftaran berhasil dikirim/);
    assert.match(html, /Cek Tiket dengan NIK/);
    assert.doesNotMatch(html, /digital-ticket-image|ticket-qr|Lihat Tiket|Unduh Tiket/);
});
test('cek tiket paket menampilkan dua kartu, QR dan unduhan terpisah hanya saat Valid', () => {
    const primary = {access: 'synthetic-main', ticket: {name: 'Peserta Utama Sintetis', bib: 'M2 530001', activity: 'Inclusive Walk 2K', batch:'Batch Undangan Sintetis', status: 'valid'}};
    const companion = {access: 'synthetic-companion', ticket: {...primary.ticket, name: 'Pendamping Sintetis', bib: 'F2 530002'}};
    const html = check({status: 'valid', ...primary, companion}, 'Lokasi pengambilan Undangan sintetis');
    assert.equal((html.match(/Batch Undangan Sintetis/g)||[]).length,2);
    assert.equal((html.match(/Lokasi pengambilan Undangan sintetis/g)||[]).length,2);
    for (const text of ['Tiket Peserta Utama', 'Tiket Pendamping', primary.ticket.name, companion.ticket.name, 'M2 530001', 'F2 530002']) assert.ok(html.includes(text), text);
    for (const access of [primary.access, companion.access]) {
        assert.ok(html.includes(`src="/tiket/${access}/gambar"`));
    }
    assert.equal((html.match(/class="digital-ticket"/g) || []).length, 2);
    assert.equal((html.match(/<h1/g) || []).length, 1);
    assert.doesNotMatch(html, /is_disabled|disabilitas/);
    for (const status of ['pending', 'rejected']) assert.doesNotMatch(check({status, ...primary, companion}), /digital-ticket-image|ticket-qr|Unduh Tiket PNG|Pendamping Sintetis/);
    assert.equal((check({status: 'valid', ...primary}).match(/class="digital-ticket"/g) || []).length, 1);
});
test('menu validasi memuat hasil final dan filter kedua jalur', () => {
    const html = renderToStaticMarkup(createElement(ReviewSubmissions, {submissions: {data: [], total: 0, links: []}, filters: {}, allocations: []}));
    assert.match(html, /Belum diproses/);
    assert.match(html, /<option value="valid">Valid/);
    assert.match(html, /<option value="rejected">Ditolak/);
    assert.match(html, /Umum/);
    assert.match(html, /Undangan/);
    assert.doesNotMatch(html, /Perlu perbaikan/);
});

const previewSource = await readFile(new URL('../../resources/js/Components/InstitutionImportPreview.tsx', import.meta.url), 'utf8');
stubs['../Components/InstitutionImportPreview'] = dataUrl(ts.transpileModule(previewSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText.replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === './UI' ? stubs['../Components/UI'] : pathToFileURL(require.resolve(name)).href)}`));
const {default: Institutions} = await loadPage('Institutions');
test('master instansi menyediakan template, file xlsx, dan blokir impor untuk baris bermasalah', () => {
    const html = renderToStaticMarkup(createElement(Institutions, {institutions: {data: [], total: 0, links: []}, filters: {}, preview: {id:'synthetic', page:1, total:1, expires_at:Date.now(), counts:{new:0,existing:0,duplicate:0,invalid:1,blank:0}, result:null, rows:[{row:2,name:'Nama Sintetis',status:'invalid',reason:'Formula Excel tidak diperbolehkan.'}]}}));
    assert.match(html, /Unduh Template Excel/);
    assert.match(html, /accept=".xlsx"/);
    assert.match(html, /Formula Excel tidak diperbolehkan/);
    assert.match(html, /<button[^>]*disabled=""[^>]*>Konfirmasi Impor/);
    assert.match(html, /Tidak ada data yang disimpan/);
});


test('draf baru membuka isian NIK dan WhatsApp bagi peserta tanpa data pribadi dari admin', () => {
    const html = render({ invitation: { name: 'Penerima Sintetis', institution_name: 'Instansi Sintetis' }, draft: { name: 'Penerima Sintetis' } });
    assert.match(html, /<input[^>]*pattern="\[0-9\]\{16\}"[^>]*value=""/);
    assert.doesNotMatch(html, /<input[^>]*pattern="\[0-9\]\{16\}"[^>]*readOnly/);
    assert.match(html, /<input[^>]*type="tel"[^>]*value=""/);
});

test('nama undangan terisi dari draf dan tetap dapat diedit setelah reservasi', () => {
    const html = render({ invitation: { name: 'Penerima Sintetis', institution_name: 'Instansi Sintetis' }, draft: { name: 'Penerima Sintetis' }, reservation: { id: 'synthetic', allocation_id: 1, expires_at: new Date(Date.now() + 600000).toISOString(), duration_minutes: 10, nik: '0000000000000100', whatsapp: '081234567890', institution_name: 'Instansi Sintetis' } });
    assert.match(html, /Nama dari panitia bisa Anda ubah/);
    assert.match(html, /<input[^>]*value="Penerima Sintetis"/);
    assert.doesNotMatch(html, /<input[^>]*readOnly=""[^>]*value="Penerima Sintetis"/);
    assert.doesNotMatch(html, /Nama ditentukan panitia/);
    for (const label of ['Tanggal lahir', 'Kontak darurat', 'Provinsi', 'Jenis kelamin', 'Ukuran kaos']) assert.ok(html.includes(label), label);
});


test('nama draf tetap editable dan konfirmasi inisial admin tidak otomatis menyetujui peserta',()=>{
    const html=render({invitation:{name:'H. Ahmad Sintetis',institution_name:'Instansi Sintetis'},draft:{name:'H. Ahmad Sintetis',name_initial_confirmed:true},reservation:{id:'synthetic',allocation_id:1,expires_at:new Date(Date.now()+600000).toISOString(),duration_minutes:10,nik:'0000000000000001',whatsapp:'081234567890'}});
    assert.match(html,/value="H. Ahmad Sintetis"/);assert.doesNotMatch(html,/<input[^>]*readOnly[^>]*value="H. Ahmad Sintetis"/);
    assert.match(html,/id="participant-name-initial"[^>]*type="checkbox"/);
    assert.doesNotMatch(html,/<input[^>]*id="participant-name-initial"[^>]*checked/);
});

test('form admin draf hanya meminta batch, nama, instansi dan nomor khusus', async () => {
    const reactState = dataUrl(`export * from ${JSON.stringify(react)}; export const useState = value => [value === null ? 'new' : value, () => {}];`);
    const nameSource = await readFile(new URL('../../resources/js/Components/ParticipantNameField.tsx', import.meta.url), 'utf8');
    const nameModule = dataUrl(ts.transpileModule(nameSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText.replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === './UI' ? stubs['../Components/UI'] : stubs[name] || pathToFileURL(require.resolve(name)).href)}`));
    const draftSource = await readFile(new URL('../../resources/js/Components/InvitationDrafts.tsx', import.meta.url), 'utf8');
    const draftModule = dataUrl(ts.transpileModule(draftSource, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText.replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === 'react' ? reactState : name === './ParticipantNameField' ? nameModule : stubs[name.replace('./', '../Components/')] || pathToFileURL(require.resolve(name)).href)}`));
    const { default: Drafts } = await import(draftModule);
    const html = renderToStaticMarkup(createElement(Drafts, { drafts: [], batches: [{ id: 1, name: 'Batch Sintetis' }], policy: {}, prefix: '53' }));
    for (const label of ['Batch Undangan', 'Nama lengkap tanpa gelar', 'Instansi', 'Nomor urut BIB khusus']) assert.ok(html.includes(label), label);
    assert.doesNotMatch(html, /NIK|WhatsApp|Tanggal lahir|Kontak darurat|Wilayah alamat|Golongan darah|Riwayat penyakit|type="datetime-local"/);
    assert.equal((html.match(/<select/g) || []).length, 1);
    assert.equal((html.match(/<input/g) || []).length, 3);
});


for (const invitation of [null, { name: 'Undangan tanpa batas waktu', institution_name: 'Instansi Sintetis', accepting: true }]) {
    test(`batas waktu hanya berlaku pada ${invitation ? 'Umum, bukan formulir Undangan' : 'reservasi Umum'}`, () => {
        const html = render({ invitation, reservation: { id: 'synthetic', allocation_id: 1, expires_at: new Date(Date.now() - 60000).toISOString(), nik: '0000000000000010', whatsapp: '081234567890', duration_minutes: 10 } });
        if (invitation) {
            assert.doesNotMatch(html, /hold-timer|Sisa waktu|Waktu reservasi berakhir|Reservasi awal|Batalkan reservasi/);
            assert.match(html, /Pengisian tanpa batas durasi/);
            assert.match(html, /Ubah Kategori atau Identitas/);
            assert.doesNotMatch(html, /<button[^>]*disabled=""[^>]*>Periksa Ringkasan/);
        } else {
            assert.match(html, /hold-timer expired/);
            assert.match(html, /Waktu reservasi berakhir/);
            assert.match(html, /Reservasi awal 10 menit/);
        }
    });
}


const { setCompanionEnabled, setDisabilityEnabled, setSubmissionErrors, getSubmissionForm } = await import(stubs['@inertiajs/react']);
const companionHold = { id: 'synthetic', allocation_id: 1, expires_at: new Date(Date.now() + 600000).toISOString(), duration_minutes: 10, nik: '0000000000000010', whatsapp: '081234567890' };
test('opsi pendamping tersembunyi sebelum disabilitas dipilih dan disabilitas tetap opsional', () => {
    const invited = render({ invitation: { name: 'Undangan Sintetis' }, reservation: companionHold });
    assert.match(invited, /Saya penyandang disabilitas/);
    assert.doesNotMatch(invited, /Saya membawa satu pendamping/);
    assert.doesNotMatch(invited, /<legend>Data Pendamping|checked=""/);
    const publicHtml = render({ invitation: null, reservation: companionHold });
    assert.doesNotMatch(publicHtml, /Saya penyandang disabilitas|Saya membawa satu pendamping|Data Pendamping/);
});
test('disabilitas dapat dipilih tanpa membuka atau mewajibkan formulir pendamping', () => {
    setDisabilityEnabled(true);
    try {
        const html = render({ invitation: { name: 'Undangan Sintetis' }, reservation: companionHold });
        assert.match(html, /Saya membawa satu pendamping/);
        assert.match(html, /Pendamping opsional/);
        assert.doesNotMatch(html, /<legend>Data Pendamping/);
        assert.doesNotMatch(html, /id="participant-companion"[^>]*checked/);
    } finally {
        setDisabilityEnabled(false);
    }
});

test('pendamping memiliki formulir lengkap, identitas nama dan grup radio terpisah, serta pesan dekat isian', () => {
    setCompanionEnabled(true); setSubmissionErrors({ 'companion.nik': 'NIK pendamping sudah digunakan.' });
    const html = render({ invitation: { name: 'Undangan Sintetis' }, reservation: companionHold });
    assert.match(html, /<legend>Data Pendamping/);
    assert.match(html, /NIK pendamping sudah digunakan/);
    assert.match(html, /id="companion-name"/); assert.match(html, /id="participant-name"/);
    assert.match(html, /name="gender"/); assert.match(html, /name="companion-gender"/);
    assert.equal((html.match(/autoComplete="street-address"/g) || []).length, 2);
    assert.equal((html.match(/<legend>Wilayah alamat/g) || []).length, 2);
    assert.match(html, /membutuhkan dua slot/);
    setCompanionEnabled(false); setSubmissionErrors({});
});
test('hasil paket Valid menampilkan dua QR berbeda tanpa informasi disabilitas', async () => {
    const source = await readFile(new URL('../../resources/js/Pages/Submission.tsx', import.meta.url), 'utf8');
    const compiled = dataUrl(ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText.replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name] || pathToFileURL(require.resolve(name)).href)}`));
    const { default: Submission } = await import(compiled);
    const members = [{ name: 'Utama Sintetis', role: 'Peserta utama', bib: 'M2 530001', ticket_url: '/tiket/a', qr_url: '/tiket/a/qr' }, { name: 'Pendamping Sintetis', role: 'Pendamping', bib: 'F2 530002', ticket_url: '/tiket/b', qr_url: '/tiket/b/qr' }];
    const html = renderToStaticMarkup(createElement(Submission, { submission: { id: 'synthetic', status: 'valid', created_at: new Date().toISOString() }, ticket_url: '/tiket/a', members }));
    assert.match(html, /src="\/tiket\/a\/qr"/); assert.match(html, /src="\/tiket\/b\/qr"/);
    assert.doesNotMatch(html, /is_disabled|disabilitas|NIK pendamping/);
    const pending = renderToStaticMarkup(createElement(Submission, { submission: { id: 'synthetic', status: 'pending', created_at: new Date().toISOString() }, ticket_url: null, members: members.map(member => ({ ...member, ticket_url: null, qr_url: null, bib: null })) }));
    assert.doesNotMatch(pending, /src="\/tiket/);
});

const bibSettingsSource = await readFile(new URL('../../resources/js/Components/BibSettings.tsx', import.meta.url), 'utf8');
const {default: BibSettings} = await import(dataUrl(ts.transpileModule(bibSettingsSource, {compilerOptions:{target:ts.ScriptTarget.ES2022,jsx:ts.JsxEmit.ReactJSX,module:ts.ModuleKind.ESNext}}).outputText.replace(/from (['"])([^'"]+)\1/g, (_,quote,name)=>`from ${JSON.stringify(name === './UI' ? stubs['../Components/UI'] : stubs[name] || pathToFileURL(require.resolve(name)).href)}`)));
test('pengaturan BIB menyediakan tiga prefix dengan default 5, 9, dan seri bersama 7',()=>{
    const html=renderToStaticMarkup(createElement(BibSettings,{series:[]}));
    assert.match(html,/Prefix Umum/);assert.match(html,/Prefix Undangan/);assert.match(html,/Prefix Disabilitas &amp; Pendamping/);
    for(const value of ['5','9','7'])assert.match(html,new RegExp('value="'+value+'"'));
    assert.equal((html.match(/<input/g)||[]).length,3);assert.match(html,/berbagi satu seri nomor/);
});
test('pengaturan BIB mempertahankan prefix tersimpan dan mengunci seri yang telah dipakai',()=>{
    const html=renderToStaticMarkup(createElement(BibSettings,{series:[{lane:'public',prefix:'53',locked:true},{lane:'internal',prefix:'55',locked:true},{lane:'inclusive',prefix:'07',locked:true}]}));
    for(const value of ['53','55','07'])assert.match(html,new RegExp('value="'+value+'"'));
    assert.equal((html.match(/readOnly=""/g)||[]).length,3);
});


test('surat wali mengikuti usia tepat pada hari acara dan bukan hari pendaftaran', () => {
    for (const [dob, expected] of [['2009-12-13', true], ['2009-12-12', false], ['2009-12-11', false], ['2000-01-01', false], ['', false]]) {
        assert.equal(guardianConsentRequired(dob, '2026-12-12'), expected, dob);
    }
});

test('unggahan wajib muncul untuk anak pada Umum maupun Undangan, nama berkas tetap aman', () => {
    const hold = {id:'synthetic', allocation_id:1, expires_at:'2099-01-01T00:00:00Z', nik:'0000000000000001',whatsapp:'081234567890',duration_minutes:10};
    for (const invitation of [null, {name:'Undangan Sintetis'}]) {
        const html = render({reservation:hold, invitation, draft:{name:'Anak Sintetis',birth_date:'2010-01-01'}});
        assert.match(html,/Usia belum 17 tahun/);
        assert.match(html,/<input[^>]*type="file"[^>]*required/);
        assert.match(html,/surat-persetujuan-orang-tua.pdf/);
        assert.match(html,/maksimal 5 MB/);
        assert.doesNotMatch(render({reservation:hold,invitation,draft:{birth_date:'2009-12-12'}}),/type="file"/);
    }
});


test('tanggal lahir dewasa hanya membuang lampiran dan kontrol file membatasi ukuran/ekstensi', () => {
    const changes = [];
    const file = {name:'surat<script>.pdf',size:1024};
    const tree = ParticipantFields({value:{...emptyParticipant,birth_date:'2010-01-01',guardian_consent:file},onChange:change=>changes.push(change),errors:{guardian_consent:'Pesan server sintetis'},policy:{},sizes:['M'],eventDate:'2026-12-12',prefix:'companion'});
    const find = (node, predicate) => !node || typeof node !== 'object' ? null : Array.isArray(node) ? node.map(child=>find(child,predicate)).find(Boolean) : predicate(node) ? node : find(node.props?.children,predicate);
    const dob = find(tree,node=>node.type==='input'&&node.props.type==='date');
    dob.props.onChange({target:{value:'2009-12-12'}});
    assert.deepEqual(changes.pop(),{birth_date:'2009-12-12',guardian_consent:null});
    const input = find(tree,node=>node.type==='input'&&node.props.type==='file');
    assert.equal(input.props.id,'companion-guardian-consent');
    assert.equal(input.props.required,false); // Berkas tetap dalam state setelah kembali dari ringkasan.
    for (const [candidate, expected] of [[file,file],[{name:'file.pdf',size:5*1024*1024+1},null],[{name:'file.exe',size:1},null]]) {
        let validity='',reported=false;
        input.props.onChange({target:{files:[candidate],setCustomValidity:message=>{validity=message},reportValidity:()=>{reported=true}}});
        assert.equal(changes.pop().guardian_consent,expected);
        assert.equal(!!validity,expected===null);assert.equal(reported,expected===null);
    }
    const html = renderToStaticMarkup(tree);
    assert.match(html,/surat&lt;script&gt;.pdf/);assert.match(html,/Pesan server sintetis/);
});


test('melepas disabilitas membersihkan pilihan, isian dan lampiran pendamping', async () => {
    const hooks = dataUrl('export const useState=initial=>[initial,()=>{}];export const useRef=value=>({current:value});');
    const testSource = ts.transpileModule(source + '\nexport { RegistrationForm };', { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
        .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === 'react' ? hooks : stubs[name] || pathToFileURL(require.resolve(name)).href)}`);
    const { RegistrationForm } = await import(dataUrl(testSource));
    const elements = (tree, type) => {
        if (Array.isArray(tree)) return tree.flatMap(child => elements(child, type));
        if (!tree?.props) return [];
        return [...(tree.type === type ? [tree] : []), ...elements(tree.props.children, type)];
    };
    setCompanionEnabled(true);
    try {
        const tree = RegistrationForm({ ...props, invitation: { name: 'Undangan Sintetis' }, reservation: companionHold, invitationStarted: true, onInvitationStart() {} });
        const form = getSubmissionForm();
        form.data.companion = { ...form.data.companion, name: 'Pendamping sintetis', nik: '0000000000000011', whatsapp: '081234567891', consent: true, guardian_consent: { name: 'surat.pdf' } };
        elements(tree, 'input').find(input => input.props.id === 'participant-disability').props.onChange({ target: { checked: false } });
        assert.equal(form.data.is_disabled, false);
        assert.equal(form.data.has_companion, false);
        for (const key of ['name', 'nik', 'whatsapp']) assert.equal(form.data.companion[key], '');
        assert.equal(form.data.companion.guardian_consent, null);
        assert.equal(form.data.companion.consent, false);
    } finally {
        setCompanionEnabled(false);
    }
});
