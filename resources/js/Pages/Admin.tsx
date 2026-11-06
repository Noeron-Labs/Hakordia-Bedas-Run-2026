import { useForm, router } from "@inertiajs/react";
import { useState } from "react";
import { StaffLayout, Field, Notice, Link, wib } from "../Components/UI";
import { Plus, Pencil, Trash2, X, ExternalLink } from "lucide-react";
import BibSettings, { type BibSeries } from "../Components/BibSettings";
import InvitationDrafts, {
    type InvitationDraft,
} from "../Components/InvitationDrafts";
import type { NamePolicy } from "../lib/participantName";
import Faqs from "../Components/Faqs";
import Invitations, { type InvitationRow } from "../Components/Invitations";
type Row = { id: number; [key: string]: any };
type Props = {
    bib_series: BibSeries[];
    drafts: InvitationDraft[];
    name_policy: NamePolicy;
    invitations: InvitationRow[];
    section: string;
    page_title: string;
    settings: Row;
    institutions: (Row & { name: string; active: boolean; prefix: string })[];
    activities: Row[];
    participant_types: Row[];
    batches: Row[];
    allocations: Row[];
    users: Row[];
    booths: Row[];
    audits: Row[];
    summary: {
        pending: number;
        tickets: number;
        held: number;
        picked_up: number;
        allocated: number;
    };
};
const titles: Record<string, string> = {
    institutions: "Instansi & BIB",
    batches: "Batch & Jadwal",
    allocations: "Alokasi Kuota",
    participant_types: "Jenis Peserta",
    users: "Pengguna Petugas",
    booths: "Photo Booth",
};
const statuses: Record<string, string> = {
    draft: "Draf",
    scheduled: "Terjadwal",
    open: "Dibuka",
    closed: "Ditutup",
    public: "Umum",
    internal: "Undangan",
    admin: "Admin",
    race_pack: "Petugas race pack",
    booth: "Operator photo booth",
};
function localDate(s: string) {
    if (!s) return "";
    return new Date(new Date(s).getTime() + 7 * 3600000)
        .toISOString()
        .slice(0, 16);
}
export default function Admin(p: Props) {
    const tab = p.section;
    const [batchLane, setBatchLane] = useState<"public" | "internal">("public");
    const [editing, setEditing] = useState<{
        resource: string;
        row?: Row;
    } | null>(null);
    const f = useForm<Record<string, any>>({});
    const settings = useForm({
        reservation_minutes: p.settings.reservation_minutes,
        announcement: p.settings.announcement || "",
        contact: p.settings.contact || "",
        race_pack_info: p.settings.race_pack_info || "",
        race_pack_invitation_info: p.settings.race_pack_invitation_info || "",
        jersey_sizes: p.settings.jersey_sizes as string[],
    });
    const [sizes, setSizes] = useState<string>(
        p.settings.jersey_sizes.join(", "),
    );
    const open = (resource: string, row?: Row) => {
        f.clearErrors();
        const defaults: Record<string, Record<string, any>> = {
            institutions: { name: "", prefix: "", active: true },
            batches: {
                name: "",
                lane: batchLane,
                status: "draft",
                opens_at: "",
                closes_at: "",
            },
            allocations: {
                batch_id: "",
                activity_id: "",
                participant_type_id: "",
                quota: 0,
            },
            participant_types: { active: true },
            users: {
                name: "",
                email: "",
                password: "",
                role: "race_pack",
                active: true,
            },
            booths: { name: "" },
        };
        const data = { ...defaults[resource] };
        if (row)
            for (const key of Object.keys(data))
                data[key] = row[key] ?? data[key];
        if (resource === "batches" && row) {
            data.opens_at = localDate(row.opens_at);
            data.closes_at = localDate(row.closes_at);
        }
        f.setData(data);
        setEditing({ resource, row });
    };
    const text = (
        name: string,
        label: string,
        type = "text",
        hint?: string,
    ) => (
        <Field label={label} error={f.errors[name]} hint={hint}>
            <input
                type={type}
                value={f.data[name] ?? ""}
                onChange={(e) => f.setData(name, e.target.value)}
                required={name !== "password" || !editing?.row}
                min={type === "number" ? 0 : undefined}
                maxLength={name === "prefix" ? 8 : undefined}
            />
        </Field>
    );
    const select = (
        name: string,
        label: string,
        options: { value: string | number; label: string }[],
    ) => (
        <Field label={label} error={f.errors[name]}>
            <select
                value={f.data[name] ?? ""}
                onChange={(e) => f.setData(name, e.target.value)}
                required
            >
                <option value="">Pilih…</option>
                {options.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
        </Field>
    );
    const active = () => (
        <label className="checkbox-label">
            <input
                type="checkbox"
                checked={f.data.active ?? true}
                onChange={(e) => f.setData("active", e.target.checked)}
            />
            Aktif
        </label>
    );
    const rows =
        tab in titles
            ? (p[tab as keyof Props] as Row[]).filter(
                  (row) =>
                      tab !== "batches" || !row.lane || row.lane === batchLane,
              )
            : [];
    const inst = (id: number) => p.institutions.find((i) => i.id === id)?.name;
    const activity = (id: number) =>
        p.activities.find((i) => i.id === id)?.name;
    const batch = (id: number) => p.batches.find((i) => i.id === id)?.name;
    return (
        <StaffLayout title={p.page_title}>
            {tab === "summary" && (
                <>
                    <div className="metric-grid">
                        {[
                            ["Total Alokasi", p.summary.allocated],
                            ["Tiket Terbit", p.summary.tickets],
                            ["Reservasi Aktif", p.summary.held],
                            ["Menunggu Validasi", p.summary.pending],
                            [
                                "Tersedia",
                                Math.max(
                                    0,
                                    p.summary.allocated -
                                        p.summary.tickets -
                                        p.summary.held - p.summary.pending,
                                ),
                            ],
                            ["Race Pack Diambil", p.summary.picked_up],
                        ].map(([k, v]) => (
                            <div className="metric" key={k}>
                                <span>{k}</span>
                                <strong>{v}</strong>
                            </div>
                        ))}
                    </div>
                    {/* <Notice>
                        Jadwal dan kuota pendaftaran mengikuti alokasi yang Anda
                        atur. Penutupan normal batch tetap mengizinkan reservasi
                        aktif selesai sampai kedaluwarsa.
                    </Notice> */}
                    <section className="panel">
                        <h2>Statistik per batch dan aktivitas</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Batch / Aktivitas</th>
                                        <th>Jenis peserta</th>
                                        <th>Kuota</th>
                                        <th>Terbit</th>
                                        <th>Ditahan</th>
                                        <th>Tersedia</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {p.allocations.map((a) => (
                                        <tr key={a.id}>
                                            <td>
                                                {batch(a.batch_id)}
                                                <small>
                                                    {activity(a.activity_id)} ·{" "}
                                                    {
                                                        p.participant_types.find(
                                                            (t) =>
                                                                t.id ===
                                                                a.participant_type_id,
                                                        )?.name
                                                    }
                                                </small>
                                            </td>
                                            <td>
                                                {
                                                    p.participant_types.find(
                                                        (t) =>
                                                            t.id ===
                                                            a.participant_type_id,
                                                    )?.name
                                                }
                                            </td>
                                            <td>{a.quota}</td>
                                            <td>{a.issued}</td>
                                            <td>{a.held} aktif · {a.pending} menunggu validasi</td>
                                            <td>{a.available}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {!p.allocations.length && (
                                <p className="empty">
                                    Belum ada alokasi. Mulai dari instansi,
                                    ukuran kaos, lalu batch dan kuota.
                                </p>
                            )}
                        </div>
                    </section>
                    <section className="panel">
                        <h2>Audit terakhir</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Waktu</th>
                                        <th>Petugas</th>
                                        <th>Tindakan</th>
                                        <th>Subjek / alasan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {p.audits.map((a) => (
                                        <tr key={a.id}>
                                            <td>{wib(a.created_at)}</td>
                                            <td>
                                                {p.users.find(
                                                    (u) => u.id === a.user_id,
                                                )?.name || "Sistem"}
                                            </td>
                                            <td>{a.action}</td>
                                            <td className="break">
                                                {a.subject}
                                                {a.reason && (
                                                    <small>{a.reason}</small>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </>
            )}
            {tab === "institutions" && <BibSettings series={p.bib_series} />}
            {tab === "drafts" && (
                <InvitationDrafts
                    drafts={p.drafts}
                    policy={p.name_policy}
                    prefix={
                        p.bib_series.find((s) => s.lane === "internal")
                            ?.prefix || ""
                    }
                    batches={p.batches.filter(b => b.lane !== 'public' && p.allocations.some(a => a.batch_id === b.id && a.lane === 'internal')).map(b => ({ id: b.id, name: b.name }))}
                />
            )}
            {tab === "batches" && (
                <div className="button-row" aria-label="Jalur batch">
                    {(["public", "internal"] as const).map((lane) => (
                        <button
                            key={lane}
                            type="button"
                            aria-pressed={batchLane === lane}
                            className={`button ${batchLane === lane ? "" : "button-outline"}`}
                            onClick={() => setBatchLane(lane)}
                        >
                            Batch {statuses[lane]}
                        </button>
                    ))}
                </div>
            )}
            {tab in titles && tab !== "institutions" && (
                <section className="panel">
                    <div className="panel-heading">
                        <h2>{titles[tab]}</h2>
                        {tab !== "participant_types" && (
                            <button
                                className="button button-small"
                                onClick={() => open(tab)}
                            >
                                <Plus size={17} />
                                Tambah
                            </button>
                        )}
                    </div>
                    {/* {tab === "batches" && (
                        <Notice>
                            Batch Umum dan Undangan memiliki jadwal sendiri.
                            Batch lama tanpa jalur tetap tersedia untuk
                            kompatibilitas; tinjau sebelum membuka batch baru.
                        </Notice>
                    )}
                    {tab === "participant_types" && (
                        <Notice>
                            Jenis peserta tetap: Umum dan Undangan. Umum hanya
                            untuk BEDAS RUN 5K; Undangan dapat memilih ketiga
                            kategori. Atur kuota per batch, jenis peserta, dan
                            kategori di Alokasi Kuota.
                        </Notice>
                    )}
                    {tab === "institutions" && (
                        <Notice>
                            Umum/Perorangan harus dibuat sebagai instansi dengan
                            prefix unik. Prefix yang sudah digunakan dikunci.
                            Urutan BIB 001–999 tidak digunakan ulang.
                        </Notice>
                    )}
                    {tab === "booths" && (
                        <Notice>
                            Tautan display memberi akses terbatas ke nama, BIB,
                            dan aktivitas pada poster. Bagikan hanya ke
                            perangkat monitor.
                        </Notice>
                    )} */}
                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nama / Identitas</th>
                                    <th>Pengaturan</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id}>
                                        <td>
                                            {tab === "allocations"
                                                ? `${batch(row.batch_id)} · ${activity(row.activity_id)}`
                                                : row.name}
                                            {tab === "batches" && (
                                                <small>
                                                    {row.lane
                                                        ? statuses[row.lane]
                                                        : "Batch lama / bersama"}
                                                </small>
                                            )}
                                            {tab === "allocations" && (
                                                <small>
                                                    {
                                                        p.participant_types.find(
                                                            (t) =>
                                                                t.id ===
                                                                row.participant_type_id,
                                                        )?.name
                                                    }
                                                    {p.participant_types.find(
                                                        (t) =>
                                                            t.id ===
                                                            row.participant_type_id,
                                                    )?.code === "public" &&
                                                    row.activity_id !== 1
                                                        ? " · Riwayat; tidak menerima pendaftaran baru"
                                                        : ""}
                                                </small>
                                            )}
                                        </td>
                                        <td>
                                            {tab === "institutions" ? (
                                                `Prefix ${row.prefix} · ${row.last_bib}/999 terbit · ${row.held} ditahan`
                                            ) : tab === "batches" ? (
                                                <>
                                                    {wib(row.opens_at)}
                                                    <small>
                                                        s/d {wib(row.closes_at)}
                                                    </small>
                                                </>
                                            ) : tab === "allocations" ? (
                                                `${p.participant_types.find((t) => t.id === row.participant_type_id)?.name} · Kuota ${row.quota} · ${row.available} tersedia`
                                            ) : tab === "participant_types" ? (
                                                row.activity_ids
                                                    .map(activity)
                                                    .join(", ")
                                            ) : tab === "users" ? (
                                                row.email
                                            ) : (
                                                <a
                                                    href={row.display_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    Buka display{" "}
                                                    <ExternalLink size={14} />
                                                </a>
                                            )}
                                        </td>
                                        <td>
                                            {row.status
                                                ? statuses[row.status]
                                                : row.role
                                                  ? `${statuses[row.role]} · ${row.active ? "Aktif" : "Nonaktif"}`
                                                  : row.active !== undefined
                                                    ? row.active
                                                        ? "Aktif"
                                                        : "Nonaktif"
                                                    : "—"}
                                        </td>
                                        <td>
                                            <div className="row-actions">
                                                <button
                                                    aria-label={`Ubah ${row.name || "alokasi"}`}
                                                    onClick={() =>
                                                        open(tab, row)
                                                    }
                                                >
                                                    <Pencil size={16} />
                                                </button>
                                                {[
                                                    "institutions",
                                                    "batches",
                                                    "allocations",
                                                ].includes(tab) && (
                                                    <button
                                                        aria-label="Hapus data yang belum dipakai"
                                                        onClick={() => {
                                                            if (
                                                                confirm(
                                                                    "Hapus data ini bila belum dipakai?",
                                                                )
                                                            )
                                                                router.delete(
                                                                    `/admin/data/${tab}/${row.id}`,
                                                                );
                                                        }}
                                                    >
                                                        <Trash2 size={16} />
                                                    </button>
                                                )}
                                                {tab === "booths" && (
                                                    <button
                                                        onClick={() => {
                                                            if (
                                                                confirm(
                                                                    "Ganti tautan display? Monitor lama perlu dibuka dengan tautan baru.",
                                                                )
                                                            )
                                                                router.post(
                                                                    `/admin/booth/${row.id}/display`,
                                                                );
                                                        }}
                                                    >
                                                        Ganti tautan
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {!rows.length && (
                            <p className="empty">Belum ada data.</p>
                        )}
                    </div>
                </section>
            )}
            {tab === "information" && (
                <section className="panel">
                    <h2>Informasi publik & reservasi</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            settings.transform((d) => ({
                                ...d,
                                jersey_sizes: sizes
                                    .split(",")
                                    .map((s) => s.trim())
                                    .filter(Boolean),
                            }));
                            settings.put("/admin/informasi");
                        }}
                    >
                        <Field
                            label="Durasi reservasi baru (menit)"
                            error={settings.errors.reservation_minutes}
                            hint="Reservasi yang sudah berjalan mempertahankan batas waktunya."
                        >
                            <input
                                type="number"
                                min={1}
                                max={60}
                                value={settings.data.reservation_minutes}
                                onChange={(e) =>
                                    settings.setData(
                                        "reservation_minutes",
                                        Number(e.target.value),
                                    )
                                }
                                required
                            />
                        </Field>
                        <Field
                            label="Ukuran kaos, pisahkan dengan koma"
                            error={settings.errors.jersey_sizes}
                        >
                            <input
                                value={sizes}
                                onChange={(e) => setSizes(e.target.value)}
                                placeholder="Masukkan ukuran yang ditetapkan panitia"
                            />
                        </Field>
                        {(
                            [
                                "announcement",
                                "contact",
                                "race_pack_info",
                                "race_pack_invitation_info",
                            ] as const
                        ).map((key) => (
                            <Field
                                key={key}
                                label={
                                    {
                                        announcement: "Pengumuman",
                                        contact: "Kontak resmi panitia",
                                        race_pack_info:
                                            "Jadwal & lokasi race pack jalur Umum",
                                        race_pack_invitation_info:
                                            "Jadwal & lokasi race pack jalur Undangan",
                                    }[key]
                                }
                                error={settings.errors[key]}
                            >
                                <textarea
                                    value={settings.data[key]}
                                    onChange={(e) =>
                                        settings.setData(key, e.target.value)
                                    }
                                />
                            </Field>
                        ))}
                        <div className="button-row">
                            <button
                                className="button"
                                disabled={settings.processing}
                            >
                                Simpan Informasi
                            </button>
                        </div>
                        {Object.values(settings.errors).map((e, i) => (
                            <Notice error key={i}>
                                {e}
                            </Notice>
                        ))}
                    </form>
                </section>
            )}
            {tab === "faqs" && <Faqs faqs={p.settings.faqs} />}
            {tab === "invites" && (
                <Invitations
                    invitations={p.invitations}
                    batches={p.batches.filter(
                        (b) =>
                            b.lane === "internal" ||
                            (!b.lane &&
                                p.allocations.some(
                                    (a) =>
                                        a.batch_id === b.id &&
                                        a.lane === "internal",
                                )),
                    )}
                    institutions={p.institutions}
                />
            )}
            {editing && (
                <div className="modal-backdrop">
                    <section
                        className="modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="edit-title"
                        onKeyDown={(e) => {
                            if (e.key === "Escape") setEditing(null);
                            if (e.key === "Tab") {
                                const focusable =
                                    e.currentTarget.querySelectorAll<HTMLElement>(
                                        "button,input,select,textarea,a[href]",
                                    );
                                const first = focusable[0],
                                    last = focusable[focusable.length - 1];
                                if (
                                    e.shiftKey &&
                                    document.activeElement === first
                                ) {
                                    e.preventDefault();
                                    last.focus();
                                } else if (
                                    !e.shiftKey &&
                                    document.activeElement === last
                                ) {
                                    e.preventDefault();
                                    first.focus();
                                }
                            }
                        }}
                    >
                        <div className="panel-heading">
                            <h2 id="edit-title">
                                {editing.row ? "Ubah" : "Tambah"}{" "}
                                {titles[editing.resource]}
                            </h2>
                            <button
                                autoFocus
                                aria-label="Tutup dialog"
                                onClick={() => setEditing(null)}
                            >
                                <X />
                            </button>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                const path = `/admin/data/${editing.resource}${editing.row ? "/" + editing.row.id : ""}`;
                                f.submit(editing.row ? "put" : "post", path, {
                                    onSuccess: () => setEditing(null),
                                });
                            }}
                        >
                            {(f.errors as Record<string, string>)
                                .registration && (
                                <Notice error>{f.errors.registration}</Notice>
                            )}
                            {editing.resource === "institutions" && (
                                <>
                                    {text("name", "Nama instansi")}
                                    {text(
                                        "prefix",
                                        "Prefix BIB",
                                        "text",
                                        "Digit saja; nol awal dipertahankan.",
                                    )}
                                    {active()}
                                </>
                            )}
                            {editing.resource === "batches" && (
                                <>
                                    {text("name", "Nama batch")}
                                    {editing.row && !editing.row.lane ? (
                                        <Notice>
                                            Batch lama bersama; jalur
                                            dipertahankan agar referensi lama
                                            tetap berlaku.
                                        </Notice>
                                    ) : (
                                        select(
                                            "lane",
                                            "Jalur batch",
                                            ["public", "internal"].map((s) => ({
                                                value: s,
                                                label: statuses[s],
                                            })),
                                        )
                                    )}
                                    {select(
                                        "status",
                                        "Status",
                                        [
                                            "draft",
                                            "scheduled",
                                            "open",
                                            "closed",
                                        ].map((s) => ({
                                            value: s,
                                            label: statuses[s],
                                        })),
                                    )}
                                    {text(
                                        "opens_at",
                                        "Buka (WIB)",
                                        "datetime-local",
                                    )}
                                    {text(
                                        "closes_at",
                                        "Tutup (WIB)",
                                        "datetime-local",
                                    )}
                                </>
                            )}
                            {editing.resource === "allocations" && (
                                <>
                                    {select(
                                        "batch_id",
                                        "Batch",
                                        p.batches.map((b) => ({
                                            value: b.id,
                                            label: b.name,
                                        })),
                                    )}
                                    {select(
                                        "participant_type_id",
                                        "Jenis peserta",
                                        p.participant_types
                                            .filter(
                                                (t) =>
                                                    !p.batches.find(
                                                        (b) =>
                                                            b.id ===
                                                            Number(
                                                                f.data.batch_id,
                                                            ),
                                                    )?.lane ||
                                                    t.code ===
                                                        p.batches.find(
                                                            (b) =>
                                                                b.id ===
                                                                Number(
                                                                    f.data
                                                                        .batch_id,
                                                                ),
                                                        )?.lane,
                                            )
                                            .map((b) => ({
                                                value: b.id,
                                                label: b.name,
                                            })),
                                    )}
                                    {select(
                                        "activity_id",
                                        "Aktivitas",
                                        p.activities
                                            .filter(
                                                (b) =>
                                                    p.participant_types.find(
                                                        (t) =>
                                                            t.id ===
                                                            Number(
                                                                f.data
                                                                    .participant_type_id,
                                                            ),
                                                    )?.code !== "public" ||
                                                    b.id === 1 ||
                                                    (editing.row
                                                        ?.participant_type_id ===
                                                        Number(
                                                            f.data
                                                                .participant_type_id,
                                                        ) &&
                                                        b.id ===
                                                            editing.row
                                                                ?.activity_id),
                                            )
                                            .map((b) => ({
                                                value: b.id,
                                                label: b.name,
                                            })),
                                    )}
                                    {text("quota", "Kuota", "number")}
                                </>
                            )}
                            {editing.resource === "participant_types" && (
                                <>
                                    <p>
                                        <strong>{editing.row?.name}</strong>
                                    </p>
                                    <Notice>
                                        Umum hanya dapat memilih BEDAS RUN 5K
                                        dengan instansi otomatis. Undangan dapat
                                        memilih BEDAS RUN 5K, INCLUSIVE RUN 2K,
                                        dan Integrity Parade. Ketersediaan
                                        pendaftaran mengikuti batch dan kuota
                                        masing-masing kategori.
                                    </Notice>
                                    {active()}
                                </>
                            )}

                            {editing.resource === "users" && (
                                <>
                                    {text("name", "Nama petugas")}
                                    {text("email", "Email", "email")}
                                    {text(
                                        "password",
                                        editing.row
                                            ? "Kata sandi baru (kosongkan bila tetap)"
                                            : "Kata sandi",
                                        "password",
                                        "Minimal 12 karakter, mengandung huruf dan angka.",
                                    )}
                                    {select(
                                        "role",
                                        "Peran",
                                        ["admin", "race_pack", "booth"].map(
                                            (s) => ({
                                                value: s,
                                                label: statuses[s],
                                            }),
                                        ),
                                    )}
                                    {active()}
                                </>
                            )}
                            {editing.resource === "booths" &&
                                text("name", "Nama booth")}
                            <button className="button" disabled={f.processing}>
                                {f.processing ? "Menyimpan…" : "Simpan"}
                            </button>
                            {Object.entries(f.errors)
                                .filter(
                                    ([k]) =>
                                        k !== "registration" &&
                                        ![
                                            "name",
                                            "prefix",
                                            "email",
                                            "password",
                                            "quota",
                                            "opens_at",
                                            "closes_at",
                                            "role",
                                            "lane",
                                            "status",
                                        ].includes(k),
                                )
                                .map(([k, v]) => (
                                    <Notice error key={k}>
                                        {v}
                                    </Notice>
                                ))}
                        </form>
                    </section>
                </div>
            )}
        </StaffLayout>
    );
}
