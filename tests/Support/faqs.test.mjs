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
const inertia = url('let form; export const setup=value=>form=value; export const useForm=()=>form;');
const { setup } = await import(inertia);
const ui = url(`import {createElement as h} from ${JSON.stringify(react)}; export const Field=({label,error,children})=>h('label',null,label,children,error&&h('small',null,error)); export const Notice=({children})=>h('p',{role:'alert'},children);`);
const source = await readFile(new URL('../../resources/js/Components/Faqs.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext,jsx:ts.JsxEmit.ReactJSX}}).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_,quote,name)=>`from ${JSON.stringify(name==='@inertiajs/react'?inertia:name==='./UI'?ui:pathToFileURL(require.resolve(name)).href)}`);
const { default: Faqs } = await import(url(compiled));
const initial = [{question:'Pertanyaan <satu>?',answer:'Jawaban satu.'},{question:'Pertanyaan dua?',answer:'Jawaban dua.'}];
function fixture(errors={}) {
    const form = {data:{faqs:initial.map(faq=>({...faq}))},errors,processing:false,
        setData(key,value){this.data[key]=value;},clearErrors(){this.errors={};},put(...args){this.sent=args;}};
    setup(form);
    return { form, tree:()=>Faqs({faqs:initial}), html:()=>renderToStaticMarkup(createElement(Faqs,{faqs:initial})) };
}
function elements(tree,type) {
    if(Array.isArray(tree))return tree.flatMap(child=>elements(child,type));
    if(!tree?.props)return [];
    return [...(tree.type===type?[tree]:[]),...elements(tree.props.children,type)];
}

test('FAQ berisi accordion tertutup dengan judul aman, nomor dan isian lengkap',()=>{
    const t=fixture();
    const html=t.html();
    assert.equal((html.match(/<details\b/g)||[]).length,2);
    assert.doesNotMatch(html,/<details[^>]*\sopen/);
    assert.match(html,/<summary>[\s\S]*01[\s\S]*Pertanyaan &lt;satu&gt;\?/);
    assert.equal((html.match(/required=""/g)||[]).length,4);
    assert.match(html,/Simpan FAQ/);
});

test('error server membuka item terkait dan validasi browser membuka accordion sebelum fokus ke isian',()=>{
    const t=fixture({'faqs.1.answer':'Jawaban wajib diisi.'});
    const html=t.html();
    assert.doesNotMatch(html,/<details[^>]*id="faq-editor-0"[^>]*open/);
    assert.match(html,/<details[^>]*id="faq-editor-1"[^>]*open/);
    assert.match(html,/Periksa isian FAQ ini/);
    const item={open:false};
    elements(t.tree(),'form')[0].props.onInvalidCapture({target:{closest:tag=>{assert.equal(tag,'details');return item;}}});
    assert.equal(item.open,true);
});

test('tambah FAQ membuka dan memfokuskan isian baru sesudah render, edit/hapus/simpan mempertahankan payload',()=>{
    const t=fixture();
    const item={open:false,querySelector:()=>({focus(){item.focused=true;}})};
    let frame;
    globalThis.requestAnimationFrame=callback=>{frame=callback;};
    globalThis.document={getElementById:id=>{assert.equal(id,'faq-editor-2');return item;}};
    const add=elements(t.tree(),'button').find(button=>button.props.className==='button button-outline');
    add.props.onClick();
    assert.deepEqual(t.form.data.faqs[2],{question:'',answer:''});
    frame();
    assert.equal(item.open,true);
    assert.equal(item.focused,true);
    elements(t.tree(),'input')[0].props.onChange({target:{value:'Pertanyaan diperbarui?'}});
    assert.match(t.html(),/<strong>Pertanyaan diperbarui\?<\/strong>/);
    elements(t.tree(),'button').find(button=>button.props['aria-label']==='Hapus FAQ 2').props.onClick();
    assert.deepEqual(t.form.data.faqs,[{question:'Pertanyaan diperbarui?',answer:'Jawaban satu.'},{question:'',answer:''}]);
    elements(t.tree(),'form')[0].props.onSubmit({preventDefault(){}});
    assert.deepEqual(t.form.sent,['/admin/faq',{preserveScroll:true}]);
});
