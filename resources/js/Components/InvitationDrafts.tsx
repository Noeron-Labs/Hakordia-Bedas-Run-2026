import { router, useForm, usePage } from "@inertiajs/react";
import { useState } from "react";
import { api, Field, Notice, wib } from "./UI";
import InstitutionField from "./InstitutionField";
import ParticipantNameField from "./ParticipantNameField";
import type { NamePolicy } from "../lib/participantName";

export type InvitationDraft = {
    id: number;
    name: string;
    batch_id: number;
    allocation_id: number | null;
    pending: number;
    rejected: boolean;
    institution_name: string;
    institution_id: number | null;
    active: boolean;
    expired: boolean;
    expires_at: string;
    bib: string | null;
    used: boolean;
    issued: number;
    held: number;
};
const empty = {
    batch_id: "",
    name: "",
    name_initial_confirmed: false,
    institution_id: "",
    institution_name: "",
    number: "",
};
export default function InvitationDrafts({
    drafts,
    batches,
    policy,
    prefix,
}: {
    drafts: InvitationDraft[];
    batches: { id: number; name: string }[];
    policy: NamePolicy;
    prefix: string;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const f = useForm(empty);
    const [editing, setEditing] = useState<number | "new" | null>(null);
    const [link, setLink] = useState("");
    const [message, setMessage] = useState("");
    const [busy, setBusy] = useState(false);
    const load = async (draft: InvitationDraft) => {
        setBusy(true);
        setMessage("");
        try {
            const result = await api<{
                data: Partial<typeof empty>;
                number: number | null;
            }>(`/admin/undangan-peserta/${draft.id}`);
            f.clearErrors();
            f.setData({
                ...empty,
                ...Object.fromEntries(
                    Object.entries(result.data).map(([k, v]) => [k, v ?? ""]),
                ),
                batch_id: String(draft.batch_id),
                institution_id: String(
                    result.data.institution_id || draft.institution_id || "",
                ),
                number: result.number ? String(result.number) : "",
            });
            setEditing(draft.id);
        } catch (error) {
            setMessage(
                error instanceof Error ? error.message : "Draf gagal dimuat.",
            );
        } finally {
            setBusy(false);
        }
    };
    const copy = async (id: number) => {
        setBusy(true);
        setMessage("");
        setLink("");
        try {
            const result = await api<{ url: string }>(
                `/admin/undangan/${id}/tautan`,
            );
            setLink(result.url);
            try {
                await navigator.clipboard.writeText(result.url);
                setMessage("Tautan pribadi disalin.");
            } catch {
                setMessage("Pilih tautan dan salin secara manual.");
            }
        } catch (error) {
            setMessage(
                error instanceof Error
                    ? error.message
                    : "Tautan gagal diambil.",
            );
        } finally {
            setBusy(false);
        }
    };
    return (
        <>
            {message && <Notice>{message}</Notice>}
            {!editing && errors.registration && (
                <Notice error>{errors.registration}</Notice>
            )}
            {link && (
                <Field label="Tautan pemeriksaan pribadi — bagikan hanya kepada peserta terkait">
                    <input
                        readOnly
                        value={link}
                        onFocus={(e) => e.target.select()}
                    />
                </Field>
            )}
            <section className="panel">
                <div className="panel-heading">
                    <h2>Draf peserta & BIB khusus</h2>
                    <button
                        className="button button-small"
                        disabled={busy}
                        onClick={() => {
                            f.reset();
                            f.clearErrors();
                            setEditing("new");
                        }}
                    >
                        Tambah Peserta Undangan
                    </button>
                </div>
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Nama / instansi</th>
                                <th>Nomor BIB dipesan</th>
                                <th>Status</th>
                                <th>Berlaku sampai</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {drafts.map((d) => (
                                <tr key={d.id}>
                                    <td>
                                        {d.name}
                                        <small>{d.institution_name}</small>
                                    </td>
                                    <td>
                                        {d.bib ||
                                            "Otomatis saat pendaftaran dikirim"}
                                    </td>
                                    <td>
                                        {d.issued
                                            ? "Terdaftar"
                                            : d.rejected
                                              ? "Ditolak"
                                              : d.pending
                                                ? "Menunggu validasi"
                                                : d.held
                                                  ? "Reservasi aktif"
                                                  : !d.active
                                                    ? "Dibatalkan"
                                                    : d.expired ||
                                                        Date.parse(
                                                            d.expires_at,
                                                        ) <= Date.now()
                                                      ? "Batch berakhir / ditutup"
                                                      : "Menunggu konfirmasi"}
                                    </td>
                                    <td>{wib(d.expires_at)}</td>
                                    <td>
                                        <div className="row-actions">
                                            {!d.issued &&
                                                !d.held &&
                                                !d.pending &&
                                                !d.rejected && (
                                                    <button
                                                        disabled={busy}
                                                        onClick={() => load(d)}
                                                    >
                                                        Ubah
                                                    </button>
                                                )}
                                            {d.active &&
                                                !d.issued &&
                                                !d.held &&
                                                !d.pending && (
                                                    <button
                                                        disabled={busy}
                                                        onClick={() =>
                                                            copy(d.id)
                                                        }
                                                    >
                                                        Salin Tautan
                                                    </button>
                                                )}
                                            {d.active &&
                                                !d.issued &&
                                                !d.held && (
                                                    <button
                                                        disabled={busy}
                                                        onClick={() => {
                                                            if (
                                                                confirm(
                                                                    "Nonaktifkan draf dan lepas pesanan BIB yang belum terbit?",
                                                                )
                                                            )
                                                                router.post(
                                                                    `/admin/undangan-peserta/${d.id}/batalkan`,
                                                                );
                                                        }}
                                                    >
                                                        Batalkan Draf
                                                    </button>
                                                )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!drafts.length && (
                        <p className="empty">
                            Belum ada draf peserta Undangan.
                        </p>
                    )}
                </div>
            </section>
            {editing && (
                <section className="panel" aria-labelledby="draft-title">
                    <div className="panel-heading">
                        <h2 id="draft-title">
                            {editing === "new" ? "Tambah" : "Ubah"} peserta
                            Undangan
                        </h2>
                        <button type="button" onClick={() => setEditing(null)}>
                            Tutup formulir
                        </button>
                    </div>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            f.submit(
                                editing === "new" ? "post" : "put",
                                `/admin/undangan-peserta${editing === "new" ? "" : `/${editing}`}`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setEditing(null),
                                },
                            );
                        }}
                    >
                        <fieldset disabled={f.processing}>
                            {(f.errors as Record<string, string>)
                                .registration && (
                                <Notice error>
                                    {
                                        (f.errors as Record<string, string>)
                                            .registration
                                    }
                                </Notice>
                            )}
                            <Field
                                label="Batch Undangan"
                                error={f.errors.batch_id}
                            >
                                <select
                                    value={f.data.batch_id}
                                    required
                                    onChange={(e) =>
                                        f.setData("batch_id", e.target.value)
                                    }
                                >
                                    <option value="">
                                        Pilih batch Undangan
                                    </option>
                                    {batches.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <ParticipantNameField
                                value={f.data.name}
                                confirmed={f.data.name_initial_confirmed}
                                policy={policy}
                                error={f.errors.name}
                                confirmationError={
                                    f.errors.name_initial_confirmed
                                }
                                onChange={(name) => {
                                    f.setData("name", name);
                                    f.setData("name_initial_confirmed", false);
                                }}
                                onConfirm={(value) =>
                                    f.setData("name_initial_confirmed", value)
                                }
                            />
                            <div className="form-grid">
                                {f.data.institution_name &&
                                    !f.data.institution_id && (
                                        <small>
                                            Instansi lama:{" "}
                                            {f.data.institution_name}. Pilih
                                            dari master untuk menggantinya.
                                        </small>
                                    )}
                                <InstitutionField
                                    value={f.data.institution_id}
                                    name={f.data.institution_name}
                                    error={f.errors.institution_id}
                                    required={
                                        !f.data.institution_name ||
                                        !!f.data.institution_id
                                    }
                                    onChange={(option) =>
                                        f.setData((data) => ({
                                            ...data,
                                            institution_id: option?.id || "",
                                            institution_name:
                                                option?.name || "",
                                        }))
                                    }
                                />
                                <Field
                                    label="Nomor urut BIB khusus (opsional)"
                                    error={f.errors.number}
                                    hint={
                                        f.data.number
                                            ? `Contoh Undangan: ${prefix}${f.data.number.padStart(4, "0")} · Prefix akhir mengikuti data peserta.`
                                            : "Kosongkan untuk penomoran otomatis. Nomor 1 menjadi 0001."
                                    }
                                >
                                    <input
                                        type="number"
                                        min={1}
                                        max={9999}
                                        value={f.data.number}
                                        onChange={(e) =>
                                            f.setData("number", e.target.value)
                                        }
                                    />
                                </Field>
                            </div>
                            <p className="muted">
                                Kategori dipilih peserta. Tautan berlaku sampai
                                batch ditutup.
                            </p>
                            <button className="button" disabled={f.processing}>
                                {f.processing
                                    ? "Menyimpan…"
                                    : "Simpan Draf & Pesanan BIB"}
                            </button>
                        </fieldset>
                    </form>
                </section>
            )}
        </>
    );
}
