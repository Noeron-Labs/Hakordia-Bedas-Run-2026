import { ArrowLeft, ClipboardList } from 'lucide-react';
import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { StaffLayout, Link, Field, Notice, wib } from '../Components/UI';

type Column = { key: string; label: string; group: string };
type Cancellation = { url: string; count: number; cancelled: boolean; collected: boolean; reason: string | null; at: string | null; actor: string | null };
type Props = { participant: Record<string, string | number | null>; columns: Column[]; guardian_consent_url?: string | null; back_url: string; cancellation?: Cancellation | null };

function CancelRegistration({ cancellation }: { cancellation: Cancellation }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '', confirmed: false });
    const errors = form.errors as Record<string, string>;
    return <section className="panel">
        <h2>{cancellation.cancelled ? 'Pendaftaran dibatalkan' : 'Pembatalan Pendaftaran'}</h2>
        {cancellation.cancelled ? <>
            <p>Tiket dan QR tidak berlaku. Kuota telah dikembalikan; nomor BIB tetap disimpan.</p>
            {cancellation.at && <p>{wib(cancellation.at)} · {cancellation.actor || 'Admin'}</p>}
            {cancellation.reason && <p>Alasan: {cancellation.reason}</p>}
        </> : cancellation.collected ? <Notice>Pendaftaran tidak dapat dibatalkan karena race pack peserta atau pendamping sudah diambil.</Notice> : <>
            <p>Pembatalan berlaku untuk {cancellation.count} peserta dalam paket ini{cancellation.count > 1 ? ' (utama dan pendamping)' : ''}. Kuota kembali tersedia. Tiket dan QR dinonaktifkan; BIB tidak digunakan ulang.</p>
            {!open ? <button type="button" className="button button-outline" onClick={() => setOpen(true)}>Batalkan pendaftaran</button> : <form onSubmit={event => {
                event.preventDefault();
                if (form.processing) return;
                form.post(cancellation.url, { preserveScroll: true, onNetworkError: () => {
                    form.setError('reason', 'Koneksi terputus. Muat ulang detail untuk memeriksa hasil atau coba kembali; pembatalan tidak menggandakan pengembalian kuota.');
                    return false;
                } });
            }}>
                <Field label="Alasan pembatalan" error={errors.reason}><textarea required minLength={5} maxLength={1000} value={form.data.reason} disabled={form.processing} onChange={event => form.setData('reason', event.target.value)} /></Field>
                <label className="checkbox-label"><input type="checkbox" required checked={form.data.confirmed} disabled={form.processing} onChange={event => form.setData('confirmed', event.target.checked)} />Saya memastikan seluruh paket dibatalkan. Tindakan ini tidak dapat diurungkan.</label>
                {errors.confirmed && <p role="alert" className="field-error">{errors.confirmed}</p>}
                {errors.registration && <Notice error>{errors.registration}</Notice>}
                <div className="button-row"><button className="button" disabled={form.processing}>{form.processing ? 'Membatalkan…' : 'Ya, batalkan pendaftaran'}</button><button type="button" className="button button-outline" disabled={form.processing} onClick={() => { setOpen(false); form.reset(); form.clearErrors(); }}>Kembali</button></div>
            </form>}
        </>}
    </section>;
}
function display(key: string, value: string | number | null) {
    if (value === null || value === '') return '—';
    if (key === 'birth_date' && /^\d{4}-\d{2}-\d{2}$/.test(String(value))) return String(value).split('-').reverse().join('/');
    return value;
}
export default function ParticipantDetail({ participant, columns, guardian_consent_url, back_url, cancellation }: Props) {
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
        {cancellation && <CancelRegistration cancellation={cancellation} />}
    </StaffLayout>;
}
