import { router, useForm, usePage } from "@inertiajs/react";
import { useEffect, useState } from "react";
import InstitutionField from "./InstitutionField";
import { Copy, Link2, Pencil, Plus, X } from "lucide-react";
import { api, Field, Notice, wib } from "./UI";

export type InvitationRow = {
    id: number;
    name: string;
    batch_id: number;
    institution_id: number | null;
    institution_name: string | null;
    max_uses: number;
    expires_at: string;
    active: boolean;
    expired: boolean;
    used: boolean;
    issued: number;
    held: number;
    pending: number;
    available: number;
    can_copy_link: boolean;
};
type Choice = { id: number; name?: string };
const empty = {
    name: "",
    batch_id: "",
    institution_id: "",
    institution_name: "",
    max_uses: 1,
    expires_at: "",
    active: true,
};

export default function Invitations({
    invitations,
    batches,
    institutions,
}: {
    invitations: InvitationRow[];
    batches: Choice[];
    institutions: Choice[];
}) {
    const { flash, errors } = usePage<{
        flash: { invitation_url?: string | null };
        errors: Record<string, string>;
    }>().props;
    const [editing, setEditing] = useState<InvitationRow | "new" | null>(null);
    const [secret, setSecret] = useState(flash.invitation_url || "");
    const [copied, setCopied] = useState("");
    const [copying, setCopying] = useState<number | null>(null);
    const [copyError, setCopyError] = useState("");
    const f = useForm(empty);
    const registrationError = (f.errors as Record<string, string>).registration;
    useEffect(() => {
        if (flash.invitation_url) {
            setSecret(flash.invitation_url);
            setCopied("");
        }
    }, [flash.invitation_url]);
    const open = (row?: InvitationRow) => {
        f.clearErrors();
        f.setData(
            row
                ? {
                      name: row.name,
                      batch_id: String(row.batch_id),
                      institution_id: String(row.institution_id || ""),
                      institution_name: row.institution_name || "",
                      max_uses: row.max_uses,
                      expires_at: new Date(
                          Date.parse(row.expires_at) + 7 * 3600000,
                      )
                          .toISOString()
                          .slice(0, 16),
                      active: row.active,
                  }
                : { ...empty },
        );
        setEditing(row || "new");
    };
    const used = editing && editing !== "new" && editing.used;
    const name = (choices: Choice[], id: number | null) =>
        choices.find((item) => item.id === id)?.name || "Semua instansi aktif";
    const copy = async (url: string) => {
        try {
            await navigator.clipboard.writeText(url);
            setCopied("Tautan disalin.");
        } catch {
            setCopied("Pilih tautan dan salin secara manual.");
        }
    };
    const copyLink = async (row: InvitationRow) => {
        setCopying(row.id);
        setCopyError("");
        setCopied("");
        setSecret("");
        try {
            const { url } = await api<{ url: string }>(
                `/admin/undangan/${row.id}/tautan`,
            );
            setSecret(url);
            await copy(url);
        } catch (error) {
            setCopyError(
                error instanceof Error
                    ? error.message
                    : "Tautan belum dapat diambil. Coba lagi.",
            );
        } finally {
            setCopying(null);
        }
    };

    return (
        <>
            {secret && (
                <section
                    className="panel invitation-secret"
                    aria-label="Tautan Undangan"
                >
                    <h2>Tautan Undangan siap dibagikan</h2>
                    <p>
                        Tautan ini bersifat rahasia. Anda dapat menyalinnya
                        kembali melalui tombol Salin Tautan pada daftar
                        Undangan, termasuk setelah memuat ulang halaman.
                    </p>
                    <Field label="Tautan Undangan">
                        <input
                            readOnly
                            value={secret}
                            onFocus={(event) => event.target.select()}
                        />
                    </Field>
                    <button
                        type="button"
                        className="button button-small"
                        onClick={() => copy(secret)}
                    >
                        <Copy size={17} /> Salin Tautan
                    </button>
                    {copied && <p role="status">{copied}</p>}
                </section>
            )}
            {copyError && <Notice error>{copyError}</Notice>}
            {!editing && errors.registration && (
                <Notice error>{errors.registration}</Notice>
            )}
            <section className="panel">
                <div className="panel-heading">
                    <h2>Daftar Undangan</h2>
                    <button
                        type="button"
                        className="button button-small"
                        onClick={() => open()}
                    >
                        <Plus size={17} /> Tambah Undangan
                    </button>
                </div>
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Undangan / tujuan</th>
                                <th>Masa berlaku</th>
                                <th>Batas</th>
                                <th>Terbit</th>
                                <th>Ditahan / menunggu validasi</th>
                                <th>Sisa batas</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {invitations.map((row) => (
                                <tr key={row.id}>
                                    <td>
                                        <strong>{row.name}</strong>
                                        <small>
                                            {name(batches, row.batch_id)}
                                        </small>
                                        <small>
                                            {row.institution_name ||
                                                (row.institution_id
                                                    ? name(
                                                          institutions,
                                                          row.institution_id,
                                                      )
                                                    : "Instansi diisi peserta")}
                                        </small>
                                    </td>
                                    <td>{wib(row.expires_at)}</td>
                                    <td>{row.max_uses}</td>
                                    <td>{row.issued}</td>
                                    <td>{row.held} aktif · {row.pending} menunggu validasi</td>
                                    <td>{row.available}</td>
                                    <td>
                                        <span
                                            className={`badge ${row.active && !row.expired ? "badge-green" : ""}`}
                                        >
                                            {!row.active
                                                ? "Nonaktif"
                                                : row.expired
                                                  ? "Kedaluwarsa"
                                                  : "Aktif"}
                                        </span>
                                    </td>
                                    <td>
                                        <div className="row-actions">
                                            <button
                                                type="button"
                                                aria-label={`Ubah ${row.name}`}
                                                onClick={() => open(row)}
                                            >
                                                <Pencil size={16} />
                                            </button>
                                            <button
                                                type="button"
                                                disabled={
                                                    !row.can_copy_link ||
                                                    copying !== null
                                                }
                                                aria-label={`Salin tautan ${row.name}`}
                                                onClick={() => copyLink(row)}
                                            >
                                                <Copy size={16} />{" "}
                                                {copying === row.id
                                                    ? "Mengambil…"
                                                    : "Salin Tautan"}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    if (
                                                        confirm(
                                                            "Ganti tautan Undangan? Tautan lama berhenti menerima pendaftaran baru. Reservasi lama dan tiket tetap berlaku.",
                                                        )
                                                    )
                                                        router.post(
                                                            `/admin/undangan/${row.id}/tautan`,
                                                        );
                                                }}
                                            >
                                                <Link2 size={16} /> Ganti Tautan
                                            </button>
                                            {row.active && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.put(
                                                            `/admin/undangan/${row.id}`,
                                                            {
                                                                name: row.name,
                                                                batch_id:
                                                                    row.batch_id,
                                                                institution_id: row.institution_id,
                                                                institution_name:
                                                                    row.institution_name,
                                                                max_uses:
                                                                    row.max_uses,
                                                                expires_at:
                                                                    row.expires_at,
                                                                active: false,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Nonaktifkan
                                                </button>
                                            )}
                                        </div>
                                        {!row.can_copy_link && (
                                            <small>
                                                Tautan lama belum tersimpan.
                                                Gunakan Ganti Tautan sekali
                                                untuk mengaktifkan salin ulang.
                                            </small>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!invitations.length && (
                    <p className="empty">
                        Belum ada Undangan. Siapkan batch dan alokasi kuota
                        Undangan, lalu buat tautan.
                    </p>
                )}
            </section>
            {editing && (
                <section
                    className="panel"
                    aria-labelledby="invitation-edit-heading"
                >
                    <div className="panel-heading">
                        <h2 id="invitation-edit-heading">
                            {editing === "new" ? "Tambah" : "Ubah"} Undangan
                        </h2>
                        <button
                            type="button"
                            className="button button-outline button-small"
                            onClick={() => setEditing(null)}
                        >
                            <X size={16} /> Batal
                        </button>
                    </div>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            f.submit(
                                editing === "new" ? "post" : "put",
                                editing === "new"
                                    ? "/admin/undangan"
                                    : `/admin/undangan/${editing.id}`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () => setEditing(null),
                                },
                            );
                        }}
                    >
                        {registrationError && (
                            <Notice error>{registrationError}</Notice>
                        )}
                        <Field label="Nama Undangan" error={f.errors.name}>
                            <input
                                autoFocus
                                value={f.data.name}
                                maxLength={150}
                                required
                                onChange={(event) =>
                                    f.setData("name", event.target.value)
                                }
                            />
                        </Field>
                        <div className="form-grid">
                            <Field label="Batch" error={f.errors.batch_id}>
                                <select
                                    required
                                    disabled={!!used}
                                    value={f.data.batch_id}
                                    onChange={(event) =>
                                        f.setData(
                                            "batch_id",
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Pilih batch…</option>
                                    {batches.map((item) => (
                                        <option value={item.id} key={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            {f.data.institution_name && !f.data.institution_id && <small>Instansi lama: {f.data.institution_name}. Pilih dari master untuk menggantinya.</small>}
                            <InstitutionField required={false} disabled={!!used} value={f.data.institution_id} name={f.data.institution_name} error={f.errors.institution_id}
                                onChange={option => f.setData(data => ({ ...data, institution_id: option?.id || '', institution_name: option?.name || '' }))}/>
                            {/* <small>Kosongkan agar peserta memilih instansi dari daftar.</small> */}

                            <Field
                                label="Maksimal peserta"
                                error={f.errors.max_uses}
                            >
                                <input
                                    type="number"
                                    min={1}
                                    max={100000}
                                    required
                                    value={f.data.max_uses}
                                    onChange={(event) =>
                                        f.setData(
                                            "max_uses",
                                            Number(event.target.value),
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Berlaku sampai (WIB)"
                                error={f.errors.expires_at}
                            >
                                <input
                                    type="datetime-local"
                                    required
                                    value={f.data.expires_at}
                                    onChange={(event) =>
                                        f.setData(
                                            "expires_at",
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        {used && (
                            <p className="muted">
                                Batch dan instansi dikunci karena Undangan sudah
                                pernah dipakai.
                            </p>
                        )}
                        <label className="checkbox-label">
                            <input
                                type="checkbox"
                                checked={f.data.active}
                                onChange={(event) =>
                                    f.setData("active", event.target.checked)
                                }
                            />{" "}
                            Aktif menerima pendaftaran baru
                        </label>
                        <p className="muted">
                            Kedaluwarsa atau nonaktif menghentikan pendaftaran
                            baru. Reservasi lama tetap dapat diselesaikan
                            sampai batas waktunya; tiket yang sudah terbit tetap
                            berlaku.
                        </p>
                        <button className="button" disabled={f.processing}>
                            {f.processing ? "Menyimpan…" : "Simpan Undangan"}
                        </button>
                    </form>
                </section>
            )}
        </>
    );
}
