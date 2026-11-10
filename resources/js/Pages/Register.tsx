import { router, useForm } from "@inertiajs/react";
import { useRef, useState } from "react";
import {
    PublicLayout,
    Field,
    Notice,
    Link,
    states,
    useServerNow,
    duration,
    wib,
    ArrowRight,
} from "../Components/UI";
import type { InvitationAccess, Option } from "../lib/registration";
import { RegistrationAccess } from "../Components/Registration";
import ParticipantFields, { emptyParticipant, type ParticipantData } from '../Components/ParticipantFields';
import RegistrationAlert from '../Components/RegistrationAlert';
import Turnstile from '../Components/Turnstile';
import InstitutionField from '../Components/InstitutionField';
import { emptyRegions, regionLevels, type AddressRegion } from '../Components/AddressFields';
import { inspectName, type NamePolicy } from '../lib/participantName';

import { Clock3, Check, LockKeyhole } from "lucide-react";
type Hold = {
    id: string;
    allocation_id: number;
    institution_id: number | null;
    institution_name: string | null;
    expires_at: string;
    nik: string;
    whatsapp: string;
    duration_minutes: number;
};
type Props = {
    name_policy: NamePolicy;
    event_date: string;
    draft?: ({ nik?: string; whatsapp?: string; name: string; name_initial_confirmed?: boolean; birth_date?: string; emergency_contact?: string; address?: string; gender?: string; jersey_size?: string; blood_type?: string; medical_history?: string; institution_name?: string } & Partial<AddressRegion>) | null;
    public_institution: { name: string } | null;
    reservation_option: Pick<Option, 'id' | 'batch' | 'activity' | 'participant_type'> | null;
    invitation?: InvitationAccess | null;
    registration_path?: string;
    completed_ticket_url?: string;
    submission_url?: string;
    options: Option[];
    institutions: { id: number; name: string }[];
    settings: { jersey_sizes: string[]; reservation_minutes: number };
    reservation: Hold | null;
    consent: string[];
    turnstile_key?: string;
    local_bypass: boolean;
    server_time: string;
};
export default function Register(p: Props) {
    const [invitationStep, setInvitationStep] = useState<'start' | 'selection' | 'details'>(p.reservation ? 'details' : 'start');
    return (
        <PublicLayout
            title={p.invitation ? "Pendaftaran Undangan" : "Pendaftaran Umum"}
        >
            <RegistrationAccess
                allow={invitationStep !== 'start' || !!p.reservation || !!p.completed_ticket_url || !!p.submission_url}
            >
                <RegistrationForm {...p} invitationStarted={invitationStep === 'details'} onInvitationStart={started => setInvitationStep(started ? 'details' : 'selection')} />
            </RegistrationAccess>
        </PublicLayout>
    );
}

function RegistrationForm(p: Props & { invitationStarted: boolean; onInvitationStart: (started: boolean) => void }) {
    const [review, setReview] = useState(false);
    const nikInput = useRef<HTMLInputElement>(null);
    const [alertMessage, setAlertMessage] = useState<string | null>(null);
    const [turnstileReset, setTurnstileReset] = useState(0);
    const now = useServerNow(p.server_time);
    const hold = p.reservation;
    const expired = !p.invitation && hold && Date.parse(hold.expires_at) <= now;
    const filling = p.invitation ? p.invitationStarted : !!hold;
    const initial = useForm({
        nik: hold?.nik || p.draft?.nik || "",
        whatsapp: hold?.whatsapp || p.draft?.whatsapp || "",
        allocation_id: String(hold?.allocation_id || ""),
        institution_id: String(hold?.institution_id || p.invitation?.institution_id || ""),
        institution_name: hold?.institution_name || p.invitation?.institution_name || "",
        turnstile_token: "",
    });
    const f = useForm({
        ...Object.fromEntries(Object.entries(emptyRegions).map(([key, value]) => [key, p.draft?.[key as keyof AddressRegion] || value])) as AddressRegion,
        gender: p.draft?.gender || "",
        name: p.draft?.name || "",
        name_initial_confirmed: false,
        birth_date: p.draft?.birth_date || "",
        guardian_consent: null as File | null,
        emergency_contact: p.draft?.emergency_contact || "",
        address: p.draft?.address || "",
        jersey_size: p.draft?.jersey_size || "",
        blood_type: p.draft?.blood_type || "Tidak tahu",
        medical_history: p.draft?.medical_history || "",
        consent: false,
        is_disabled: false,
        has_companion: false,
        companion: { ...emptyParticipant, nik: '', whatsapp: '', consent: false },
    });
    const option = (!p.invitation && hold && p.reservation_option) || p.options.find(o => o.id === Number(initial.data.allocation_id)) || p.reservation_option;
    const institutionName = p.invitation ? (p.invitation.institution_name || initial.data.institution_name) : (hold?.institution_name || 'Umum/Perorangan');
    const errors =
        (f.errors as Record<string, string>).registration ||
        (initial.errors as Record<string, string>).registration;
    const answersFor = (person: ParticipantData, nik: string, whatsapp: string) => [
        ["Nama yang akan tercetak pada tiket dan poster (tanpa gelar)", person.name],
        ["Instansi", institutionName],
        ["NIK", nik],
        ["WhatsApp", whatsapp],
        ["Tanggal lahir", person.birth_date],
        ...(person.guardian_consent ? [["Surat persetujuan orang tua/wali", person.guardian_consent.name]] : []),
        ["Jenis kelamin", person.gender],
        ["Kontak darurat", person.emergency_contact],
        ["Alamat", person.address],
        ...regionLevels.map(level => [level.label, f.data[level.field]]),
        ["Jenis peserta", option?.participant_type || ""],
        ["Aktivitas", option?.activity || ""],
        ["Batch", option?.batch || ""],
        ["Ukuran kaos", person.jersey_size],
        ["Golongan darah", person.blood_type],
        ["Riwayat penyakit", person.medical_history || "Tidak diisi"],
    ];
    const answers = answersFor(f.data, p.invitation ? initial.data.nik : hold?.nik || initial.data.nik, p.invitation ? initial.data.whatsapp : hold?.whatsapp || initial.data.whatsapp);
    const companionErrors = Object.fromEntries(Object.entries(f.errors).filter(([key]) => key.startsWith('companion.')).map(([key, value]) => [key.slice(10), value]));
    const required = () => {
        const form = document.getElementById(
            "participant-form",
        ) as HTMLFormElement;
        return form.reportValidity();
    };
    const protection = (
        p.local_bypass ? (
            <Notice>Mode development: pemeriksaan Turnstile dilewati. Data uji saja.</Notice>
        ) : p.turnstile_key ? (
            <Turnstile siteKey={p.turnstile_key} reset={turnstileReset} onToken={token => initial.setData('turnstile_token', token)}/>
        ) : (
            <Notice>
                Pendaftaran belum siap: perlindungan
                formulir perlu dikonfigurasi panitia.
            </Notice>
        )
    );
    return (
        <>
            {alertMessage && <RegistrationAlert message={alertMessage} onClose={() => {
                setAlertMessage(null);
                if (initial.errors.nik) nikInput.current?.focus();
                else if (f.errors['companion.nik']) document.getElementById('companion-nik')?.focus();
            }}/>} 
            <div className="page-banner">
                <div className="container">
                    <div className="eyebrow">
                        SATU LANGKAH MENUJU GARIS START
                    </div>
                    <h1>{p.invitation ? "PENDAFTARAN UNDANGAN" : "PENDAFTARAN UMUM"}</h1>
                    <p>
                        Seluruh tiket gratis. Siapkan datamu dan pilih jadwal
                        yang tersedia.
                    </p>
                </div>
            </div>
            {!p.invitation && hold && <aside className="reservation-clock" aria-label="Batas waktu pengisian pendaftaran">
                <div className="container">
                    <div className={`hold-timer ${expired ? "expired" : ""}`}>
                        <span className="hold-timer-icon"><Clock3 size={22} aria-hidden="true"/></span>
                        <div className="hold-timer-copy">
                            <strong aria-live="polite">{expired ? "Waktu reservasi berakhir" : "Sisa waktu pengisian"}</strong>
                            <small>Batas {wib(hold.expires_at)} · Jam server</small>
                        </div>
                        <strong className="hold-timer-value" role="timer" aria-live="off" aria-label="Sisa waktu pengisian">{duration(Date.parse(hold.expires_at) - now)}</strong>
                    </div>
                </div>
            </aside>}
            <div className="container registration-layout">
                <div className="registration-main">
                    {p.invitation?.message && (
                        <Notice>
                            {p.invitation.message} Jadwal batch dan masa berlaku tautan tetap berlaku.
                        </Notice>
                    )}
                    <div className="form-progress">
                        {[
                            p.invitation ? "Pilih kategori" : "Pilih slot",
                            "Lengkapi data",
                            "Periksa & setujui",
                        ].map((s, i) => (
                            <span
                                className={
                                    (!filling ? 0 : review ? 2 : 1) >= i
                                        ? "active"
                                        : ""
                                }
                                key={s}
                            >
                                <b>
                                    {(!filling ? 0 : review ? 2 : 1) > i ? (
                                        <Check size={15} />
                                    ) : (
                                        i + 1
                                    )}
                                </b>
                                {s}
                            </span>
                        ))}
                    </div>
                    {errors && <Notice error>{errors}</Notice>}
                    {p.submission_url && <Notice>Pendaftaran dari sesi ini sudah dikirim. <Link href={p.submission_url} className="text-link">Lihat hasil pendaftaran →</Link></Notice>}
                    {p.completed_ticket_url && (
                        <Notice>
                            Tiket dari sesi ini sudah terbit.{" "}
                            <Link
                                href={p.completed_ticket_url}
                                className="text-link"
                            >
                                Buka Kembali Tiket →
                            </Link>
                        </Notice>
                    )}
                    {!filling ? (
                        <>
                            <h2>Pilih langkahmu.</h2>
                            {!p.options.length && (
                                <Notice>
                                    Jadwal pendaftaran belum diumumkan. Silakan
                                    kembali setelah panitia membuka batch.
                                </Notice>
                            )}
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    if (p.invitation) {
                                        initial.clearErrors();
                                        f.clearErrors();
                                        p.onInvitationStart(true);
                                        return;
                                    }
                                    initial.transform(({ institution_name, ...data }) => p.invitation ? { ...data, institution_name } : data);
                                    initial.post(
                                        p.invitation
                                            ? "/reservasi-undangan"
                                            : "/reservasi",
                                        {
                                            preserveScroll: true,
                                            onError: (errors) => {
                                                setAlertMessage(errors.nik || Object.values(errors)[0] || 'Periksa kembali data pendaftaran Anda.');
                                            },
                                            onFinish: () => {
                                                initial.setData(
                                                    "turnstile_token",
                                                    "",
                                                );
                                                setTurnstileReset((v) => v + 1);
                                            },
                                        },
                                    );
                                }}
                            >
                                <Field
                                    label={p.invitation ? "Batch & kategori" : "Batch pendaftaran 5K"}
                                    error={initial.errors.allocation_id}
                                >
                                    <select
                                        value={initial.data.allocation_id}
                                        onChange={(e) =>
                                            initial.setData(
                                                "allocation_id",
                                                e.target.value,
                                            )
                                        }
                                        required
                                    >
                                        <option value="">
                                            {p.invitation ? "Pilih kategori yang tersedia" : "Pilih batch 5K yang tersedia"}
                                        </option>
                                        {p.options.map((o) => (
                                            <option
                                                value={o.id}
                                                disabled={o.state !== "open"}
                                                key={o.id}
                                            >
                                                {o.batch} · {o.participant_type}{" "}
                                                · {o.activity} —{" "}
                                                {states[o.state]}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                {p.options.map((o) => (
                                    <div className="batch-info" key={o.id}>
                                        <span>
                                            <strong>
                                                {o.batch} · {o.activity}
                                            </strong>
                                            <small>{o.participant_type}</small>
                                        </span>
                                        <span
                                            className={`badge ${o.state === "open" ? "badge-green" : ""}`}
                                        >
                                            {states[o.state]}
                                        </span>
                                        {o.state === "scheduled" && (
                                            <small>
                                                Buka {wib(o.opens_at)}
                                            </small>
                                        )}
                                        {o.state === "held" && (
                                            <small>
                                                Slot dapat kembali tersedia.
                                            </small>
                                        )}
                                    </div>
                                ))}
                                {p.invitation && (
                                p.invitation.institution_name ? <Field label="Instansi" hint="Instansi ditentukan panitia untuk Undangan ini."><input readOnly value={p.invitation.institution_name}/></Field> :
                                <InstitutionField value={initial.data.institution_id} name={initial.data.institution_name} error={initial.errors.institution_id}
                                    onChange={option => { initial.setData(data => ({ ...data, institution_id: option?.id || '', institution_name: option?.name || '' })); initial.clearErrors('institution_id'); }}/>
                                )}
                                <Field label="NIK (16 digit)" error={initial.errors.nik} hint="Pemeriksaan format bukan verifikasi identitas resmi.">
                                    <input ref={nikInput} value={initial.data.nik} inputMode="numeric" pattern="[0-9]{16}" maxLength={16} required readOnly={!!p.draft?.nik} aria-invalid={!!initial.errors.nik} onChange={e => { initial.setData('nik', e.target.value); initial.clearErrors('nik'); }}/>
                                </Field>
                                <Field label="Nomor HP / WhatsApp aktif" error={initial.errors.whatsapp}>
                                    <input value={initial.data.whatsapp} type="tel" pattern="[+]?[0-9]{9,15}" maxLength={16} required placeholder="08… atau +62…" onChange={e => initial.setData('whatsapp', e.target.value)}/>
                                </Field>
                                {!p.invitation && protection}
                                <button
                                    className="button"
                                    disabled={
                                        initial.processing ||
                                        !p.options.some(
                                            (o) => o.state === "open",
                                        ) ||
                                        (!p.invitation && !p.local_bypass &&
                                            !initial.data.turnstile_token)
                                    }
                                >
                                    {initial.processing
                                        ? "Menyimpan slot…"
                                        : p.invitation ? "Lanjutkan Isi Data" : "Reservasi Slot Gratis"}
                                    <ArrowRight size={18} />
                                </button>
                            </form>
                        </>
                    ) : (
                        <>
                            {expired && (
                                <Notice error>
                                    Data belum menjadi tiket. Batalkan reservasi
                                    lama lalu pilih slot yang tersedia kembali.
                                </Notice>
                            )}
                            <div className="selection-summary">
                                <strong>
                                    {option?.activity || "Aktivitas terpilih"}
                                </strong>
                                <span>
                                    {option?.batch} · {option?.participant_type}
                                </span>
                                <span>{institutionName}</span>
                                <small>
                                    {p.invitation ? "Belum mengambil kuota. Kuota diperiksa saat pendaftaran dikirim." : "Instansi dan kategori dikunci selama reservasi ini."}
                                </small>
                            </div>
                            <form
                                id="participant-form"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    const name = inspectName(f.data.name, p.name_policy);
                                    if (name.titles || (name.initial && !f.data.name_initial_confirmed)) {
                                        const field = name.titles ? 'name' : 'name_initial_confirmed';
                                        f.setError(field, name.titles ? p.name_policy.title_message : p.name_policy.initial_message);
                                        document.getElementById(name.titles ? 'participant-name' : 'participant-name-initial')?.focus();
                                        return;
                                    }
                                    if (p.invitation && f.data.has_companion) {
                                        if (f.data.companion.nik === initial.data.nik) { f.setError('companion.nik', 'NIK pendamping harus berbeda dari peserta utama.'); setReview(false); return; }
                                        const companionName = inspectName(f.data.companion.name, p.name_policy);
                                        if (companionName.titles || (companionName.initial && !f.data.companion.name_initial_confirmed)) {
                                            f.setError(companionName.titles ? 'companion.name' : 'companion.name_initial_confirmed', companionName.titles ? p.name_policy.title_message : p.name_policy.initial_message);
                                            setReview(false); return;
                                        }
                                        const missing = regionLevels.find(level => !f.data.companion[`${level.field}_id`]);
                                        if (missing) { f.setError(`companion.${missing.field}_id`, `Pilih ${missing.label.toLowerCase()} pendamping.`); setReview(false); return; }
                                    }
                                    if (!review) {
                                        const missing = regionLevels.find(level => !f.data[`${level.field}_id`]);
                                        if (missing) { f.setError(`${missing.field}_id`, `Pilih ${missing.label.toLowerCase()} terlebih dahulu.`); return; }
                                        if (required()) setReview(true);
                                    } else {
                                        f.transform(({ has_companion, is_disabled, companion, ...data }) => p.invitation ? { ...data, ...initial.data, has_companion, is_disabled, ...(has_companion ? { companion } : {}) } : data);
                                        f.post(p.invitation ? '/reservasi-undangan' : `/reservasi/${hold!.id}/konfirmasi`, {
                                            preserveScroll: true,
                                            onError: errors => {
                                                setReview(false);
                                                if (p.invitation) {
                                                    for (const key of ['nik', 'whatsapp', 'allocation_id', 'institution_id'] as const) {
                                                        if (errors[key]) { initial.setError(key, errors[key]); p.onInvitationStart(false); }
                                                    }
                                                    setAlertMessage(errors.nik || Object.values(errors)[0] || 'Pendaftaran belum dapat dikirim. Isian Anda tetap tersedia.');
                                                }
                                            },
                                            onFinish: () => {
                                                if (p.invitation) { initial.setData('turnstile_token', ''); setTurnstileReset(v => v + 1); }
                                            },
                                        });
                                    }
                                }}
                            >
                                {!review ? (
                                    <>
                                        <h2>Lengkapi data peserta.</h2>
                                        {p.draft?.name && <p className="muted">Nama dari panitia bisa Anda ubah. Gunakan nama lengkap tanpa gelar.</p>}
                                        <ParticipantFields eventDate={p.event_date} value={f.data} policy={p.name_policy} sizes={p.settings.jersey_sizes} errors={f.errors} onChange={change => { f.setData(data => ({ ...data, ...change })); f.clearErrors(); }}/>
                                        {p.invitation && <>
                                            <h3>Disabilitas & Pendamping</h3>
                                            <label className="checkbox-label">
                                                <input
                                                    id="participant-disability"
                                                    type="checkbox"
                                                    checked={f.data.is_disabled}
                                                    onChange={event => {
                                                        const checked = event.target.checked;
                                                        f.setData(data => ({
                                                            ...data,
                                                            is_disabled: checked,
                                                            ...(!checked ? {
                                                                has_companion: false,
                                                                companion: { ...emptyParticipant, nik: '', whatsapp: '', consent: false },
                                                            } : {}),
                                                        }));
                                                        f.clearErrors();
                                                    }}
                                                />
                                                Saya penyandang disabilitas
                                            </label>
                                            {f.data.is_disabled && <>
                                                <label className="checkbox-label">
                                                    <input
                                                        id="participant-companion"
                                                        type="checkbox"
                                                        checked={f.data.has_companion}
                                                        aria-invalid={!!f.errors.has_companion}
                                                        aria-describedby={f.errors.has_companion ? 'companion-option-error' : undefined}
                                                        onChange={event => { f.setData('has_companion', event.target.checked); f.setData('companion.consent', false); f.clearErrors(); }}
                                                    />
                                                    Saya membawa satu pendamping
                                                </label>
                                                <small>Pendamping opsional. Jika diperlukan, pendamping mengikuti batch, kategori, dan instansi yang sama. Pendaftaran berdua membutuhkan dua slot.</small>
                                            </>}
                                            {f.errors.has_companion && <small id="companion-option-error" className="field-error" role="alert">{f.errors.has_companion}</small>}
                                            {f.data.is_disabled && f.data.has_companion && <fieldset className="companion-form"><legend>Data Pendamping</legend>
                                                <Field label="NIK pendamping (16 digit)" error={companionErrors.nik}><input id="companion-nik" inputMode="numeric" pattern="[0-9]{16}" maxLength={16} required value={f.data.companion.nik} onChange={event => { f.setData('companion.nik', event.target.value); f.clearErrors('companion.nik'); }}/></Field>
                                                <Field label="Nomor HP / WhatsApp pendamping" error={companionErrors.whatsapp}><input type="tel" pattern="[+]?[0-9]{9,15}" maxLength={16} required value={f.data.companion.whatsapp} onChange={event => f.setData('companion.whatsapp', event.target.value)}/></Field>
                                                <ParticipantFields eventDate={p.event_date} prefix="companion" value={f.data.companion} policy={p.name_policy} sizes={p.settings.jersey_sizes} errors={companionErrors} showSizeChart={false} onChange={change => { f.setData('companion', { ...f.data.companion, ...change }); f.clearErrors(); }}/>
                                            </fieldset>}
                                        </>}
                                        <button
                                            className="button"
                                            disabled={!!expired}
                                        >
                                            Periksa Ringkasan{" "}
                                            <ArrowRight size={18} />
                                        </button>
                                    </>
                                ) : (
                                    <>
                                        <h2>Periksa sebelum melangkah.</h2>
                                        <dl className="answer-list">
                                            {answers.map(([k, v]) => (
                                                <div key={k}>
                                                    <dt>{k}</dt>
                                                    <dd>{v}</dd>
                                                </div>
                                            ))}
                                        </dl>
                                        {p.invitation && <p>Penyandang disabilitas: <strong>{f.data.is_disabled ? 'Ya' : 'Tidak'}</strong>. {f.data.has_companion ? 'Peserta utama + satu pendamping · membutuhkan dua slot.' : 'Tanpa pendamping.'}</p>}
                                        {p.invitation && f.data.has_companion && <><h3>Ringkasan Pendamping</h3><dl className="answer-list">{answersFor(f.data.companion, f.data.companion.nik, f.data.companion.whatsapp).map(([key, value]) => <div key={key}><dt>{key}</dt><dd>{value}</dd></div>)}</dl></>}
                                        <h3>Pernyataan peserta</h3>
                                        <ul className="consent-list">
                                            {p.consent.map((text) => (
                                                <li key={text}>{text}</li>
                                            ))}
                                        </ul>
                                        <label className="checkbox-label">
                                            <input
                                                type="checkbox"
                                                checked={f.data.consent}
                                                onChange={(e) =>
                                                    f.setData(
                                                        "consent",
                                                        e.target.checked,
                                                    )
                                                }
                                                required
                                            />
                                            <span>
                                                Demikian pernyataan ini saya
                                                buat dengan sebenar-benarnya
                                                untuk digunakan sebagaimana
                                                mestinya.
                                            </span>
                                        </label>
                                        {f.errors.consent && (
                                            <Notice error>
                                                {f.errors.consent}
                                            </Notice>
                                        )}
                                        {p.invitation && f.data.has_companion && <div className="field"><span>Persetujuan pendamping</span><label className="checkbox-label"><input id="companion-consent" type="checkbox" required checked={f.data.companion.consent} aria-invalid={!!companionErrors.consent} aria-describedby={companionErrors.consent ? 'companion-consent-error' : undefined} onChange={event => { f.setData('companion.consent', event.target.checked); f.clearErrors('companion.consent'); }}/>Pendamping telah memeriksa datanya dan menyetujui seluruh pernyataan peserta di atas.</label>{companionErrors.consent && <small id="companion-consent-error" className="field-error" role="alert">{companionErrors.consent}</small>}</div>}
                                        {p.invitation && protection}
                                        <div className="button-row">
                                            <button
                                                type="button"
                                                className="button button-outline"
                                                disabled={f.processing}
                                                onClick={() => setReview(false)}
                                            >
                                                Kembali Ubah Data
                                            </button>
                                            <button
                                                className="button"
                                                disabled={
                                                    f.processing ||
                                                    !!expired ||
                                                    !f.data.consent || (f.data.has_companion && !f.data.companion.consent) ||
                                                    (!!p.invitation && !p.local_bypass && !initial.data.turnstile_token)
                                                }
                                            >
                                                {f.processing
                                                    ? (f.progress ? `Mengunggah ${f.progress.percentage ?? 0}%…` : "Mengirim pendaftaran…")
                                                    : "Kirim Pendaftaran"}
                                            </button>
                                        </div>
                                    </>
                                )}
                            </form>
                            {p.invitation ? <button type="button" className="text-link" disabled={f.processing} onClick={() => { p.onInvitationStart(false); setReview(false); }}>Ubah Kategori atau Identitas</button> : (
                            <button
                                type="button"
                                className="cancel-link"
                                disabled={f.processing}
                                onClick={() => {
                                    if (
                                        confirm(
                                            "Batalkan reservasi ini? Slot akan dilepas.",
                                        )
                                    )
                                        router.delete(`/reservasi/${hold!.id}`, {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                setReview(false);
                                                f.reset();
                                            },
                                        });
                                }}
                            >
                                Batalkan reservasi
                            </button>
                            )}
                        </>
                    )}
                </div>
                <aside className="registration-aside">
                    <img
                        src="/assets/logo-stacked.webp"
                        alt="HAKORDIA BEDAS RUN 2026"
                    />
                    <h3>Langkahmu berarti.</h3>
                    <p>
                        12 Desember 2026
                        <br />
                        05.00 WIB · Dome Bale Rame
                    </p>
                    <hr />
                    <div className="eyebrow">CATAT SEBELUM DAFTAR</div>
                    <p>
                        Satu NIK untuk satu tiket. Pendamping menggunakan tiket
                        dan NIK sendiri.
                    </p>
                    <p>
                        {p.invitation ? "Pengisian tanpa batas durasi. Jadwal batch dan masa berlaku tautan tetap berlaku. Kuota diperiksa saat dikirim." : `Reservasi awal ${p.settings.reservation_minutes} menit.`}{" "}
                        Tiket terbit setelah data dinyatakan valid oleh admin. Cek hasil menggunakan NIK pada halaman Cek Tiket.
                    </p>
                    <div className="privacy">
                        <LockKeyhole size={20} />
                        <p>
                            Data digunakan untuk administrasi peserta,
                            penerbitan tiket dan BIB, race pack, serta poster
                            photo booth. NIK, kontak, alamat, tanggal lahir, dan
                            informasi kesehatan disimpan terenkripsi. Akses
                            dibatasi sesuai tugas panitia. Turnstile memproses
                            pemeriksaan keamanan saat diaktifkan.
                        </p>
                    </div>
                    <Link href="/#faq">Baca pertanyaan umum →</Link>
                </aside>
            </div>
        </>
    );
}
