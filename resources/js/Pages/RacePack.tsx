import { useRef, useState, type FormEvent } from "react";
import { usePage } from "@inertiajs/react";
import {
    CheckCircle2,
    PackageCheck,
    Shirt,
    UserRound,
    UsersRound,
} from "lucide-react";
import Scanner from "../Components/Scanner";
import {
    StaffLayout,
    Field,
    Notice,
    api,
    wib,
    type Shared,
} from "../Components/UI";

type Preview = {
    id: string;
    name: string;
    bib: string;
    activity: string;
    jersey_size: string;
    pickup: {
        collected_at: string;
        staff: string | null;
        method: string;
        method_label: string;
        receiver_name: string | null;
        representative_whatsapp: string | null;
        note: string | null;
    } | null;
};
type Failure = Error & { status?: number; errors?: Record<string, string[]> };
export default function RacePack() {
    const [data, setData] = useState<Preview | null>(null);
    const [token, setToken] = useState("");
    const [busy, setBusy] = useState(false);
    const inFlight = useRef(false);
    const ticketPanel = useRef<HTMLElement>(null);
    const [error, setError] = useState("");
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [reason, setReason] = useState("");
    const [method, setMethod] = useState<"self" | "representative">("self");
    const [name, setName] = useState("");
    const [whatsapp, setWhatsapp] = useState("");
    const [note, setNote] = useState("");
    const { user } = usePage<Shared>().props;
    const start = () => {
        if (inFlight.current) return false;
        inFlight.current = true;
        setBusy(true);
        setError("");
        setErrors({});
        return true;
    };
    const finish = () => {
        inFlight.current = false;
        setBusy(false);
    };
    const failed = (caught: unknown) => {
        const failure = caught as Failure;
        if (failure.status === 422) {
            setErrors(
                Object.fromEntries(
                    Object.entries(failure.errors || {}).map(
                        ([key, messages]) => [key, messages[0]],
                    ),
                ),
            );
            setError(failure.message);
        } else {
            setData(null);
            setError(
                (failure.message || "Permintaan gagal.") +
                    " Status belum terverifikasi. Pindai ulang sebelum menyerahkan perlengkapan.",
            );
        }
    };
    async function scan(code: string) {
        if (!start()) return;
        setData(null);
        setToken(code);
        setMethod("self");
        setName("");
        setWhatsapp("");
        setNote("");
        setReason("");
        try {
            setData(
                await api<Preview>("/petugas/race-pack/scan", { token: code }),
            );
            if (window.matchMedia("(max-width: 760px)").matches) {
                requestAnimationFrame(() =>
                    ticketPanel.current?.scrollIntoView({
                        behavior: window.matchMedia(
                            "(prefers-reduced-motion: reduce)",
                        ).matches
                            ? "auto"
                            : "smooth",
                        block: "start",
                    }),
                );
            }
        } catch (caught) {
            failed(caught);
        } finally {
            finish();
        }
    }
    async function collect(event: FormEvent) {
        event.preventDefault();
        if (!start()) return;
        try {
            setData(
                await api<Preview>("/petugas/race-pack/konfirmasi", {
                    token,
                    confirmed: true,
                    collection_method: method,
                    representative_note: note,
                    ...(method === "representative"
                        ? {
                              representative_name: name,
                              representative_whatsapp: whatsapp,
                          }
                        : {}),
                }),
            );
        } catch (caught) {
            failed(caught);
        } finally {
            finish();
        }
    }
    async function correct(event: FormEvent) {
        event.preventDefault();
        if (!data || !start()) return;
        try {
            await api(`/admin/race-pack/${data.id}/koreksi`, { reason });
            setData(await api<Preview>("/petugas/race-pack/scan", { token }));
            setReason("");
            setMethod("self");
            setName("");
            setWhatsapp("");
            setNote("");
        } catch (caught) {
            failed(caught);
        } finally {
            finish();
        }
    }
    return (
        <StaffLayout title="Pengambilan Race Pack">
            <div className="operation-grid">
                <section className="panel">
                    <h2>Periksa tiket</h2>
                    <Scanner onScan={scan} disabled={busy} continuous />
                    {busy && <p role="status">Memeriksa server…</p>}
                    {error && <Notice error>{error}</Notice>}
                </section>
                <section
                    ref={ticketPanel}
                    className="panel pickup-panel"
                    aria-label="Detail pengambilan race pack"
                >
                    {data ? (
                        <>
                            <div className="pickup-participant">
                                <span className="pickup-verified">
                                    <CheckCircle2
                                        size={16}
                                        aria-hidden="true"
                                    />
                                    Peserta terverifikasi
                                </span>
                                <h2>{data.name}</h2>
                                <div className="pickup-bib">
                                    <span>Nomor BIB</span>
                                    <strong>{data.bib}</strong>
                                </div>
                                <dl className="pickup-facts">
                                    <div>
                                        <dt>Kategori kegiatan</dt>
                                        <dd>{data.activity}</dd>
                                    </div>
                                    <div>
                                        <dt>
                                            <Shirt
                                                size={16}
                                                aria-hidden="true"
                                            />
                                            Ukuran jersey
                                        </dt>
                                        <dd className="pickup-jersey">
                                            {data.jersey_size}
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                            {data.pickup ? (
                                <>
                                    <Notice>
                                        Sudah diambil pada{" "}
                                        {wib(data.pickup.collected_at)}.
                                    </Notice>
                                    <dl className="pickup-receipt">
                                        <div>
                                            <dt>Metode pengambilan</dt>
                                            <dd>{data.pickup.method_label}</dd>
                                        </div>
                                        <div>
                                            <dt>Penerima race pack</dt>
                                            <dd>
                                                {data.pickup.receiver_name ||
                                                    "Belum tercatat"}
                                            </dd>
                                        </div>
                                        {data.pickup
                                            .representative_whatsapp && (
                                            <div>
                                                <dt>WhatsApp wakil</dt>
                                                <dd>
                                                    {
                                                        data.pickup
                                                            .representative_whatsapp
                                                    }
                                                </dd>
                                            </div>
                                        )}
                                        <div>
                                            <dt>Dicatat oleh petugas</dt>
                                            <dd>
                                                {data.pickup.staff ||
                                                    "Petugas tidak tersedia"}
                                            </dd>
                                        </div>
                                        <div className="pickup-receipt-note">
                                            <dt>Catatan petugas</dt>
                                            <dd>
                                                {data.pickup.note ||
                                                    "Tidak ada catatan."}
                                            </dd>
                                        </div>
                                    </dl>
                                    {user?.role === "admin" && (
                                        <form onSubmit={correct}>
                                            <Field
                                                label="Alasan koreksi admin"
                                                error={errors.reason}
                                            >
                                                <textarea
                                                    value={reason}
                                                    onChange={(event) =>
                                                        setReason(
                                                            event.target.value,
                                                        )
                                                    }
                                                    minLength={5}
                                                    maxLength={1000}
                                                    required
                                                    disabled={busy}
                                                />
                                            </Field>
                                            <button
                                                type="submit"
                                                className="button button-outline"
                                                disabled={busy}
                                            >
                                                Batalkan Catatan Pengambilan
                                            </button>
                                        </form>
                                    )}
                                </>
                            ) : (
                                <form
                                    onSubmit={collect}
                                    className="pickup-form"
                                >
                                    <fieldset
                                        className="pickup-receiver"
                                        disabled={busy}
                                    >
                                        <legend>Metode pengambilan</legend>
                                        <div className="pickup-methods">
                                            <label
                                                className={`pickup-method ${method === "self" ? "selected" : ""}`}
                                            >
                                                <input
                                                    type="radio"
                                                    name="collection_method"
                                                    value="self"
                                                    checked={method === "self"}
                                                    onChange={() =>
                                                        setMethod("self")
                                                    }
                                                />
                                                <UserRound
                                                    size={22}
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    <strong>
                                                        Diambil sendiri
                                                    </strong>
                                                    <small>
                                                        Diterima langsung oleh
                                                        peserta.
                                                    </small>
                                                </span>
                                            </label>
                                            <label
                                                className={`pickup-method ${method === "representative" ? "selected" : ""}`}
                                            >
                                                <input
                                                    type="radio"
                                                    name="collection_method"
                                                    value="representative"
                                                    checked={
                                                        method ===
                                                        "representative"
                                                    }
                                                    onChange={() =>
                                                        setMethod(
                                                            "representative",
                                                        )
                                                    }
                                                />
                                                <UsersRound
                                                    size={22}
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    <strong>Diwakilkan</strong>
                                                    <small>
                                                        Diterima oleh wakil
                                                        peserta.
                                                    </small>
                                                </span>
                                            </label>
                                        </div>
                                        {errors.collection_method && (
                                            <p
                                                role="alert"
                                                className="field-error"
                                            >
                                                {errors.collection_method}
                                            </p>
                                        )}
                                    </fieldset>
                                    {method === "representative" && (
                                        <div className="pickup-representative-fields">
                                            <h3>Data wakil pengambilan</h3>
                                            <Field
                                                label="Nama Lengkap Wakil"
                                                error={
                                                    errors.representative_name
                                                }
                                            >
                                                <input
                                                    name="representative_name"
                                                    autoComplete="off"
                                                    value={name}
                                                    onChange={(event) =>
                                                        setName(
                                                            event.target.value,
                                                        )
                                                    }
                                                    minLength={2}
                                                    maxLength={150}
                                                    required
                                                    disabled={busy}
                                                    aria-invalid={
                                                        !!errors.representative_name
                                                    }
                                                />
                                            </Field>
                                            <Field
                                                label="Nomor WhatsApp Wakil"
                                                error={
                                                    errors.representative_whatsapp
                                                }
                                                hint="Contoh: 08… atau +62…"
                                            >
                                                <input
                                                    name="representative_whatsapp"
                                                    type="tel"
                                                    inputMode="tel"
                                                    autoComplete="off"
                                                    value={whatsapp}
                                                    onChange={(event) =>
                                                        setWhatsapp(
                                                            event.target.value,
                                                        )
                                                    }
                                                    minLength={9}
                                                    maxLength={24}
                                                    required
                                                    disabled={busy}
                                                    aria-invalid={
                                                        !!errors.representative_whatsapp
                                                    }
                                                />
                                            </Field>
                                        </div>
                                    )}
                                    <Field
                                        label="Catatan Petugas (opsional)"
                                        error={errors.representative_note}
                                    >
                                        <textarea
                                            name="representative_note"
                                            value={note}
                                            onChange={(event) =>
                                                setNote(event.target.value)
                                            }
                                            maxLength={1000}
                                            rows={3}
                                            placeholder="Tambahkan keterangan pengambilan bila diperlukan…"
                                            disabled={busy}
                                            aria-invalid={
                                                !!errors.representative_note
                                            }
                                        />
                                    </Field>
                                    <div className="pickup-confirm">
                                        <p>
                                            Pastikan data sesuai dan
                                            perlengkapan sudah diserahkan.
                                        </p>
                                        <button
                                            type="submit"
                                            className="button"
                                            disabled={busy}
                                        >
                                            <PackageCheck
                                                size={20}
                                                aria-hidden="true"
                                            />
                                            {busy
                                                ? "Memverifikasi…"
                                                : "Perlengkapan Diserahkan — Konfirmasi"}
                                        </button>
                                    </div>
                                </form>
                            )}
                        </>
                    ) : (
                        <div className="empty">
                            <h3>Siap menerima langkah berikutnya.</h3>
                            <p>
                                Hasil pemindaian tampil di sini. Pemindaian saja
                                tidak menandai pengambilan.
                            </p>
                        </div>
                    )}
                </section>
            </div>
        </StaffLayout>
    );
}
