import { ArrowLeft, ScanLine } from 'lucide-react';
import { Link, StaffLayout, wib } from '../Components/UI';
import type { RacePackParticipant } from './RacePackDashboard';

export default function RacePackDetail({ participant: p, back_url }: { participant: RacePackParticipant; back_url: string }) {
    const fields = [
        ['Nama peserta', p.name], ['Nomor BIB', p.bib], ['Jalur', p.lane], ['Batch', p.batch], ['Kategori', p.activity],
        ['Instansi', p.institution_name], ['Ukuran jersey', p.jersey_size], ['Status pengambilan', p.collected_at ? 'Sudah diambil' : 'Belum diambil'],
        ['Metode pengambilan', p.method_label], ['Nama penerima', p.receiver_name], ['WhatsApp wakil', p.representative_whatsapp],
        ['Waktu pengambilan (WIB)', p.collected_at ? wib(p.collected_at) : null], ['Dicatat oleh petugas', p.staff], ['Catatan petugas', p.note],
    ];
    return <StaffLayout title="Detail Race Pack">
        <div className="button-row"><Link className="button button-outline button-small" href={back_url}><ArrowLeft size={17} aria-hidden="true" />Kembali ke Dashboard</Link><Link className="button button-small" href="/petugas/race-pack"><ScanLine size={17} aria-hidden="true" />Buka Scanner</Link></div>
        <section className="panel participant-detail-heading"><div><span className="eyebrow">PENERIMAAN PERLENGKAPAN</span><h2>{p.name}</h2><p>{p.activity} · {p.lane}</p></div><div className="participant-detail-bib"><span>Nomor BIB</span><strong>{p.bib}</strong></div></section>
        <section className="panel participant-detail-card"><h2>Data peserta & pengambilan</h2><dl>{fields.map(([label, value]) => <div key={label} className={label === 'Catatan petugas' ? 'detail-wide' : ''}><dt>{label}</dt><dd>{value || '—'}</dd></div>)}</dl></section>
    </StaffLayout>;
}
