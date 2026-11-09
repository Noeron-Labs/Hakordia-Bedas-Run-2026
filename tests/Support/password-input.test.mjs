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
const hooks = url('let visible = false; export const reset = () => visible = false; export const useState = () => [visible, value => visible = value];');
const { reset } = await import(hooks);
const transpile = source => ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext, jsx: ts.JsxEmit.ReactJSX } }).outputText;
const resolve = (source, stubs) => transpile(source).replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name] || pathToFileURL(require.resolve(name)).href)}`);
const passwordUrl = url(resolve(await readFile(new URL('../../resources/js/Components/PasswordInput.tsx', import.meta.url), 'utf8'), { react: hooks }));
const { default: PasswordInput } = await import(passwordUrl);
const inertia = url('let form; export const setup = value => form = value; export const useForm = () => form;');
const { setup } = await import(inertia);
const ui = url(`import { createElement as h } from ${JSON.stringify(react)};
export const Field = ({label,error,children}) => h('label',null,label,children,error && h('small',{role:'alert'},error));
export const PublicLayout = ({children}) => h('main',null,children);
export const StaffLayout = PublicLayout; export const Notice = ({children}) => h('p',null,children);`);
const stubs = { '@inertiajs/react': inertia, '../Components/UI': ui, '../Components/PasswordInput': passwordUrl };
const { default: Account } = await import(url(resolve(await readFile(new URL('../../resources/js/Pages/Account.tsx', import.meta.url), 'utf8'), stubs)));
const { default: Login } = await import(url(resolve(await readFile(new URL('../../resources/js/Pages/Login.tsx', import.meta.url), 'utf8'), stubs)));
function elements(tree, type) {
    if (Array.isArray(tree)) return tree.flatMap(child => elements(child, type));
    if (!tree?.props) return [];
    return [...(tree.type === type ? [tree] : []), ...elements(tree.props.children, type)];
}
function formFixture() {
    const form = { data: { name: 'Nama sintetis', email: 'uji@example.test', current_password: '', password: '', password_confirmation: '' }, errors: {}, processing: false,
        setData(key, value) { this.data[key] = value; },
        put(...args) { this.sent = args; }, post(...args) { this.sent = args; }, reset(...keys) { this.resetKeys = keys; },
    };
    setup(form);
    reset();
    return form;
}

test('kata sandi awal tersembunyi dan tombol mata dapat menampilkan serta menyembunyikan tanpa mengubah isian', () => {
    reset();
    let change;
    const props = { value: 'Sintetis123', required: true, autoComplete: 'current-password', onChange: event => change = event.target.value };
    const tree = () => PasswordInput(props);
    assert.equal(elements(tree(), 'input')[0].props.type, 'password');
    assert.equal(elements(tree(), 'input')[0].props.autoComplete, 'current-password');
    assert.equal(elements(tree(), 'button')[0].props.type, 'button');
    elements(tree(), 'button')[0].props.onClick();
    assert.equal(elements(tree(), 'input')[0].props.type, 'text');
    assert.equal(elements(tree(), 'input')[0].props.value, 'Sintetis123');
    assert.equal(elements(tree(), 'button')[0].props['aria-label'], 'Sembunyikan kata sandi');
    assert.equal(elements(tree(), 'button')[0].props['aria-pressed'], true);
    elements(tree(), 'input')[0].props.onChange({ target: { value: 'Diubah123' } });
    assert.equal(change, 'Diubah123');
    elements(tree(), 'button')[0].props.onClick();
    assert.equal(elements(tree(), 'input')[0].props.type, 'password');
    assert.equal(elements(PasswordInput({ disabled: true }), 'button')[0].props.disabled, true);
});

test('pengaturan akun menampilkan identitas sendiri dan tiga isian kata sandi dengan tombol mata', () => {
    const form = formFixture();
    form.errors.current_password = 'Kata sandi tidak sesuai.';
    const html = renderToStaticMarkup(createElement(Account, { account: { name: form.data.name, email: form.data.email } }));
    assert.match(html, /Nama sintetis/);
    assert.match(html, /uji@example.test/);
    assert.equal((html.match(/type="password"/g) || []).length, 3);
    assert.equal((html.match(/aria-label="Tampilkan kata sandi"/g) || []).length, 3);
    assert.match(html, /Kata sandi tidak sesuai/);
    assert.doesNotMatch(html, /<select|name="role"|name="active"/);
    const tree = () => Account({ account: { name: form.data.name, email: form.data.email } });
    elements(tree(), PasswordInput)[0].props.onChange({ target: { value: 'BaruSintetis123' } });
    assert.equal(elements(tree(), PasswordInput)[1].props.required, true);
    elements(tree(), 'form')[0].props.onSubmit({ preventDefault() {} });
    assert.equal(form.sent[0], '/akun');
    form.sent[1].onFinish();
    assert.deepEqual(form.resetKeys, ['current_password', 'password', 'password_confirmation']);
});

test('login juga memiliki tombol mata dan tetap membersihkan kata sandi setelah pengiriman', () => {
    const form = formFixture();
    const html = renderToStaticMarkup(createElement(Login));
    assert.match(html, /type="password"/);
    assert.match(html, /aria-label="Tampilkan kata sandi"/);
    elements(Login(), 'form')[0].props.onSubmit({ preventDefault() {} });
    assert.equal(form.sent[0], '/masuk');
    form.sent[1].onFinish();
    assert.deepEqual(form.resetKeys, ['password']);
});

test('form tambah dan edit petugas memakai komponen password yang sama', async () => {
    const source = await readFile(new URL('../../resources/js/Pages/Admin.tsx', import.meta.url), 'utf8');
    assert.match(source, /type === "password"[\s\S]*?<PasswordInput[\s\S]*?autoComplete="new-password"[\s\S]*?required=\{!editing\?\.row\}/);
});
