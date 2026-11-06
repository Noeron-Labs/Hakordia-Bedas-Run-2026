import assert from 'node:assert/strict';
import { readFile, stat } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import test from 'node:test';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const dataUrl = code => `data:text/javascript;base64,${Buffer.from(code).toString('base64')}`;
const hooksUrl = dataUrl(`let current=null,index=0; export const setup=value=>{current=value;index=0}; export const useState=initial=>[index++===0?current:initial,()=>{}]; export const useRef=()=>({current:null}); export const useEffect=()=>{}; export const useLayoutEffect=()=>{};`);
const uiUrl = dataUrl('export const Head=({children})=>children; export const api=()=>{};');
const source = await readFile(new URL('../../resources/js/Pages/Display.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source,{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
    .replace(/from (['"])([^'"]+)\1/g,(_,quote,name)=>`from ${JSON.stringify(name==='react'?hooksUrl:name==='../Components/UI'?uiUrl:pathToFileURL(require.resolve(name)).href)}`);
const {default: Display} = await import(dataUrl(compiled));
const hooks = await import(hooksUrl);
function render(current) {
    hooks.setup(current);
    return renderToStaticMarkup(createElement(Display,{token:'token-sintetis',booth_name:'Booth Sintetis'}));
}
for (const [activity_id, activity, template] of [[1,'BEDAS RUN 5K','5k'],[2,'INCLUSIVE RUN 2K','2k'],[3,'INTEGRITY PARADE','2k']]) {
    test(`display ${activity} memakai template monitor ${template} dan identitas aktual`,()=>{
        const html=render({activity_id,activity,name:'Peserta <Sintetis>',bib:activity_id===1?'F5 50001':'M2 70001'});
        assert.match(html,new RegExp(`class="display-bib-background" src="/assets/photobooth-monitor-${template}.webp"`));
        assert.match(html,new RegExp(`display-bib display-bib-${template}`));
        assert.match(html,/width="2380" height="1680"/);
        assert.match(html,/class="display-bib-details"/);
        assert.match(html,/<h1>Peserta &lt;Sintetis&gt;<\/h1>/);
        assert.ok(html.includes(activity_id===1?'F5 50001':'M2 70001'));
        assert.doesNotMatch(html,/M5 1801|M2 1801|medical_history|emergency_contact|Nama Peserta/);
        assert.equal(new Set([...html.matchAll(/<link rel="preload" as="image" href="([^"]+)"/g)].map(match=>match[1])).size,2);
    });
}
test('display kosong tetap memakai poster utama dan nama panjang tidak dipotong datanya',()=>{
    const idle=render(null);
    assert.match(idle,/display-mascot/);
    assert.doesNotMatch(idle,/class="display-bib-background"/);
    const name='Nama Sintetis '.repeat(10).trim();
    const html=render({activity_id:3,activity:'INTEGRITY PARADE',name,bib:'F2 123456780001'});
    assert.ok(html.includes(name));
    assert.doesNotMatch(html,/Infinity|NaN/);
});
test('dua turunan monitor berukuran wajar dan master tetap ada',async()=>{
    for(const type of ['5k','2k']){
        const file=new URL(`../../public/assets/photobooth-monitor-${type}.webp`,import.meta.url);
        const bytes=await readFile(file);
        assert.equal(bytes.toString('ascii',0,4),'RIFF');
        assert.equal(bytes.toString('ascii',8,12),'WEBP');
        assert.ok(bytes.length<600000);
        assert.ok((await stat(new URL(`../../Mendali & Race Kit/BIB/BIB MONITOR ${type.toUpperCase()} NEW.png`,import.meta.url))).size>0);
    }
});
