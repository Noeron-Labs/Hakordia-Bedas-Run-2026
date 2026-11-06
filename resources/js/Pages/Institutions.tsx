import { useEffect, useRef, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Field, Link, Notice, StaffLayout } from '../Components/UI';
import InstitutionImportPreview, { type InstitutionPreview } from '../Components/InstitutionImportPreview';

type Institution = { id: number; name: string; active: boolean };
type PageLink = { url: string | null; label: string; active: boolean };
export default function Institutions({ institutions, filters, preview }: { institutions: { data: Institution[]; total: number; links: PageLink[] }; filters: { q?: string; page?: number }; preview: InstitutionPreview | null }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [q, setQ] = useState(filters.q || '');
    const [stale, setStale] = useState(false);
    const [previewOpen, setPreviewOpen] = useState(!!preview && !preview.result);
    const [busy, setBusy] = useState('');
    const [uncertain, setUncertain] = useState(false);
    const [failure, setFailure] = useState('');
    const fileInput = useRef<HTMLInputElement>(null);
    const activeVisit = useRef<{ method: string; path: string } | null>(null);
    useEffect(() => router.on('before', event => {
        const active = activeVisit.current;
        if (active && (event.detail.visit.method !== active.method || event.detail.visit.url.pathname !== active.path)) return false;
    }), []);
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const form = useForm({ name: '', active: true });
    const upload = useForm<{ file: File | null }>({ file: null });
    const commit = useForm({ preview_id: preview?.id || '' });
    const open = (row?: Institution) => { form.clearErrors(); form.setData({ name: row?.name || '', active: row?.active ?? true }); setEditing(row?.id || 'new'); };
    const begin = (operation: string, method: string, path: string) => {
        if (activeVisit.current) return false;
        activeVisit.current = { method, path }; setBusy(operation); setFailure('');
        return true;
    };
    const finish = () => { activeVisit.current = null; setBusy(''); };
    const clearFile = () => { upload.reset(); if (fileInput.current) fileInput.current.value = ''; setStale(false); };
    const unknown = () => { setUncertain(true); return false; };
    const mutate = (action: 'commit' | 'cancel') => {
        if (!preview || uncertain || (action === 'commit' && preview.counts.invalid > 0)) return;
        const path = action === 'commit' ? '/admin/master-instansi/impor' : '/admin/master-instansi/pratinjau';
        if (!begin(action, action === 'commit' ? 'post' : 'delete', path)) return;
        commit.clearErrors(); commit.transform(() => ({ preview_id: preview.id }));
        const options = { preserveScroll: true, onSuccess: () => { setPreviewOpen(false); clearFile(); }, onNetworkError: unknown, onHttpException: unknown, onFinish: finish };
        if (action === 'commit') commit.post(path, options); else commit.delete(path, options);
    };
    const loadPreview = (page: number, check = false) => {
        if (!begin(check ? 'status' : 'page', 'get', '/admin/master-instansi')) return;
        router.get('/admin/master-instansi', { q: filters.q || '', page: filters.page || 1, preview_page: page }, {
            only: check ? ['preview', 'institutions'] : ['preview'], replace: true, preserveState: true, preserveScroll: true,
            onSuccess: response => {
                if (check) {
                    setUncertain(false); commit.clearErrors();
                    const current = response.props.preview as InstitutionPreview | null;
                    if (!current || current.result || current.id !== preview?.id) { setPreviewOpen(false); clearFile(); }
                }
            },
            onError: () => setFailure('Pratinjau belum dapat dimuat. Coba lagi.'),
            onNetworkError: () => { setFailure('Koneksi terputus. Pratinjau belum diperbarui.'); return false; },
            onHttpException: () => { setFailure('Pratinjau belum dapat dimuat. Coba lagi.'); return false; },
            onFinish: finish,
        });
    };
    return <StaffLayout title="Instansi">{errors.registration && <Notice error>{errors.registration}</Notice>}
        <section className="panel"><div className="panel-heading"><h2>Impor Instansi</h2><a className="button button-outline button-small" href="/admin/master-instansi/template">Unduh Template Excel</a></div>
            <p>Satu kolom <strong>nama_instansi</strong>. File .xlsx maksimal 5 MB dan 5.000 baris data.</p>
            <form onSubmit={event => { event.preventDefault(); if (!begin('preview', 'post', '/admin/master-instansi/pratinjau')) return; upload.post('/admin/master-instansi/pratinjau', { forceFormData: true, preserveScroll: true, onSuccess: () => { setStale(false); setPreviewOpen(true); commit.clearErrors(); }, onNetworkError: () => { setFailure('Koneksi terputus. Periksa pratinjau kembali.'); return false; }, onHttpException: () => { setFailure('Pratinjau belum dapat dibuat. Coba lagi.'); return false; }, onFinish: finish }); }}>
                <Field label="File Excel instansi" error={upload.errors.file}><input ref={fileInput} type="file" accept=".xlsx" required disabled={!!busy || uncertain} onChange={event => { upload.setData('file', event.target.files?.[0] || null); upload.clearErrors('file'); setStale(true); }}/></Field>
                <button className="button" disabled={!!busy || uncertain}>{upload.processing ? 'Memeriksa…' : 'Periksa Pratinjau'}</button>
            </form>
            {failure && !previewOpen && <Notice error>{failure}</Notice>}
            {preview && !stale && !preview.result && <button type="button" className="button button-outline institution-preview-open" disabled={!!busy} onClick={() => setPreviewOpen(true)}>Lihat Pratinjau</button>}
            {preview?.result && <Notice>Impor selesai: {preview.result.inserted} instansi baru, {preview.result.skipped} dilewati.</Notice>}
            {preview && !stale && previewOpen && !preview.result && <InstitutionImportPreview key={preview.id} preview={preview} busy={busy} uncertain={uncertain} error={failure || (commit.errors as Record<string, string>).file || commit.errors.preview_id}
                onClose={() => { if (!activeVisit.current) setPreviewOpen(false); }} onCancel={() => mutate('cancel')} onConfirm={() => mutate('commit')} onPage={page => loadPreview(page)} onCheck={() => loadPreview(preview.page, true)} />}
            {uncertain && (!preview || stale) && <Notice error>Periksa status impor sebelum mencoba lagi. <button type="button" className="text-link" disabled={!!busy} onClick={() => loadPreview(1, true)}>Periksa status</button></Notice>}
        </section>
        <section className="panel"><div className="panel-heading"><h2>Master Instansi</h2><button className="button button-small" onClick={() => open()}>Tambah Instansi</button></div>
            <form className="filter-row" onSubmit={event => { event.preventDefault(); router.get('/admin/master-instansi', { q }); }}><Field label="Cari instansi"><input maxLength={150} value={q} onChange={event => setQ(event.target.value)}/></Field><button className="button">Cari</button></form>
            {editing && <form className="institution-editor" onSubmit={event => { event.preventDefault(); const options = { preserveScroll: true, onSuccess: () => setEditing(null) }; if (editing === 'new') form.post('/admin/master-instansi', options); else form.put(`/admin/master-instansi/${editing}`, options); }}>
                <h3>{editing === 'new' ? 'Tambah Instansi' : 'Ubah Instansi'}</h3><Field label="Nama instansi" error={form.errors.name}><input required maxLength={150} value={form.data.name} onChange={event => form.setData('name', event.target.value)}/></Field>
                <label className="checkbox-row"><input type="checkbox" checked={form.data.active} onChange={event => form.setData('active', event.target.checked)}/>Aktif untuk pilihan peserta baru</label>
                <div className="form-actions"><button className="button" disabled={form.processing}>Simpan Instansi</button><button type="button" onClick={() => setEditing(null)}>Batal</button></div>
            </form>}
            <p>{institutions.total} instansi</p><div className="table-wrap"><table><thead><tr><th>Nama Instansi</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{institutions.data.map(row => <tr key={row.id}><td>{row.name}</td><td>{row.active ? 'Aktif' : 'Nonaktif'}</td><td><div className="row-actions"><button onClick={() => open(row)}>Ubah</button><button onClick={() => router.put(`/admin/master-instansi/${row.id}`, { name: row.name, active: !row.active }, { preserveScroll: true })}>{row.active ? 'Nonaktifkan' : 'Aktifkan'}</button><button onClick={() => { if (confirm('Hapus instansi yang belum digunakan ini?')) router.delete(`/admin/master-instansi/${row.id}`, { preserveScroll: true }); }}>Hapus</button></div></td></tr>)}</tbody></table></div>
            {!institutions.data.length && <p className="empty">Belum ada instansi yang sesuai.</p>}
            <nav className="pagination institution-pagination" aria-label="Halaman instansi">{institutions.links.map((link, i) => {
                const previous = i === 0;
                const next = i === institutions.links.length - 1;
                const label = previous ? 'Sebelumnya' : next ? 'Berikutnya' : link.label;
                if (label === '...') return <span key={i} className="institution-page-gap" aria-hidden="true">…</span>;
                const content = <>{previous && <ChevronLeft size={17} aria-hidden="true" />}{label}{next && <ChevronRight size={17} aria-hidden="true" />}</>;
                return link.url ? <Link key={i} href={link.url} preserveScroll className={`institution-page${link.active ? ' selected' : ''}`} aria-current={link.active ? 'page' : undefined} aria-label={previous || next ? label : `Halaman ${label}`}>{content}</Link> : <span key={i} className="institution-page" aria-disabled="true">{content}</span>;
            })}</nav>
        </section>
    </StaffLayout>;
}
