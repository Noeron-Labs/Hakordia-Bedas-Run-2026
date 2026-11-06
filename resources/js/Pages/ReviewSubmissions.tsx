import { usePage } from "@inertiajs/react";
import { Field, Link, Notice, StaffLayout, wib } from "../Components/UI";
import InstitutionField from "../Components/InstitutionField";
import useAutomaticFilters from "../lib/useAutomaticFilters";

type Row = {
    id: string;
    name: string;
    status: string;
    created_at: string;
    institution_name: string;
    lane: string;
    participant_count: number;
};
type Props = {
    submissions: {
        data: Row[];
        total: number;
        current_page: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: Record<string, string>;
    allocations: {
        id: number;
        batch: string;
        activity: string;
        lane: string;
    }[];
    selected_institution?: {
        id: number | string;
        name: string;
        active: boolean;
    } | null;
};
const keys = ["q", "status", "lane", "allocation", "institution", "sort"];
const defaults = { status: "pending", sort: "oldest" };
export default function ReviewSubmissions({
    submissions,
    filters: applied,
    allocations,
    selected_institution,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { filters, update, reset, busy, blocked, failure, retry } =
        useAutomaticFilters({
            path: "/admin/validasi",
            applied,
            currentPage: submissions.current_page || 1,
            keys,
            defaults,
            only: ["submissions", "filters", "selected_institution"],
        });
    const context = new URLSearchParams({
        ...applied,
        page: String(submissions.current_page || 1),
    });
    return (
        <StaffLayout title="Validasi Pendaftaran">
            <section className="panel">
                <div className="panel-heading">
                    <div>
                        <h2>Validasi pendaftaran</h2>
                        <p className="muted">
                            Periksa data peserta sebelum menerbitkan tiket.
                        </p>
                    </div>
                    <strong>{submissions.total} pendaftaran</strong>
                </div>
                <div className="participant-filters">
                    <Field label="Cari nama" error={errors.q}>
                        <input
                            value={filters.q || ""}
                            maxLength={150}
                            placeholder="Nama peserta atau pendamping…"
                            onChange={(event) =>
                                update("q", event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Hasil" error={errors.status}>
                        <select
                            value={filters.status}
                            onChange={(event) =>
                                update("status", event.target.value)
                            }
                        >
                            <option value="pending">Belum diproses</option>
                            <option value="valid">Valid</option>
                            <option value="rejected">Ditolak</option>
                        </select>
                    </Field>
                    <Field label="Jalur" error={errors.lane}>
                        <select
                            value={filters.lane || ""}
                            onChange={(event) =>
                                update("lane", event.target.value)
                            }
                        >
                            <option value="">Semua jalur</option>
                            <option value="public">Umum</option>
                            <option value="internal">Undangan</option>
                        </select>
                    </Field>
                    <Field label="Batch & kategori" error={errors.allocation}>
                        <select
                            value={filters.allocation || ""}
                            onChange={(event) =>
                                update("allocation", event.target.value)
                            }
                        >
                            <option value="">Semua alokasi</option>
                            {allocations.map((row) => (
                                <option key={row.id} value={row.id}>
                                    {row.batch} · {row.activity} ·{" "}
                                    {row.lane === "public"
                                        ? "Umum"
                                        : "Undangan"}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <InstitutionField
                        report
                        required={false}
                        value={filters.institution || ""}
                        name={
                            String(selected_institution?.id) ===
                            filters.institution
                                ? selected_institution!.name +
                                  (selected_institution!.active
                                      ? ""
                                      : " (Nonaktif)")
                                : ""
                        }
                        error={errors.institution}
                        onChange={(option) =>
                            update("institution", option?.id || "")
                        }
                    />
                    <Field label="Urutkan" error={errors.sort}>
                        <select
                            value={filters.sort}
                            onChange={(event) =>
                                update("sort", event.target.value)
                            }
                        >
                            <option value="oldest">Pengajuan terlama</option>
                            <option value="institution_asc">
                                Instansi A–Z
                            </option>
                            <option value="institution_desc">
                                Instansi Z–A
                            </option>
                        </select>
                    </Field>
                </div>
                <button
                    type="button"
                    className="button button-outline button-small"
                    onClick={reset}
                >
                    Reset filter
                </button>
                {busy && (
                    <p className="participant-loading" role="status">
                        Memuat pendaftaran…
                    </p>
                )}
                {failure && (
                    <Notice error>
                        {failure}{" "}
                        <button
                            type="button"
                            className="text-link"
                            onClick={retry}
                        >
                            Coba lagi
                        </button>
                    </Notice>
                )}
                <div
                    className="table-wrap review-list"
                    role="region"
                    aria-label="Daftar pengajuan pendaftaran"
                    aria-busy={busy}
                    tabIndex={0}
                >
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Nama</th>
                                <th scope="col">Jalur</th>
                                <th scope="col">Instansi</th>
                                <th scope="col">Dikirim</th>
                                <th scope="col">Hasil</th>
                                <th scope="col">Pemeriksaan</th>
                            </tr>
                        </thead>
                        <tbody>
                            {submissions.data.map((row) => (
                                <tr key={row.id}>
                                    <td>
                                        {row.name}
                                        {row.participant_count === 2 && (
                                            <small className="review-package-note">
                                                Peserta utama + pendamping
                                            </small>
                                        )}
                                    </td>
                                    <td>
                                        {row.lane === "public"
                                            ? "Umum"
                                            : "Undangan"}
                                    </td>
                                    <td>{row.institution_name}</td>
                                    <td>{wib(row.created_at)}</td>
                                    <td>
                                        <span
                                            className={`participant-validation status-${row.status === "pending" ? "pending" : row.status === "valid" ? "valid" : "rejected"}`}
                                        >
                                            {row.status === "pending"
                                                ? "Belum diproses"
                                                : row.status === "valid"
                                                  ? "Valid"
                                                  : "Ditolak"}
                                        </span>
                                    </td>
                                    <td>
                                        {blocked ? (
                                            <span aria-disabled="true">
                                                Lihat Data
                                            </span>
                                        ) : (
                                            <Link
                                                className="participant-detail-button"
                                                href={`/admin/detail-validasi/${row.id}?${context}`}
                                            >
                                                Lihat Data
                                            </Link>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!submissions.data.length && (
                    <p className="empty">
                        Tidak ada pendaftaran pada pilihan ini.
                    </p>
                )}
                <nav className="pagination" aria-label="Halaman validasi">
                    {submissions.links.map((link, index) => {
                        const label = link.label.includes("Previous")
                            ? "Sebelumnya"
                            : link.label.includes("Next")
                              ? "Berikutnya"
                              : link.label;
                        return link.url ? (
                            blocked ? (
                                <span key={index} aria-disabled="true">
                                    {label}
                                </span>
                            ) : (
                                <Link
                                    key={index}
                                    href={link.url}
                                    preserveState
                                    preserveScroll
                                    className={link.active ? "selected" : ""}
                                >
                                    {label}
                                </Link>
                            )
                        ) : null;
                    })}
                </nav>
            </section>
        </StaffLayout>
    );
}
