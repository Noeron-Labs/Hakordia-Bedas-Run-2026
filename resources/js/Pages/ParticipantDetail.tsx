import { ArrowLeft, ClipboardList } from 'lucide-react';
import { StaffLayout, Link } from '../Components/UI';

type Column = { key: string; label: string; group: string };
type Props = { participant: Record<string, string | number | null>; columns: Column[]; guardian_consent_url?: string | null; back_url: string };
function display(key: string, value: string | number | null) {
    if (value === null || value === '') return '—';
    if (key === 'birth_date' && /^\d{4}-\d{2}-\d{2}$/.test(String(value))) return String(value).split('-').reverse().join('/');
    return value;
}
export default function ParticipantDetail({ participant, columns, guardian_consent_url, back_url }: Props) {
    const groups = [...new Set(columns.map(column => column.group))].filter(group => group !== 'Hubungan Peserta' || participant.partner_name || participant.partner_bib);
    return <StaffLayout title="Detail Peserta">
        <Link href={back_url} className="button button-outline button-small"><ArrowLeft size={17} aria-hidden="true" />Kembali ke Daftar Peserta</Link>
        <section className="panel participant-detail-heading">
            <div><span className="eyebrow">DETAIL PESERTA</span><h2>{participant.name}</h2><p>{participant.activity} · {participant.lane}</p></div>
            <div className="participant-detail-bib"><span>Nomor BIB</span><strong>{participant.bib || 'Belum terbit'}</strong></div>
        </section>
        {guardian_consent_url && <section className="panel"><h2>Surat persetujuan orang tua/wali</h2><a className="text-link" href={guardian_consent_url}>Unduh surat persetujuan</a></section>}
        <div className="participant-detail-grid">{groups.map(group => <section key={group} className="panel participant-detail-card">
            <h2><ClipboardList size={19} aria-hidden="true" />{group}</h2>
            <dl>
                {columns.filter(column => column.group === group).map(column => <div key={column.key} className={column.key === 'address' || column.key === 'pickup_note' || column.key === 'rejection_reason' ? 'detail-wide' : ''}>
                    <dt>{column.label}</dt><dd>{display(column.key, participant[column.key])}</dd>
                </div>)}
            </dl>
        </section>)}</div>
    </StaffLayout>;
}
