import { ChevronLeft, ChevronRight, ScrollText } from 'lucide-react';
import { StaffLayout, Link, wib } from '../Components/UI';

type Log = { id: number; action: string; actor: string | null; subject: string; reason: string | null; created_at: string };
type Props = { logs: { data: Log[]; total: number; from: number | null; to: number | null; links: { url: string | null; active: boolean; label: string }[] } };
const actions: Record<string, string> = {
    'account.updated': 'Pengaturan akun diperbarui',
    'ticket.cancelled': 'Pendaftaran dibatalkan',
    'race_pack.viewed': 'Detail race pack dibuka',
    'submission.approved': 'Pendaftaran divalidasi', 'submission.rejected': 'Pendaftaran ditolak', 'submission.viewed': 'Detail validasi dibuka',
    'participant.viewed': 'Detail peserta dibuka', 'participants.exported': 'Data peserta diekspor', 'guardian_consent.downloaded': 'Surat wali diunduh',
    'race_pack.collected': 'Race pack diserahkan', 'race_pack.corrected': 'Pengambilan race pack dikoreksi',
    'settings.updated': 'Informasi acara diperbarui', 'faqs.updated': 'FAQ diperbarui', 'bib.prefixes.updated': 'Prefix BIB diperbarui',
    'institution.saved': 'Instansi disimpan', 'institution.deleted': 'Instansi dihapus', 'institutions.imported': 'Instansi diimpor', 'institutions.import_cancelled': 'Impor instansi dibatalkan',
    'invitation.saved': 'Undangan disimpan', 'invitation.rotated': 'Tautan undangan diganti', 'invitation.draft.saved': 'Draf undangan disimpan', 'invitation.draft.viewed': 'Draf undangan dibuka', 'invitation.draft.cancelled': 'Draf undangan dibatalkan',
    'batches.saved': 'Batch disimpan', 'batches.deleted': 'Batch dihapus', 'allocations.saved': 'Alokasi disimpan', 'allocations.deleted': 'Alokasi dihapus',
    'participant_types.saved': 'Jenis peserta diperbarui', 'users.saved': 'Pengguna petugas disimpan', 'booths.saved': 'Photo booth disimpan', 'booth.scanned': 'QR photo booth dipindai', 'booth.display_rotated': 'Tautan display diganti',
};

export default function SystemLogs({ logs }: Props) {
    return <StaffLayout title="Log Sistem"><section className="panel system-logs">
        <div className="panel-heading"><div><h2><ScrollText size={22} aria-hidden="true" />Riwayat aktivitas sistem</h2><p className="muted">Aktivitas terbaru ditampilkan lebih dahulu.</p></div><strong>{logs.total.toLocaleString('id-ID')} aktivitas</strong></div>
        <div className="table-wrap" role="region" tabIndex={0} aria-label="Riwayat aktivitas, geser untuk melihat seluruh kolom"><table><thead><tr><th scope="col">Waktu (WIB)</th><th scope="col">Petugas</th><th scope="col">Aktivitas</th><th scope="col">Subjek / alasan</th></tr></thead>
            <tbody>{logs.data.map(log => <tr key={log.id}><td><time dateTime={log.created_at}>{wib(log.created_at)}</time></td><td>{log.actor || 'Sistem'}</td><td><strong>{actions[log.action] || log.action}</strong><small>{log.action}</small></td><td className="break">{log.subject}{log.reason && <small className="system-log-reason">{log.reason}</small>}</td></tr>)}</tbody>
        </table>{!logs.data.length && <p className="empty">Belum ada aktivitas tercatat.</p>}</div>
        <div className="system-logs-footer"><p className="muted">Menampilkan {logs.from || 0}–{logs.to || 0} dari {logs.total.toLocaleString('id-ID')} aktivitas</p><nav className="pagination institution-pagination" aria-label="Halaman log sistem">{logs.links.map((link, index) => {
            const previous = index === 0;
            const next = index === logs.links.length - 1;
            const label = previous ? 'Sebelumnya' : next ? 'Berikutnya' : link.label;
            if (label === '...') return <span key={index} aria-hidden="true">…</span>;
            const content = <>{previous && <ChevronLeft size={17} aria-hidden="true" />}{label}{next && <ChevronRight size={17} aria-hidden="true" />}</>;
            return link.url ? <Link key={index} href={link.url} className={`institution-page${link.active ? ' selected' : ''}`} aria-current={link.active ? 'page' : undefined} aria-label={previous || next ? label : `Halaman ${label}`}>{content}</Link> : <span key={index} className="institution-page" aria-disabled="true">{content}</span>;
        })}</nav></div>
    </section></StaffLayout>;
}
