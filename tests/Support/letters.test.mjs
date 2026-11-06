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
const ui = dataUrl(`import {createElement as h} from ${JSON.stringify(react)}; export const PublicLayout=({children})=>h('main',null,children);`);
const source = await readFile(new URL('../../resources/js/Pages/Letters.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name === '../Components/UI' ? ui : pathToFileURL(require.resolve(name)).href)}`);
const { default: Letters } = await import(dataUrl(compiled));

test('tiga surat panitia dapat dilihat di tab baru dan diunduh dari PDF lokal', async () => {
    const html = renderToStaticMarkup(createElement(Letters));
    assert.equal((html.match(/<article\b/g) || []).length, 3);
    const links = [...html.matchAll(/<a\b[^>]*href="([^"]+)"[^>]*>/g)];
    assert.equal(links.length, 6);
    assert.equal(links.filter(([tag]) => /download=""/.test(tag)).length, 3);
    assert.equal(links.filter(([tag]) => /target="_blank" rel="noopener noreferrer"/.test(tag)).length, 3);
    for (const url of new Set(links.map(([, url]) => url))) {
        assert.match(url, /^\/documents\/[a-z-]+\.pdf$/);
        const file = await readFile(new URL(`../../public${url}`, import.meta.url));
        assert.equal(file.subarray(0, 5).toString(), '%PDF-');
        assert.ok(file.length > 1000);
    }
});
