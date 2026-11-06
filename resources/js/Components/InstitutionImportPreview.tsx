import { useEffect, useId, useRef } from 'react';
import { FileSpreadsheet, X } from 'lucide-react';
import { Notice } from './UI';

export type InstitutionPreview = { id: string; expires_at: number; page: number; total: number; counts: Record<'new' | 'existing' | 'duplicate' | 'invalid' | 'blank', number>; rows: { row: number; name: string; status: string; reason: string | null }[]; result: { inserted: number; skipped: number } | null };
const statuses: Record<string, string> = { new: 'Baru', existing: 'Sudah Ada', duplicate: 'Duplikat dalam File', invalid: 'Bermasalah' };
type Props = { preview: InstitutionPreview; busy: string; uncertain: boolean; error?: string; onClose: () => void; onCancel: () => void; onConfirm: () => void; onPage: (page: number) => void; onCheck: () => void };
export default function InstitutionImportPreview({ preview, busy, uncertain, error, onClose, onCancel, onConfirm, onPage, onCheck }: Props) {
    const dialog = useRef<HTMLDialogElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const body = useRef<HTMLDivElement>(null);
    const title = useId();
    const description = useId();
    useEffect(() => {
        const element = dialog.current!;
        const previous = document.activeElement as HTMLElement | null;
        const overflow = document.body.style.overflow;
        element.showModal();
        document.body.style.overflow = 'hidden';
        return () => { element.close(); document.body.style.overflow = overflow; if (previous?.isConnected) previous.focus(); };
    }, []);
    useEffect(() => { heading.current?.focus(); body.current?.scrollTo({ top: 0 }); }, [preview.page]);
    const blocked = !!busy || uncertain;
    return <dialog ref={dialog} className="institution-import-modal" aria-modal="true" aria-labelledby={title} aria-describedby={description} onCancel={event => { event.preventDefault(); if (!busy) onClose(); }}>
        <div className="institution-import-shell">
            <header className="institution-import-heading">
                <span className="institution-import-icon" aria-hidden="true"><FileSpreadsheet size={27} /></span>
                <div><span className="eyebrow">MASTER INSTANSI</span><h2 ref={heading} tabIndex={-1} id={title}>Pratinjau Impor</h2><p id={description}>Instansi belum disimpan. Periksa data sebelum konfirmasi.</p></div>
                <button type="button" className="institution-import-close" aria-label="Tutup pratinjau" disabled={!!busy} onClick={onClose}><X size={22} /></button>
            </header>
            <div ref={body} className="institution-import-body" aria-busy={!!busy}>
                <div className="institution-import-counts">{(['new', 'existing', 'duplicate', 'invalid'] as const).map(status => <div key={status} className={`import-count import-count-${status}`}><strong>{preview.counts[status]}</strong><span>{statuses[status]}</span></div>)}</div>
                <p className="muted">{preview.counts.blank} baris kosong dilewati · Pratinjau berlaku 30 menit.</p>
                <div className="table-wrap institution-import-table" role="region" aria-label="Hasil pemeriksaan Excel instansi" tabIndex={0}><table><thead><tr><th scope="col">Baris Excel</th><th scope="col">Nama Instansi</th><th scope="col">Pemeriksaan</th><th scope="col">Keterangan</th></tr></thead><tbody>{preview.rows.map(row => <tr key={row.row}><td>{row.row}</td><td>{row.name || '—'}</td><td><span className={`import-row-status import-row-${row.status}`}>{statuses[row.status]}</span></td><td>{row.reason || '—'}</td></tr>)}</tbody></table></div>
                <nav className="pagination" aria-label="Halaman pratinjau"><button type="button" disabled={blocked || preview.page <= 1} onClick={() => onPage(preview.page - 1)}>Sebelumnya</button><span>Halaman {preview.page} / {Math.max(1, Math.ceil(preview.total / 50))}</span><button type="button" disabled={blocked || preview.page * 50 >= preview.total} onClick={() => onPage(preview.page + 1)}>Berikutnya</button></nav>
                {busy === 'page' && <p role="status">Memuat halaman pratinjau…</p>}
                {error && <Notice error>{error}</Notice>}
                {preview.counts.invalid > 0 && <Notice error>Perbaiki baris bermasalah di Excel, lalu unggah ulang. Tidak ada data yang disimpan.</Notice>}
                {uncertain && <Notice error>Hasil tindakan belum dapat dipastikan. Periksa status sebelum mencoba lagi. <button type="button" className="text-link" disabled={!!busy} onClick={onCheck}>{busy === 'status' ? 'Memeriksa…' : 'Periksa status'}</button></Notice>}
            </div>
            <footer className="institution-import-footer"><p>Tutup hanya menyembunyikan pratinjau. Batal Impor membuang pratinjau ini.</p><div><button type="button" className="button button-outline" disabled={blocked} onClick={onCancel}>{busy === 'cancel' ? 'Membatalkan…' : 'Batal Impor'}</button><button type="button" className="button" disabled={blocked || preview.counts.invalid > 0} onClick={onConfirm}>{busy === 'commit' ? 'Mengimpor…' : 'Konfirmasi Impor'}</button></div></footer>
        </div>
    </dialog>;
}
