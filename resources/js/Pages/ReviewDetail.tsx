import { useEffect, useRef, useState } from "react";
import { router, useForm } from "@inertiajs/react";
import { ArrowLeft, ClipboardCheck } from "lucide-react";
import { Field, Link, Notice, StaffLayout, wib } from "../Components/UI";

type Member = {
    id: string;
    name: string;
    role: string;
    guardian_consent_url?: string | null;
    answers: Record<string, unknown>;
    consented_at: string;
    consent_version: string;
};
type Submission = {
    id: string;
    name: string;
    status: string;
    created_at: string;
    reviewed_at: string | null;
    rejection_reason: string | null;
    members: Member[];
};
const fields = [
    ["name", "Nama lengkap"],
    ["nik", "NIK"],
    ["lane", "Jalur"],
    ["batch", "Batch"],
    ["activity", "Kategori"],
    ["institution_name", "Instansi"],
    ["gender", "Jenis kelamin"],
    ["birth_date", "Tanggal lahir"],
    ["whatsapp", "Nomor WhatsApp"],
    ["emergency_contact", "Kontak darurat"],
    ["province", "Provinsi"],
    ["regency", "Kota/Kabupaten"],
    ["district", "Kecamatan"],
    ["village", "Kelurahan/Desa"],
    ["address", "Detail alamat"],
    ["jersey_size", "Ukuran jersey"],
    ["blood_type", "Golongan darah"],
    ["medical_history", "Riwayat penyakit"],
    ["is_disabled", "Penyandang disabilitas"],
    ["has_companion", "Membawa pendamping"],
    ["name_initial_confirmed", "Konfirmasi inisial nama"],
    ["consent", "Persetujuan peserta"],
];
function display(key: string, value: unknown): string {
    if (value === null || value === undefined || value === "")
        return "Tidak diisi";
    if (typeof value === "boolean") return value ? "Ya" : "Tidak";
    if (key === "birth_date" && /^\d{4}-\d{2}-\d{2}$/.test(String(value)))
        return String(value).split("-").reverse().join("/");
    return String(value);
}
export default function ReviewDetail({
    submission,
    back_url,
    decision_url,
}: {
    submission: Submission;
    back_url: string;
    decision_url: string;
}) {
    const form = useForm({ reason: "" });
    const lock = useRef(false);
    const deciding = useRef(false);
    useEffect(
        () =>
            router.on("before", (event) => {
                const visit = event.detail.visit;
                if (
                    deciding.current &&
                    (visit.method !== "post" ||
                        visit.url.pathname !== decision_url.split("?")[0])
                )
                    return false;
            }),
        [decision_url],
    );
    const [uncertain, setUncertain] = useState(false);
    const [checking, setChecking] = useState(false);
    const blocked = form.processing || uncertain || checking;
    const decide = (decision: "valid" | "rejected") => {
        if (lock.current || blocked || submission.status !== "pending") return;
        lock.current = true;
        deciding.current = true;
        form.transform((data) => ({ ...data, decision }));
        form.post(decision_url, {
            preserveScroll: true,
            onNetworkError: () => {
                setUncertain(true);
                return false;
            },
            onHttpException: () => {
                setUncertain(true);
                return false;
            },
            onFinish: () => {
                deciding.current = false;
                lock.current = false;
            },
        });
    };
    return (
        <StaffLayout title="Detail Validasi Pendaftaran">
            {blocked ? (
                <button
                    type="button"
                    className="button button-outline button-small"
                    disabled
                >
                    <ArrowLeft size={17} aria-hidden="true" />
                    Kembali ke Daftar Validasi
                </button>
            ) : (
                <Link
                    href={back_url}
                    className="button button-outline button-small"
                    onBefore={() => !lock.current}
                >
                    <ArrowLeft size={17} aria-hidden="true" />
                    Kembali ke Daftar Validasi
                </Link>
            )}
            <section className="panel review-detail">
                <div className="panel-heading">
                    <div>
                        <span className="eyebrow">PEMERIKSAAN PENDAFTARAN</span>
                        <h2>{submission.name}</h2>
                        <p className="muted">
                            Dikirim {wib(submission.created_at)}
                        </p>
                    </div>
                    <span
                        className={`participant-validation status-${submission.status === "pending" ? "pending" : submission.status === "valid" ? "valid" : "rejected"}`}
                    >
                        {submission.status === "pending"
                            ? "Belum diproses"
                            : submission.status === "valid"
                              ? "Valid"
                              : "Ditolak"}
                    </span>
                </div>
                <div
                    className="table-wrap review-data"
                    role="region"
                    aria-label="Seluruh data pendaftaran"
                    tabIndex={0}
                >
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Data</th>
                                {submission.members.map((member) => (
                                    <th key={member.id} scope="col">
                                        {submission.members.length === 1
                                            ? "Isi"
                                            : member.role}
                                        <span className="review-member-name">
                                            {member.name}
                                        </span>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {fields
                                .filter(
                                    ([key]) =>
                                        submission.members.some(
                                            (member) => key in member.answers,
                                        ) ||
                                        ![
                                            "name_initial_confirmed",
                                            "consent",
                                        ].includes(key),
                                )
                                .map(([key, label]) => (
                                    <tr key={key}>
                                        <th scope="row">{label}</th>
                                        {submission.members.map((member) => (
                                            <td key={member.id}>
                                                {display(
                                                    key,
                                                    member.answers[key],
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            <tr>
                                <th scope="row">
                                    Surat persetujuan orang tua/wali
                                </th>
                                {submission.members.map((member) => (
                                    <td key={member.id}>
                                        {member.guardian_consent_url ? (
                                            <a
                                                className="text-link"
                                                href={
                                                    member.guardian_consent_url
                                                }
                                            >
                                                Unduh surat persetujuan
                                            </a>
                                        ) : (
                                            "Tidak dilampirkan"
                                        )}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th scope="row">Waktu persetujuan</th>
                                {submission.members.map((member) => (
                                    <td key={member.id}>
                                        {wib(member.consented_at)}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th scope="row">Versi pernyataan</th>
                                {submission.members.map((member) => (
                                    <td key={member.id}>
                                        {member.consent_version ||
                                            "Tidak diisi"}
                                    </td>
                                ))}
                            </tr>
                        </tbody>
                    </table>
                </div>
                {submission.members.length === 2 && (
                    <Notice>
                        Keputusan berlaku untuk peserta utama dan pendamping
                        sekaligus. Valid menerbitkan dua tiket; Ditolak melepas
                        dua slot.
                    </Notice>
                )}
                {form.errors &&
                    (form.errors as Record<string, string>).registration && (
                        <Notice error>
                            {
                                (form.errors as Record<string, string>)
                                    .registration
                            }
                        </Notice>
                    )}
                {uncertain && (
                    <Notice error>
                        Hasil keputusan belum dapat dipastikan. Periksa status
                        sebelum mencoba lagi.{" "}
                        <button
                            type="button"
                            className="text-link"
                            disabled={checking}
                            onClick={() => {
                                if (lock.current || checking) return;
                                lock.current = true;
                                setChecking(true);
                                router.reload({
                                    only: ["submission"],
                                    onSuccess: () => setUncertain(false),
                                    onHttpException: () => false,
                                    onNetworkError: () => false,
                                    onFinish: () => {
                                        lock.current = false;
                                        setChecking(false);
                                    },
                                });
                            }}
                        >
                            {checking ? "Memeriksa…" : "Periksa status"}
                        </button>
                    </Notice>
                )}
                {submission.status === "pending" ? (
                    <div className="review-decisions">
                        <button
                            type="button"
                            className="button"
                            disabled={blocked}
                            onClick={() => decide("valid")}
                        >
                            <ClipboardCheck size={19} aria-hidden="true" />
                            {form.processing
                                ? "Memproses…"
                                : "Valid & Terbitkan Tiket"}
                        </button>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                decide("rejected");
                            }}
                        >
                            <Field
                                label="Alasan penolakan"
                                error={form.errors.reason}
                            >
                                <textarea
                                    required
                                    maxLength={1000}
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            "reason",
                                            event.target.value,
                                        )
                                    }
                                    disabled={blocked}
                                />
                            </Field>
                            <button
                                type="submit"
                                className="button button-outline"
                                disabled={blocked}
                            >
                                Tolak Pendaftaran
                            </button>
                        </form>
                    </div>
                ) : (
                    <Notice>
                        {submission.status === "valid"
                            ? "Valid. Tiket sudah diterbitkan."
                            : `Ditolak: ${submission.rejection_reason}`}
                        {submission.reviewed_at && (
                            <span> · {wib(submission.reviewed_at)}</span>
                        )}
                    </Notice>
                )}
            </section>
        </StaffLayout>
    );
}
