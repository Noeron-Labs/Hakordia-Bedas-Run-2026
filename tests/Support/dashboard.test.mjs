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
const ui = dataUrl(`import {createElement as h} from ${JSON.stringify(pathToFileURL(require.resolve('react')).href)};
export const StaffLayout=({children})=>h('main',null,children), Link=({children,...props})=>h('a',props,children), wib=()=> '06 Nov 2026 WIB';`);
const inertia = dataUrl('export const router={reload(){}};');
async function component(path) {
    const source = await readFile(new URL(`../../resources/js/${path}.tsx`, import.meta.url), 'utf8');
    const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText
        .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(name.endsWith('/UI') ? ui : name === '@inertiajs/react' ? inertia : pathToFileURL(require.resolve(name)).href)}`);
    return (await import(dataUrl(compiled))).default;
}
const Dashboard = await component('Components/Dashboard');
const SystemLogs = await component('Pages/SystemLogs');
const summary = { tickets: 0, valid_tickets: 0, pending: 0, held: 0, allocated: 0, picked_up: 0, jerseys: [{ size: 'S', count: 0 }, { size: 'M', count: 0 }], updated_at: '2026-11-06T00:00:00Z' };

test('dashboard kosong tetap menampilkan setiap ukuran dan progres nol tanpa audit', () => {
    const html = renderToStaticMarkup(createElement(Dashboard, { summary, allocations: [] }));
    for (const label of ['Tiket valid', 'Menunggu validasi', 'Sisa kuota', 'Race pack diambil', 'Jumlah jersey per ukuran', 'Progres pengambilan', 'Belum ada alokasi kuota']) assert.ok(html.includes(label));
    assert.match(html, /Jersey ukuran S: 0/);
    assert.match(html, /Jersey ukuran M: 0/);
    assert.doesNotMatch(html, /NaN|Infinity|Audit terakhir/);
    assert.match(html, /href="\/admin\/validasi"/);
    assert.match(html, /href="\/admin\/peserta\?pickup=not_collected"/);
});

test('dashboard menampilkan progres dan sisa kuota dari data aktual', () => {
    const html = renderToStaticMarkup(createElement(Dashboard, { summary: { ...summary, tickets: 4, valid_tickets: 4, picked_up: 1, pending: 2, held: 1, allocated: 10, jerseys: [{ size: 'M', count: 4 }] }, allocations: [{ id: 1, batch: 'Batch <uji>', activity: '5K', lane: 'Umum', quota: 10, issued: 4, held: 1, pending: 2, available: 3 }] }));
    assert.match(html, /25<span>%/);
    assert.match(html, /3 peserta belum mengambil/);
    assert.match(html, /Batch &lt;uji&gt;/);
    assert.match(html, /Jersey ukuran M: 4/);
    assert.match(html, /class="green">3<\/strong>/);
    assert.doesNotMatch(html, /<section class="dashboard-card dashboard-capacity"[^>]* hidden/);
});

test('log sistem merender alasan sebagai teks dan menyediakan navigasi halaman berbahasa Indonesia', () => {
    const html = renderToStaticMarkup(createElement(SystemLogs, { logs: { total: 51, from: 1, to: 50, data: [{ id: 1, action: 'submission.rejected', actor: null, subject: 'sintetis', reason: '<script>uji</script>', created_at: '2026-11-06T00:00:00Z' }], links: [{ label: 'pagination.previous', url: null, active: false }, { label: '1', url: '/admin/log-sistem?page=1', active: true }, { label: 'pagination.next', url: '/admin/log-sistem?page=2', active: false }] } }));
    assert.match(html, /Pendaftaran ditolak/);
    assert.match(html, /Sistem/);
    assert.match(html, /&lt;script&gt;uji&lt;\/script&gt;/);
    assert.doesNotMatch(html, /<script>|pagination.previous|pagination.next/);
    assert.match(html, /Sebelumnya/);
    assert.match(html, /Berikutnya/);
    assert.match(html, /aria-current="page"/);
});
