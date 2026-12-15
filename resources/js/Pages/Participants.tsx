import { usePage } from "@inertiajs/react";
import useAutomaticFilters from "../lib/useAutomaticFilters";
import InstitutionField from "../Components/InstitutionField";
import { StaffLayout, Field, Link, Notice } from "../Components/UI";

type Row = Record<(typeof columns)[number][0], string | null> & {
    id: string;
    name: string;
    ticket_state: string;
    can_collect_race_pack?: boolean;
};
type Choice = { value: string; label: string };
type Props = {
    tickets: {
        data: Row[];
        total: number;
        from: number | null;
        current_page: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: Record<string, string>;
    status_options: Record<string, Record<string, string>>;
    selected_institution: {
        id: number | string;
        name: string;
        active: boolean;
    } | null;
    batches: { id: number; name: string }[];
    activities: { id: number; name: string }[];
};
const columns = [
    ["nik", "NIK"],
    ["name", "Nama"],
    ["bib", "Nomor BIB"],
    ["lane", "Jalur"],
    ["batch", "Batch"],
    ["activity", "Kategori"],
    ["institution_name", "Instansi"],
    ["validation_status", "Status Validasi"],
    ["pickup_status", "Status Race Pack"],
] as const;

const filterKeys = [
    "q",
    "institution",
    "lane",
    "batch",
    "activity",
    "validation",
    "pickup",
    "cancellation",
];
export default function Participants(p: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { filters, update, reset, busy, blocked, failure, retry } =
        useAutomaticFilters({
            path: "/admin/peserta",
            applied: p.filters,
            currentPage: p.tickets.current_page,
            keys: filterKeys,
            only: ["tickets", "filters", "selected_institution"],
        });
    const named = (items: { id: number; name: string }[]): Choice[] =>
        items.map((item) => ({ value: String(item.id), label: item.name }));
    const statuses = (key: string): Choice[] =>
        Object.entries(p.status_options[key]).map(([value, label]) => ({
            value,
            label,
        }));
    const choices: { key: string; label: string; options: Choice[] }[] = [
        {
            key: "lane",
            label: "Jalur",
            options: [
                { value: "public", label: "Umum" },
                { value: "internal", label: "Undangan" },
            ],
        },
        { key: "batch", label: "Batch", options: named(p.batches) },
        { key: "activity", label: "Kategori", options: named(p.activities) },
        {
            key: "validation",
            label: "Status validasi",
            options: statuses("validation"),
        },
        {
            key: "cancellation",
            label: "Status pembatalan",
            options: [
                { value: "not_cancelled", label: "Tidak dibatalkan" },
                { value: "cancelled", label: "Dibatalkan" },
            ],
        },
        {
            key: "pickup",
            label: "Status race pack",
            options: statuses("pickup"),
        },
    ];
    const select = ({ key, label, options }: (typeof choices)[number]) => (
        <Field key={key} label={label} error={errors[key]}>
            <select
                value={filters[key] || ""}
                onChange={(event) => update(key, event.target.value)}
            >
                <option value="">Semua</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Field>
    );
    const exportQuery = new URLSearchParams(p.filters);
    const detailUrl = (row: Row, index: number) =>
        `/admin/detail-peserta/${row.id}?${new URLSearchParams({ ...p.filters, page: String(p.tickets.current_page), no: String((p.tickets.from || 1) + index) })}`;
    const pickupQuery = new URLSearchParams({ ...p.filters, page: String(p.tickets.current_page) });
    return (
        <StaffLayout title="Peserta & Ekspor">
            <section className="panel participant-report">
                <div className="panel-heading">
                    <div>
                        <h2>Data peserta & operasional</h2>
                    </div>
                    <strong>{p.tickets.total} peserta</strong>
                </div>
                <div className="participant-filter-controls">
                    <div className="participant-filters">
                        <Field label="Nama atau BIB" error={errors.q}>
                            <input
                                value={filters.q || ""}
                                maxLength={150}
                                placeholder="Cari peserta…"
                                onChange={(event) =>
                                    update("q", event.target.value)
                                }
                            />
                        </Field>
                        <InstitutionField
                            report
                            required={false}
                            value={filters.institution || ""}
                            name={
                                String(p.selected_institution?.id) ===
                                filters.institution
                                    ? p.selected_institution!.name +
                                      (p.selected_institution!.active
                                          ? ""
                                          : " (Nonaktif)")
                                    : ""
                            }
                            error={errors.institution}
                            onChange={(option) =>
                                update("institution", option?.id || "")
                            }
                        />
                        {choices.map(select)}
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
                            Memuat peserta…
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
                </div>
                <div className="participant-export">
                    <p className="muted">
                    </p>
                    {blocked ? (
                        <button
                            type="button"
                            className="button button-outline"
                            disabled
                        >
                            Ekspor Excel (.xlsx)
                        </button>
                    ) : (
                        <a
                            className="button button-outline"
                            href={`/admin/peserta-ekspor?${exportQuery}`}
                        >
                            Ekspor Excel (.xlsx)
                        </a>
                    )}
                </div>
                <div
                    className="table-wrap participant-table participant-table-compact"
                    role="region"
                    aria-busy={busy}
                    aria-label="Daftar peserta, geser untuk melihat kolom lain"
                    tabIndex={0}
                >
                    <table>
                        <thead>
                            <tr>
                                <th scope="col" className="participant-no">
                                    No
                                </th>
                                {columns.map(([key, label]) => (
                                    <th
                                        key={key}
                                        scope="col"
                                        className={`participant-${key}`}
                                    >
                                        {label}
                                    </th>
                                ))}
                                <th scope="col" className="participant-actions">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {p.tickets.data.map((row, index) => (
                                <tr key={row.id}>
                                    <td className="participant-no">
                                        {(p.tickets.from || 1) + index}
                                    </td>
                                    {columns.map(([key]) => (
                                        <td
                                            key={key}
                                            className={`participant-${key}`}
                                        >
                                            {key === "name" ? (
                                                <>
                                                    {row.name}
                                                    {row.ticket_state ===
                                                        "cancelled" && (
                                                        <span className="participant-validation status-rejected participant-cancelled">
                                                            Dibatalkan
                                                        </span>
                                                    )}
                                                </>
                                            ) : key === "bib" ? (
                                                <strong>
                                                    {row.bib || "—"}
                                                </strong>
                                            ) : key === "validation_status" ? (
                                                <span
                                                    className={`participant-validation status-${row[key] === "Valid" ? "valid" : row[key] === "Ditolak" ? "rejected" : row[key] === "Menunggu" ? "pending" : "legacy"}`}
                                                >
                                                    {row[key]}
                                                </span>
                                            ) : (
                                                row[key] || "—"
                                            )}
                                        </td>
                                    ))}
                                    <td className="participant-actions">
                                        <div className="flex items-center gap-2" style={{ width: "max-content" }}>
                                            <Link
                                                className="participant-detail-button"
                                                href={detailUrl(row, index)}
                                                aria-label={`Lihat detail ${row.name}`}
                                            >
                                                Lihat Detail
                                            </Link>
                                            {row.can_collect_race_pack && !blocked && (
                                                <Link
                                                    className="button button-small"
                                                    href={`/admin/peserta/${row.id}/ambil-race-pack?${pickupQuery}`}
                                                    aria-label={`Ambil race pack untuk ${row.name}`}
                                                >
                                                    Ambil Race Pack
                                                </Link>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!p.tickets.data.length && (
                        <p className="empty">Belum ada peserta yang sesuai.</p>
                    )}
                </div>
                <nav className="pagination" aria-label="Halaman peserta">
                    {p.tickets.links.map((link, index) => {
                        const label = link.label.includes("Previous")
                            ? "Sebelumnya"
                            : link.label.includes("Next")
                              ? "Berikutnya"
                              : link.label;
                        return link.url ? (
                            blocked ? (
                                <span
                                    key={index}
                                    aria-disabled="true"
                                    className={link.active ? "selected" : ""}
                                >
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
