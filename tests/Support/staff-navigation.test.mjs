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
const inertia = url(`import { createElement as h } from ${JSON.stringify(react)};
let page; export const setup = value => page = value; export const usePage = () => page;
export const Head = () => null;
export const Link = ({ children, as, method, ...props }) => h(as || 'a', props, children);`);
const hooks = url('let open = false; export const reset = () => open = false; export const useState = () => [open, value => open = value];');
const stubs = {
    '@inertiajs/react': inertia,
    react: hooks,
    './Registration': url('export const RegistrationProvider = ({children}) => children; export const RegistrationLink = () => null;'),
    './LandingHeader': url('export default () => null;'),
    '../lib/time': url('export const useServerNow = () => 0; export const wib = value => value;'),
};
const source = await readFile(new URL('../../resources/js/Components/UI.tsx', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext, jsx: ts.JsxEmit.ReactJSX } }).outputText
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name] || pathToFileURL(require.resolve(name)).href)}`);
const { StaffLayout } = await import(url(compiled));
const { setup, Link } = await import(inertia);
const { reset } = await import(hooks);
const config = await readFile(new URL('../../config/admin.php', import.meta.url), 'utf8');
const navigation = Object.fromEntries([...config.matchAll(/'(\w+)' => \['path' => '([^']+)', 'label' => '([^']+)'/g)].map(([, key, path, label]) => [key, { path, label }]));
function fixture(path = '/panel', role = 'admin') {
    reset();
    setup({ url: path, props: { user: { id: 1, name: 'Petugas sintetis', role }, flash: {}, admin_navigation: role === 'admin' ? navigation : {} } });
    return { tree: () => StaffLayout({ title: 'Halaman uji', children: null }), html: () => renderToStaticMarkup(StaffLayout({ title: 'Halaman uji', children: null })) };
}
function elements(tree, type) {
    if (Array.isArray(tree)) return tree.flatMap(child => elements(child, type));
    if (!tree?.props) return [];
    return [...(tree.type === type ? [tree] : []), ...elements(tree.props.children, type)];
}
function groups(html) {
    return [...html.matchAll(/<details\b([^>]*)>([\s\S]*?)<\/details>/g)];
}

test('sidebar admin memuat setiap menu tepat sekali dalam lima grup dan Ringkasan langsung terlihat', () => {
    const html = fixture().html();
    assert.equal(groups(html).length, 5);
    for (const label of ['Pendaftaran', 'Data Master', 'Konten Acara', 'Operasional', 'Sistem']) assert.ok(html.includes(`<span>${label}</span>`));
    const expected = [...Object.values(navigation).map(item => item.path), '/admin/peserta', '/petugas/race-pack/dashboard', '/petugas/race-pack', '/petugas/booth', '/akun'];
    for (const path of expected) assert.equal((html.match(/href="([^"]+)"/g) || []).filter(href => href === `href="${path}"`).length, 1, path);
    assert.ok(html.indexOf('href="/panel"') < html.indexOf('<details'));
    assert.equal(groups(html).filter(([, attrs]) => /\bopen/.test(attrs)).length, 0);
});

test('grup halaman aktif terbuka termasuk detail validasi, peserta dan penerima race pack', () => {
    for (const [path, group, link] of [
        ['/admin/detail-peserta/uji?lane=internal', 'Pendaftaran', '/admin/peserta'],
        ['/admin/detail-validasi/uji', 'Pendaftaran', '/admin/validasi'],
        ['/admin/master-instansi', 'Data Master', '/admin/master-instansi'],
        ['/admin/informasi', 'Konten Acara', '/admin/informasi'],
        ['/petugas/race-pack/peserta/uji', 'Operasional', '/petugas/race-pack/dashboard'],
        ['/admin/log-sistem', 'Sistem', '/admin/log-sistem'],
        ['/akun', 'Sistem', '/akun'],
    ]) {
        const html = fixture(path).html();
        const opened = groups(html).filter(([, attrs]) => /\bopen/.test(attrs));
        assert.equal(opened.length, 1, path);
        assert.ok(opened[0][2].includes(`<span>${group}</span>`));
        assert.ok(html.includes(`href="${link}" aria-current="page"`));
    }
});

test('menu mobile bisa dibuka dan menutup setelah memilih tautan', () => {
    const t = fixture('/admin/informasi');
    const toggle = () => elements(t.tree(), 'button').find(item => item.props.className === 'staff-nav-toggle');
    assert.equal(toggle().props['aria-expanded'], false);
    toggle().props.onClick();
    assert.equal(toggle().props['aria-expanded'], true);
    assert.match(t.html(), /id="staff-navigation" class="is-open"/);
    const link = elements(t.tree(), Link).find(item => item.props.href === '/admin/peserta');
    link.props.onClick();
    assert.equal(toggle().props['aria-expanded'], false);
});

test('petugas race pack dan photo booth tetap memperoleh menu sesuai perannya', () => {
    const pack = fixture('/petugas/race-pack', 'race_pack').html();
    assert.match(pack, /Dashboard Race Pack/);
    assert.match(pack, /Scan Race Pack/);
    assert.match(pack, /href="\/akun"/);
    assert.doesNotMatch(pack, /<details|href="\/admin\//);
    assert.doesNotMatch(pack, /Operator Photo Booth/);
    const booth = fixture('/petugas/booth', 'booth').html();
    assert.match(booth, /Operator Photo Booth/);
    assert.match(booth, /href="\/akun"/);
    assert.doesNotMatch(booth, /<details|href="\/admin\/|Scan Race Pack/);
});
