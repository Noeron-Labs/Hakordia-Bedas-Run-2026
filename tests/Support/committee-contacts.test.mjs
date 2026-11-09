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
const ui = url(`import {createElement as h} from ${JSON.stringify(react)}; export const Field=({label,error,children})=>h('label',null,label,children,error&&h('small',null,error)); export const Notice=({children})=>h('p',{role:'alert'},children);`);
const source = await readFile(new URL('../../resources/js/Components/CommitteeContacts.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext, jsx: ts.JsxEmit.ReactJSX } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === './UI' ? ui : pathToFileURL(require.resolve(name)).href)}`);
const { default: CommitteeContacts } = await import(url(compiled));
function fixture(errors = {}) {
    const props = {
        contacts: [{ name: 'Panitia <satu>', whatsapp: '6281234567890' }, { name: 'Panitia dua', whatsapp: '6281234567891' }],
        errors, disabled: false,
        onChange(contacts) { props.contacts = contacts; },
    };
    return { props, tree: () => CommitteeContacts(props), html: () => renderToStaticMarkup(createElement(CommitteeContacts, props)) };
}
function elements(tree, type) {
    if (Array.isArray(tree)) return tree.flatMap(child => elements(child, type));
    if (!tree?.props) return [];
    return [...(tree.type === type ? [tree] : []), ...elements(tree.props.children, type)];
}

test('setiap kontak mempunyai accordion tertutup, nama aman serta dua isian wajib', () => {
    const t = fixture();
    const html = t.html();
    assert.equal((html.match(/<details\b/g) || []).length, 2);
    assert.doesNotMatch(html, /<details[^>]*\sopen/);
    assert.match(html, /Panitia &lt;satu&gt;/);
    assert.equal((html.match(/required=""/g) || []).length, 4);
    t.props.contacts = [];
    assert.match(t.html(), /Belum ada kontak panitia/);
    t.props.disabled = true;
    assert.match(t.html(), /<fieldset[^>]*disabled/);
});

test('error server dan validasi browser membuka accordion yang perlu diperbaiki', () => {
    const t = fixture({ 'contacts.1.whatsapp': 'Nomor tidak valid.' });
    assert.doesNotMatch(t.html(), /<details[^>]*id="contact-editor-0"[^>]*open/);
    assert.match(t.html(), /<details[^>]*id="contact-editor-1"[^>]*open/);
    const item = { open: false };
    elements(t.tree(), 'fieldset')[0].props.onInvalidCapture({ target: { closest: () => item } });
    assert.equal(item.open, true);
});

test('tambah membuka kontak baru, edit menjaga pasangan lain dan hapus menghapus hanya kontak terpilih', () => {
    const t = fixture();
    const item = { open: false, querySelector: () => ({ focus() { item.focused = true; } }) };
    const originalFrame = globalThis.requestAnimationFrame;
    const originalDocument = globalThis.document;
    let frame;
    globalThis.requestAnimationFrame = callback => { frame = callback; };
    globalThis.document = { getElementById: id => { assert.equal(id, 'contact-editor-2'); return item; } };
    try {
        elements(t.tree(), 'button').find(button => button.props.className === 'button button-outline').props.onClick();
        assert.deepEqual(t.props.contacts[2], { name: '', whatsapp: '' });
        frame();
        assert.equal(item.open, true);
        assert.equal(item.focused, true);
        elements(t.tree(), 'input')[0].props.onChange({ target: { value: 'Nama diubah' } });
        assert.equal(t.props.contacts[0].name, 'Nama diubah');
        assert.equal(t.props.contacts[1].name, 'Panitia dua');
        elements(t.tree(), 'button').find(button => button.props['aria-label'] === 'Hapus kontak 2').props.onClick();
        assert.deepEqual(t.props.contacts.map(contact => contact.name), ['Nama diubah', '']);
    } finally {
        globalThis.requestAnimationFrame = originalFrame;
        globalThis.document = originalDocument;
    }
});
