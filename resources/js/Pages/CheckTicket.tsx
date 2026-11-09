import { useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Field, Notice, PublicLayout } from '../Components/UI';
import Turnstile from '../Components/Turnstile';
import RegistrationAlert from '../Components/RegistrationAlert';
import { TicketContent, type TicketProps } from './Ticket';
import { Search, Clock3, XCircle } from 'lucide-react';

type Result = { status: 'pending' | 'valid' | 'rejected'; reason?: string | null; companion?: TicketProps } & Partial<TicketProps>;
export default function CheckTicket({ result, turnstile_key, local_bypass, race_pack_info }: { result: Result | null; turnstile_key?: string; local_bypass: boolean; race_pack_info?: string | null }) {
    const form = useForm({ nik: '', turnstile_token: '' });
    const [reset, setReset] = useState(0);
    const [message, setMessage] = useState<string | null>(null);
    const [showResult, setShowResult] = useState(true);
    const input = useRef<HTMLInputElement>(null);
    return <PublicLayout title="Cek Tiket"><section className={`container ticket-check${showResult && result?.status === 'valid' && result.companion ? ' ticket-check-pair' : ''}`}>
        <div className="ticket-check-form"><span className="eyebrow">HAKORDIA BEDAS RUN 2026</span><h1>Cek Tiket</h1><p>Masukkan NIK yang digunakan saat mendaftar untuk melihat hasil validasi dan tiket.</p>
            <form onSubmit={event => { event.preventDefault(); setShowResult(false); form.post('/cek-tiket', {
                preserveScroll: true, onError: errors => setMessage(errors.nik || Object.values(errors)[0] || 'Pencarian belum berhasil.'),
                onSuccess: () => setShowResult(true), onFinish: () => { form.setData('turnstile_token', ''); setReset(value => value + 1); },
            }); }}>
                <Field label="NIK (16 digit)" error={form.errors.nik}><input ref={input} value={form.data.nik} inputMode="numeric" pattern="[0-9]{16}" maxLength={16} required autoComplete="off" aria-invalid={!!form.errors.nik} onChange={event => { form.setData('nik', event.target.value); form.clearErrors('nik'); setShowResult(false); }}/></Field>
                {local_bypass ? <small>Mode development: pemeriksaan Turnstile dilewati. Data uji saja.</small> : turnstile_key ? <Turnstile siteKey={turnstile_key} action="ticket_lookup" reset={reset} onToken={token => form.setData('turnstile_token', token)}/> : <Notice>Formulir belum siap. Hubungi panitia.</Notice>}
                <button className="button" disabled={form.processing || (!local_bypass && !form.data.turnstile_token)}><Search size={18}/>{form.processing ? 'Mencari…' : 'Cari Tiket'}</button>
            </form>
        </div>
        {showResult && result?.status === 'pending' && <div className="lookup-status" role="status"><Clock3 size={36}/><h2>Menunggu validasi admin</h2><p>Pendaftaran Anda diterima. Tiket belum terbit. Silakan cek kembali setelah data divalidasi admin.</p></div>}
        {showResult && result?.status === 'rejected' && <div className="lookup-status" role="status"><XCircle size={36}/><h2>Pendaftaran Ditolak</h2><p>{result.reason}</p></div>}
        {showResult && result?.status === 'valid' && result.ticket && result.access && <><p className="lookup-valid" role="status">Valid · Data sudah disetujui admin.</p><div className={result.companion ? 'lookup-tickets' : undefined}><TicketContent key={result.access} ticket={result.ticket} access={result.access} qr_code={result.qr_code} race_pack_info={race_pack_info} participant_role={result.companion ? 'Tiket Peserta Utama' : undefined}/>{result.companion && <TicketContent key={result.companion.access} {...result.companion} participant_role="Tiket Pendamping" race_pack_info={race_pack_info}/>}</div></>}
        {message && <RegistrationAlert title="Pencarian belum berhasil" buttonLabel="Periksa NIK" message={message} onClose={() => { setMessage(null); input.current?.focus(); }}/>} 
    </section></PublicLayout>;
}
