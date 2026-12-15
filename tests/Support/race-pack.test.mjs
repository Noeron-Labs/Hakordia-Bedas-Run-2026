import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const url = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const react = pathToFileURL(require.resolve('react')).href;
const hooksUrl = url(`let state=[],index=0,refs=[],refIndex=0;
    export const reset=()=>{state=[];index=0;refs=[];refIndex=0};
    export const render=()=>{index=0;refIndex=0};
    export const useEffect=()=>{};
    export const useRef=initial=>{const i=refIndex++;return refs[i]??={current:initial}};
    export const useState=initial=>{const i=index++;if(!(i in state))state[i]=typeof initial==='function'?initial():initial;return[state[i],value=>{state[i]=value}]};`);
const inertia = url(`export const usePage=()=>({props:{user:{role:'admin'}}});`);
const uiUrl = url(`import {createElement as h} from ${JSON.stringify(react)};
    let handler; export const setup=value=>handler=value; export const api=(...args)=>handler(...args);
    export const StaffLayout=({children})=>h('main',null,children);
    export const Link=props=>h('a',props);
    export const Field=({label,children,error})=>h('label',null,label,children,error&&h('small',{role:'alert'},error));
    export const Notice=({children})=>h('aside',null,children); export const wib=value=>value;`);
const scannerUrl = url(`export default function Scanner(){return null}`);
const hooks = await import(hooksUrl);
const api = await import(uiUrl);
async function moduleUrl(path, imports) {
    const source = await readFile(new URL(path, import.meta.url), 'utf8');
    const compiled = ts.transpileModule(source, {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
        .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(imports[name] ?? pathToFileURL(require.resolve(name)).href)}`);
    return url(compiled);
}
const pairing = await moduleUrl('../../resources/js/lib/racePackPairing.ts', { react: hooksUrl, '../Components/UI': uiUrl });
const {default: RacePack} = await import(await moduleUrl('../../resources/js/Pages/RacePack.tsx', {
    react: hooksUrl, '@inertiajs/react': inertia, '../Components/UI': uiUrl,
    '../Components/Scanner': scannerUrl, '../lib/racePackPairing': pairing,
}));
const sessionStorage = { getItem: () => null, setItem() {}, removeItem() {} };
globalThis.window = { matchMedia: () => ({ matches: false }), sessionStorage };
const render = props => { hooks.render(); return RacePack(props); };
function find(tree,predicate) {
    if (!tree || typeof tree!=='object') return null;
    if(Array.isArray(tree)) return tree.map(child=>find(child,predicate)).find(Boolean);
    if(predicate(tree))return tree;
    return find(tree.props?.children,predicate);
}
const submit=tree=>find(tree,node=>node.type==='form').props.onSubmit({preventDefault(){}});
const preview={id:'ticket-sintetis',name:'Peserta Sintetis',bib:'M5 520001',nik:'0000000000000001',activity:'Fun Run 5K',jersey_size:'M',pickup:null};
async function scanned(pickup=null) {
    hooks.reset();api.setup(async()=>({...preview,pickup}));
    await find(render(),node=>node.type?.name==='Scanner').props.onScan('token-sintetis');
    return render();
}
function selectRepresentative(tree) {
    find(tree,node=>node.type==='input'&&node.props.value==='representative').props.onChange();
    tree=render();
    for(const [name,value] of Object.entries({representative_name:'Wakil Sintetis',representative_whatsapp:'089876543210',representative_note:'Catatan sintetis'})) {
        find(tree,node=>node.props?.name===name).props.onChange({target:{value}});
    }
    return render();
}

test('scan berhasil menggulir data tiket hanya pada mobile dan menghormati reduced motion',async()=>{
    const originalWindow=globalThis.window, originalFrame=globalThis.requestAnimationFrame;
    try {
        for(const scenario of [{mobile:true,reduced:false},{mobile:true,reduced:true},{mobile:false,reduced:false},{mobile:true,failed:true},{mobile:true,unmounted:true}]) {
            hooks.reset();
            const frames=[], scrolls=[];
            globalThis.window={matchMedia:query=>({matches:query.includes('max-width')?scenario.mobile:!!scenario.reduced}),sessionStorage};
            globalThis.requestAnimationFrame=callback=>{frames.push(callback);return frames.length};
            api.setup(async()=>{if(scenario.failed)throw Object.assign(new Error('Tiket tidak berlaku'),{status:422});return preview});
            const tree=render();
            const panel=find(tree,node=>node.props?.className==='panel pickup-panel');
            panel.props.ref.current={scrollIntoView:options=>scrolls.push(options)};
            await find(tree,node=>node.type?.name==='Scanner').props.onScan('token-sintetis');
            assert.equal(scrolls.length,0,'scroll menunggu frame setelah respons scan');
            assert.equal(frames.length,scenario.mobile&&!scenario.failed?1:0);
            if(scenario.unmounted)panel.props.ref.current=null;
            frames.forEach(callback=>callback());
            const shouldScroll=scenario.mobile&&!scenario.failed&&!scenario.unmounted;
            assert.equal(scrolls.length,shouldScroll?1:0);
            if(shouldScroll)assert.deepEqual(scrolls[0],{behavior:scenario.reduced?'auto':'smooth',block:'start'});
            assert.equal(find(render(),node=>node.type?.name==='Scanner').props.continuous,true);
        }
    } finally {globalThis.window=originalWindow;globalThis.requestAnimationFrame=originalFrame;}
});

test('ambil race pack dari daftar memakai tiket yang dipilih tanpa QR dan mempertahankan tautan kembali', async () => {
    hooks.reset();
    const manual = {
        preview,
        confirm_url: '/admin/peserta/ticket-sintetis/ambil-race-pack',
        back_url: '/admin/peserta?lane=public&page=2',
    };
    const tree = render({ manual });
    const html = renderToStaticMarkup(tree);
    assert.match(html, /0000000000000001/);
    assert.match(html, /href="\/admin\/peserta\?lane=public&amp;page=2"/);
    assert.ok(!find(tree, node => node.type?.name === 'Scanner'));
    api.setup(async (path, body) => {
        assert.equal(path, manual.confirm_url);
        assert.deepEqual(body, { confirmed: true, collection_method: 'self', representative_note: '' });
        return preview;
    });
    await submit(tree);
});

test('diwakilkan membuka tepat tiga isian, dua wajib dan catatan opsional',async()=>{
    const tree=selectRepresentative(await scanned());
    assert.equal(find(tree,node=>node.type?.name==='Scanner').props.continuous,true);
    const html=renderToStaticMarkup(tree);
    for(const label of ['Nama Lengkap Wakil','Nomor WhatsApp Wakil','Catatan Petugas (opsional)'])assert.ok(html.includes(label));
    for(const name of ['representative_name','representative_whatsapp'])assert.equal(find(tree,node=>node.props?.name===name).props.required,true);
    assert.equal(find(tree,node=>node.props?.name==='representative_note').props.required,undefined);
    assert.doesNotMatch(html,/KTP|Hubungan|Surat kuasa/);
});

test('konfirmasi mengirim data wakil dan mengabaikan klik/scan saat permintaan berlangsung',async()=>{
    const tree=selectRepresentative(await scanned());
    let resolve;const calls=[];
    api.setup((...args)=>{calls.push(args);return new Promise(done=>{resolve=done})});
    const pending=submit(tree);
    await submit(tree);
    await find(render(),node=>node.type?.name==='Scanner').props.onScan('token-lain');
    assert.equal(calls.length,1);
    assert.deepEqual(calls[0],[ '/petugas/race-pack/konfirmasi',{
        token:'token-sintetis',confirmed:true,collection_method:'representative',representative_name:'Wakil Sintetis',representative_whatsapp:'089876543210',representative_note:'Catatan sintetis',
    }]);
    resolve({...preview,pickup:{method_label:'Diwakilkan',receiver_name:'Wakil Pemenang',representative_whatsapp:'089876543211',note:null,collected_at:'Waktu sintetis',staff:'Petugas Sintetis'}});
    await pending;
    const html=renderToStaticMarkup(render());
    assert.match(html,/Wakil Pemenang/);assert.match(html,/Dicatat oleh petugas/);assert.match(html,/Petugas Sintetis/);
    assert.doesNotMatch(html,/Perlengkapan Diserahkan/);
});

test('validasi 422 mempertahankan formulir dan memberi pesan dekat isian; jaringan gagal meminta pindai ulang',async()=>{
    let tree=selectRepresentative(await scanned());
    api.setup(async()=>{throw Object.assign(new Error('Nomor salah.'),{status:422,errors:{representative_whatsapp:['Nomor salah.']}})});
    await submit(tree);tree=render();
    assert.equal(find(tree,node=>node.props?.name==='representative_name').props.value,'Wakil Sintetis');
    assert.equal(find(tree,node=>node.props?.name==='representative_whatsapp').props['aria-invalid'],true);
    assert.match(renderToStaticMarkup(tree),/role="alert">Nomor salah/);
    api.setup(async()=>{throw new Error('Jaringan terputus.')});
    await submit(tree);
    const html=renderToStaticMarkup(render());
    assert.match(html,/Pindai ulang/);assert.doesNotMatch(html,/Perlengkapan Diserahkan/);
});

test('pengambilan sendiri tidak mengirim isian wakil; hasil lama tidak diasumsikan diambil sendiri',async()=>{
    let tree=await scanned();let payload;
    api.setup(async(path,body)=>{payload=body;return preview});
    await submit(tree);
    assert.deepEqual(payload,{token:'token-sintetis',confirmed:true,collection_method:'self',representative_note:''});
    tree=await scanned({method_label:'Metode belum tercatat',receiver_name:null,representative_whatsapp:null,note:null,collected_at:'Waktu sintetis',staff:'Petugas Lama'});
    const html=renderToStaticMarkup(tree);
    assert.match(html,/Metode belum tercatat/);assert.match(html,/Belum tercatat/);assert.doesNotMatch(html,/Diambil sendiri/);
});

test('catatan selalu tersedia dan nilainya tetap saat mengganti metode pengambilan',async()=>{
    let tree=await scanned();
    const field=find(tree,node=>node.props?.name==='representative_note');
    assert.ok(field);assert.equal(field.props.required,undefined);
    field.props.onChange({target:{value:'Catatan untuk peserta sendiri'}});
    tree=render();
    find(tree,node=>node.type==='input'&&node.props.value==='representative').props.onChange();
    tree=render();
    assert.equal(find(tree,node=>node.props?.name==='representative_note').props.value,'Catatan untuk peserta sendiri');
    find(tree,node=>node.type==='input'&&node.props.value==='self').props.onChange();
    tree=render();let payload;
    api.setup(async(path,body)=>{payload=body;return preview});
    await submit(tree);
    assert.equal(payload.representative_note,'Catatan untuk peserta sendiri');
    assert.equal(payload.collection_method,'self');
    assert.equal(payload.representative_name,undefined);
});

test('helper API mempertahankan pesan lama dan menyertakan status serta error isian untuk formulir',async()=>{
    const source=await readFile(new URL('../../resources/js/Components/UI.tsx',import.meta.url),'utf8');
    const fn=source.slice(source.indexOf('export async function api'));
    const {api:request}=await import(url(ts.transpileModule(fn,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext}}).outputText));
    const originalFetch=globalThis.fetch,originalDocument=globalThis.document;
    globalThis.document={cookie:'XSRF-TOKEN=token%20uji'};
    try {
        globalThis.fetch=async(path,options)=>{
            assert.equal(options.headers['X-XSRF-TOKEN'],'token uji');
            return {ok:false,status:422,json:async()=>({errors:{representative_name:['Nama wajib.']}})};
        };
        await assert.rejects(()=>request('/uji',{confirmed:true}),error=>error instanceof Error&&error.status===422&&error.message==='Nama wajib.'&&error.errors.representative_name[0]==='Nama wajib.');
        globalThis.fetch=async()=>({ok:false,status:500,json:async()=>{throw new Error('HTML')}});
        await assert.rejects(()=>request('/uji'),/Respons server belum dapat dibaca/);
    } finally {globalThis.fetch=originalFetch;globalThis.document=originalDocument;}
});
