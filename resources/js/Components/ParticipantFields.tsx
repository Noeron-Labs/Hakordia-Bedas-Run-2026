import { Field, ArrowRight } from './UI';
import { Ruler } from 'lucide-react';
import ParticipantNameField from './ParticipantNameField';
import AddressFields, { emptyRegions, GenderField } from './AddressFields';
import { guardianConsentRequired } from '../lib/guardianConsent';
import type { NamePolicy } from '../lib/participantName';

export const emptyParticipant = { ...emptyRegions, gender: '', name: '', name_initial_confirmed: false, birth_date: '', guardian_consent: null as File | null, emergency_contact: '', address: '', jersey_size: '', blood_type: 'Tidak tahu', medical_history: '' };
export type ParticipantData = typeof emptyParticipant;
export default function ParticipantFields({ value, onChange, errors, policy, sizes, eventDate, prefix = 'participant', showSizeChart = true }: {
    value: ParticipantData; onChange: (change: Partial<ParticipantData>) => void; errors: Record<string, string>; policy: NamePolicy; sizes: string[]; eventDate: string; prefix?: string; showSizeChart?: boolean;
}) {
    return <>
        <ParticipantNameField id={`${prefix}-name`} value={value.name} confirmed={value.name_initial_confirmed} policy={policy} error={errors.name} confirmationError={errors.name_initial_confirmed} onChange={name => onChange({ name, name_initial_confirmed: false })} onConfirm={name_initial_confirmed => onChange({ name_initial_confirmed })}/>
        <div className="form-grid">
            <Field label="Tanggal lahir" error={errors.birth_date}><input type="date" value={value.birth_date} required onChange={event => onChange({ birth_date: event.target.value, ...(!guardianConsentRequired(event.target.value, eventDate) ? { guardian_consent: null } : {}) })}/></Field>
            <Field label="Kontak darurat" error={errors.emergency_contact}><input type="tel" pattern="[+]?[0-9]{9,15}" value={value.emergency_contact} required onChange={event => onChange({ emergency_contact: event.target.value })}/></Field>
        </div>
        {guardianConsentRequired(value.birth_date, eventDate) && <section className="guardian-consent" aria-labelledby={`${prefix}-guardian-title`}>
            <h3 id={`${prefix}-guardian-title`}>Persetujuan orang tua/wali</h3>
            <p id={`${prefix}-guardian-help`}>Usia belum 17 tahun pada hari acara, {eventDate.split('-').reverse().join('/')}. Unggah surat yang sudah ditandatangani orang tua/wali.</p>
            <a className="text-link" href="/documents/surat-persetujuan-orang-tua.pdf" target="_blank" rel="noopener noreferrer">Buka surat persetujuan orang tua untuk dicetak ↗</a>
            <Field label="Surat persetujuan orang tua/wali" error={errors.guardian_consent} hint="PDF, JPG, atau PNG · maksimal 5 MB. Tidak perlu melampirkan KTP/KK.">
                <input id={`${prefix}-guardian-consent`} type="file" aria-invalid={!!errors.guardian_consent} aria-describedby={`${prefix}-guardian-help`} accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required={!value.guardian_consent} onChange={event => {
                    const file = event.target.files?.[0] ?? null;
                    const error = file && (file.size > 5 * 1024 * 1024 ? 'Ukuran surat persetujuan maksimal 5 MB.' : !/\.(pdf|jpe?g|png)$/i.test(file.name) ? 'Gunakan berkas PDF, JPG, atau PNG.' : '');
                    event.target.setCustomValidity(error || '');
                    onChange({ guardian_consent: error ? null : file });
                    if (error) event.target.reportValidity();
                }}/>
            </Field>
            {value.guardian_consent && <small>Berkas dipilih: {value.guardian_consent.name}</small>}
        </section>}
        <GenderField value={value.gender} name={prefix === 'participant' ? 'gender' : `${prefix}-gender`} onChange={gender => onChange({ gender })} error={errors.gender}/>
        <AddressFields value={value} onChange={onChange} errors={errors}/>
        <Field label="Detail alamat (jalan, nomor rumah, RT/RW)" error={errors.address}><textarea autoComplete="street-address" value={value.address} maxLength={1000} required onChange={event => onChange({ address: event.target.value })}/></Field>
        <div className="form-grid">
            <Field label="Ukuran kaos" error={errors.jersey_size}><select required value={value.jersey_size} onChange={event => onChange({ jersey_size: event.target.value })}><option value="">Pilih ukuran</option>{sizes.map(size => <option key={size}>{size}</option>)}</select></Field>
            <Field label="Golongan darah" error={errors.blood_type}><select value={value.blood_type} onChange={event => onChange({ blood_type: event.target.value })}>{['Tidak tahu', 'A', 'B', 'AB', 'O'].map(type => <option key={type}>{type}</option>)}</select></Field>
        </div>
        {showSizeChart && <JerseySizeChart/>}
        <Field label="Riwayat penyakit (opsional)" error={errors.medical_history} hint="Isi kondisi kesehatan yang relevan untuk kegiatan ini bila ada."><textarea value={value.medical_history} maxLength={2000} onChange={event => onChange({ medical_history: event.target.value })}/></Field>
    </>;
}

function JerseySizeChart() {
    const sizes = [
        ["S", 64, 50, 21, 16.5],
        ["M", 66, 52, 22, 17],
        ["L", 68, 54, 23, 17.5],
        ["XL", 70, 56, 24, 18],
        ["2XL", 72, 58, 25, 18.5],
        ["3XL", 73, 60, 26, 19],
        ["4XL", 74, 62, 27, 19.5],
        ["5XL", 75, 64, 28, 20],
    ];
    return <section className="jersey-size-guide" aria-labelledby="jersey-size-title">
        <h3 id="jersey-size-title"><Ruler size={18} aria-hidden="true"/>Panduan ukuran jersey</h3>
        <div className="jersey-size-guide-body">
            <img src="/assets/jersey-size-chart-short-sleeve.webp" width="1600" height="1600" loading="lazy"
                alt="Panduan ukuran jersey lengan pendek S hingga 5XL, mencakup panjang dan lebar baju serta panjang dan lebar lengan. Rincian ukuran tersedia pada tabel pendamping."/>
            <div className="sr-only"><table>
                <caption>Panduan ukuran jersey dalam sentimeter</caption>
                <thead><tr>{["Ukuran", "Panjang baju (1)", "Lebar baju (2)", "Panjang lengan (3)", "Lebar lengan (4)"].map(label => <th key={label} scope="col">{label}</th>)}</tr></thead>
                <tbody>{sizes.map(([size, ...measurements]) => <tr key={size}><th scope="row">{size}</th>{measurements.map((value, index) => <td key={index}>{value}</td>)}</tr>)}</tbody>
            </table></div>
            <p>Ukuran dalam cm, dengan toleransi ±2 cm. Pilihan ukuran mengikuti ketersediaan pada formulir.</p>
            <a href="/assets/jersey-size-chart-short-sleeve.webp" target="_blank" rel="noopener noreferrer">Buka gambar ukuran penuh (tab baru) <ArrowRight size={16} aria-hidden="true"/></a>
        </div>
    </section>;
}

