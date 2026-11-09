import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFile, stat } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import test from 'node:test';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const dataUrl = source => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
const transpile = source => ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX, module: ts.ModuleKind.ESNext } }).outputText;
const react = pathToFileURL(require.resolve('react')).href;
const stubs = {
    '../Components/UI': dataUrl(`import {createElement as h} from ${JSON.stringify(react)}; export const PublicLayout=({children})=>h('main',null,children); export const ArrowUpRight=()=>null, ArrowRight=()=>null;`),
    '../Components/Registration': dataUrl(`import {createElement as h} from ${JSON.stringify(react)}; export const RegistrationCountdown=()=>h('section',{id:'pendaftaran'},h('h2',null,'Status pendaftaran')); export const RegistrationLink=({children,className})=>h('a',{href:'/daftar',className},children);`),
    '../lib/storyMotion': dataUrl(transpile(await readFile(new URL('../../resources/js/lib/storyMotion.ts', import.meta.url), 'utf8'))),
    '../lib/landingLoad': dataUrl(transpile(await readFile(new URL('../../resources/js/lib/landingLoad.ts', import.meta.url), 'utf8'))),
    '../lib/eventRoutes': dataUrl(transpile(await readFile(new URL('../../resources/js/lib/eventRoutes.ts', import.meta.url), 'utf8'))),
};
const heroSource = await readFile(new URL('../../resources/js/Components/HeroVideo.tsx', import.meta.url), 'utf8');
stubs['../Components/HeroVideo'] = dataUrl(transpile(heroSource).replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(pathToFileURL(require.resolve(name)).href)}`));
const source = await readFile(new URL('../../resources/js/Pages/Home.tsx', import.meta.url), 'utf8');
const compiled = transpile(source).replace(/import ['"][^'"]+\.css['"];?/g, '')
    .replace(/from (['"])([^'"]+)\1/g, (_, quote, name) => `from ${JSON.stringify(stubs[name] || pathToFileURL(require.resolve(name)).href)}`);
const { default: Home } = await import(dataUrl(compiled));
const render = settings => renderToStaticMarkup(createElement(Home, { settings: { faqs: [], ...settings }, options: [], server_time: new Date().toISOString() }));

test('anchor halaman tetap unik dan ketiga kegiatan tersedia tanpa kontrol slide', () => {
    const html = render();
    const ids = [...html.matchAll(/\bid="([^"]+)"/g)].map(match => match[1]);
    assert.equal(ids.length, new Set(ids).size);
    for (const match of html.matchAll(/href="#([^"]+)"/g)) assert.ok(ids.includes(match[1]), `Anchor ${match[1]} tidak ditemukan`);
    for (const text of ['BEDAS', 'INCLUSIVE', 'INTEGRITY PARADE', 'PARTICIPANT BENEFITS', 'Medali finisher', 'Umum &amp; Undangan']) assert.ok(html.includes(text));
    assert.doesNotMatch(html, /story-rail|story-next|aria-current="step"/);
    assert.match(html, /aria-label="Lihat desain jersey"/);
});

test('gambar memakai turunan aset publik yang tersedia dan dibatasi ukurannya', async () => {
    const html = render();
    const sources = [...new Set([...html.matchAll(/<img[^>]*src="([^"]+)"/g)].map(match => match[1]))];
    assert.ok(sources.length >= 10);
    for (const src of sources) {
        assert.ok(src.startsWith('/assets/') && src.endsWith('.webp'));
        const file = await stat(new URL(`../../public${src}`, import.meta.url));
        assert.ok(file.size < (src.startsWith('/assets/rute-layout-') ? 650000 : 250000), `${src} terlalu besar untuk preview landing`);
    }
});

test('hero menyediakan video dekoratif lokal dan poster tanpa iframe Drive atau kontrol tambahan', async () => {
    const html = render();
    const video = html.match(/<video\b[^>]*>/)?.[0];
    assert.ok(video);
    for (const attribute of ['muted=""', 'loop=""', 'playsInline=""', 'preload="none"', 'aria-hidden="true"']) assert.ok(video.includes(attribute));
    assert.match(video, /poster="\/assets\/hero-poster.webp"/);
    assert.doesNotMatch(video, /\ssrc=/);
    assert.doesNotMatch(html, /Putar video|Jeda video/);
    assert.doesNotMatch(html, /drive.google.com/);
    assert.ok((await stat(new URL('../../public/assets/hero-event.mp4', import.meta.url))).size < 7000000);
    assert.ok((await stat(new URL('../../public/assets/hero-poster.webp', import.meta.url))).size < 250000);
});

test('FAQ tetap berasal dari pengaturan, aman sebagai teks dan dapat kosong', () => {
    const html = render({ contacts: [{ name: 'Kontak sintetis', whatsapp: null }], race_pack_info: 'Lokasi sintetis', announcement: 'Pengumuman sintetis', faqs: [{ question: 'FAQ dari admin?', answer: '<script>uji</script>' }] });
    assert.match(html, /FAQ dari admin\?/);
    assert.match(html, /&lt;script&gt;uji&lt;\/script&gt;/);
    for (const text of ['Kontak sintetis', 'Lokasi sintetis', 'Pengumuman sintetis']) assert.ok(html.includes(text));
    assert.match(render(), /FAQ belum tersedia/);
    assert.doesNotMatch(render(), /Apakah tiket acara ini gratis/);
});

test('kontak panitia menampilkan setiap nama dan tombol WhatsApp serta kontak lama tanpa nomor', () => {
    const html = render({ contacts: [{ name: 'Panitia <uji>', whatsapp: '6281234567890' }, { name: 'Panitia kedua', whatsapp: '6281234567891' }] });
    assert.match(html, /Panitia &lt;uji&gt;/);
    assert.match(html, /Panitia kedua/);
    for (const phone of ['6281234567890', '6281234567891']) assert.ok(html.includes(`href="https://wa.me/${phone}"`));
    assert.match(html, /aria-label="Hubungi Panitia &lt;uji&gt; melalui WhatsApp"/);
    assert.match(html, /target="_blank" rel="noopener noreferrer"/);
    const legacy = render({ contacts: [{ name: 'Kontak lama', whatsapp: null }] });
    assert.match(legacy, /Kontak lama/);
    assert.doesNotMatch(legacy, /href="https:\/\/wa.me\//);
    assert.match(render({ contacts: [] }), /Kontak resmi akan diumumkan/);
});

test('timeline memisahkan race pack Umum dan Undangan tanpa menyalin jadwal antarjalur', () => {
    const timeline = settings => render(settings).match(/<ol class="story-timeline-list">([\s\S]*?)<\/ol>/)[1];
    const items = [...timeline({ race_pack_info: 'Jadwal Umum sintetis', race_pack_invitation_info: 'Jadwal Undangan <uji>' }).matchAll(/<li\b[^>]*>([\s\S]*?)<\/li>/g)].map(match => match[1]);
    assert.equal(items.length, 4);
    const general = items.find(item => /<h3>[^<]*Umum<\/h3>/.test(item));
    const invitation = items.find(item => /<h3>[^<]*Undangan<\/h3>/.test(item));
    assert.ok(general && invitation);
    assert.match(general, /Jadwal Umum sintetis/);
    assert.match(invitation, /Jadwal Undangan &lt;uji&gt;/);
    assert.doesNotMatch(invitation, /Jadwal Umum sintetis/);
    assert.match(items[3], /dateTime="2026-12-12"/);
    const unset = [...timeline({ race_pack_info: 'Jadwal Umum sintetis' }).matchAll(/<li\b[^>]*>([\s\S]*?)<\/li>/g)].map(match => match[1]).find(item => /<h3>[^<]*Undangan<\/h3>/.test(item));
    assert.match(unset, /Jadwal dan lokasi akan diumumkan panitia/);
    assert.doesNotMatch(unset, /Jadwal Umum sintetis/);
});

test('peta rute memakai gambar resmi utuh dan menyediakan ukuran penuh untuk mobile', () => {
    const html = render();
    const section = html.match(/<section[^>]*id="rute"[\s\S]*?<\/section>/)[0];
    assert.doesNotMatch(section, /<iframe/);
    assert.match(section, /<figure[^>]*id="event-route-map"/);
    const image = section.match(/<img[^>]*>/)[0];
    assert.match(image, /src="\/assets\/rute-layout-5k-1280.webp"/);
    assert.match(image, /srcSet="[^"]*rute-layout-5k-800.webp 800w[^"]*rute-layout-5k-2560.webp 2560w"/);
    assert.match(image, /sizes="\(max-width: 700px\) calc\(100vw - 34px\)/);
    assert.doesNotMatch(image, /(?:src|srcSet)="[^"]*rute-layout-5k\.webp/);
    assert.match(image, /alt="Peta rute Fun Run 5K/);
    assert.match(image, /width="6188" height="3375"/);
    assert.match(image, /loading="lazy" decoding="async"/);
    const links = [...section.matchAll(/<a[^>]*>/g)].map(match => match[0]);
    assert.equal(links.length, 2);
    for (const link of links) {
        assert.match(link, /href="\/assets\/rute-layout-5k.webp"/);
        assert.match(link, /target="_blank" rel="noopener noreferrer"/);
    }
    assert.match(section, /Perbesar peta/);
    assert.match(section, /Cubit layar/);
    assert.match(section, /aria-controls="event-route-map"/);
});

test('pilihan gabungan 2K dan Integrity Parade memakai jalur sumber tanpa mengubah rute 5K', async () => {
    const { eventRoutes } = await import(stubs['../lib/eventRoutes']);
    assert.equal(eventRoutes['2k'].label, 'Inclusive Walk 2K & Integrity Parade');
    assert.notEqual(eventRoutes['5k'].url, eventRoutes['2k'].url);
    const walk = new URL(eventRoutes['2k'].url);
    assert.equal(walk.origin, 'https://onthegomap.com');
    assert.equal(walk.searchParams.get('context'), 'share');
    assert.equal(walk.searchParams.get('d'), '2461');
    assert.equal(walk.searchParams.get('f'), 'd4ebd71099');
    assert.equal(createHash('sha256').update(walk.searchParams.get('r2')).digest('hex'), '62c048ad3e1b1096bd7ddc790a8111e29282092f95f8170c84f236a6cf09f6ba');
    assert.equal(eventRoutes['2k'].image, '/assets/rute-layout-2k.webp');
    assert.equal(eventRoutes['5k'].image, '/assets/rute-layout-5k.webp');
    for (const route of Object.values(eventRoutes)) assert.ok((await stat(new URL(`../../public${route.image}`, import.meta.url))).size < 650000);
    for (const route of Object.values(eventRoutes)) {
        assert.ok(route.srcSet.includes(route.preview));
        for (const candidate of route.srcSet.split(', ')) {
            const [path, descriptor] = candidate.split(' ');
            const file = await readFile(new URL(`../../public${path}`, import.meta.url));
            assert.equal(file.subarray(8, 12).toString(), 'WEBP');
            assert.ok(file.length < 330000);
            assert.match(descriptor, /^(800|1280|1920|2560)w$/);
        }
    }
    const html = render();
    for (const [key, route] of Object.entries(eventRoutes)) {
        assert.ok(html.includes(route.label.replaceAll('&', '&amp;')));
        assert.ok(html.includes(`value="${key}"`));
    }
    assert.equal((html.match(/name="event-route"/g) || []).length, 2);
    assert.equal((html.match(/<iframe\b/g) || []).length, 0);
    assert.match(html, /Pilih rute kegiatan/);
    assert.match(html, /Lihat rute 2K/);
    assert.match(html, /Lihat rute Parade/);
});
