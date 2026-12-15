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
import { pairPath, useRacePackPairing, useScanTone, type PairState } from "../lib/racePackPairing";
import {
    StaffLayout,
    Field,
    Link,
    Notice,
    api,
    wib,
    type Shared,
} from "../Components/UI";

type Preview = {
    id: string;
    name: string;
    bib: string;
    nik: string | null;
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
type ManualPickup = { preview: Preview; confirm_url: string; back_url: string };

export default function RacePack({ manual }: { manual?: ManualPickup } = {}) {
    const [directData, setData] = useState<Preview | null>(manual?.preview ?? null);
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
    const [joining, setJoining] = useState(false);
    const [pairCode, setPairCode] = useState("");
    const { user } = usePage<Shared>().props;
    const { pair, apply, restoring, connectionError } = useRacePackPairing<Preview>(inFlight, resetPickup, !manual);
    const scanTone = useScanTone();
    const pairHost = pair?.role === "host";
    const pairScanner = pair?.role === "scanner";
    const data = pairHost ? pair.preview ?? null : directData;

    function resetPickup() {
        setData(null);
        setToken("");
        setMethod("self");
        setName("");
        setWhatsapp("");
        setNote("");
        setReason("");
        setErrors({});
        setError("");
    }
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
        if (failure.status === 422 && (!manual || failure.errors)) {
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
                    (manual
                        ? " Muat ulang halaman untuk memeriksa status pengambilan."
                        : " Status belum terverifikasi. Pindai ulang sebelum menyerahkan perlengkapan."),
            );
        }
    };
    async function scan(code: string) {
        if (!start()) return;
        try {
            if (pairScanner) {
                apply(await api<PairState<Preview>>(`${pairPath}/${pair.id}/scan`, { token: code, after: pair.scan_id }));
                scanTone.play();
                return;
            }
            resetPickup();
            setToken(code);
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
            const fields = {
                confirmed: true,
                collection_method: method,
                representative_note: note,
                ...(method === "representative"
                    ? {
                          representative_name: name,
                          representative_whatsapp: whatsapp,
                      }
                    : {}),
            };
            if (manual) {
                setData(await api<Preview>(manual.confirm_url, fields));
            } else if (pair?.role === "host") {
                apply(await api<PairState<Preview>>(`${pairPath}/${pair.id}/konfirmasi`, { scan_id: pair.scan_id, ...fields }));
            } else {
                setData(await api<Preview>("/petugas/race-pack/konfirmasi", { token, ...fields }));
            }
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
    async function pairingAction(action: "create" | "join" | "skip" | "disconnect") {
        if (!start()) return;
        try {
            if (action === "create") {
                apply(await api<PairState<Preview>>(pairPath, {}));
            } else if (action === "join") {
                apply(await api<PairState<Preview>>(`${pairPath}/gabung`, { code: pairCode }));
            } else if (action === "skip" && pair) {
                apply(await api<PairState<Preview>>(`${pairPath}/${pair.id}/lewati`, { scan_id: pair.scan_id }));
            } else if (action === "disconnect") {
                if (pair) await api(`${pairPath}/${pair.id}`, {}, "DELETE");
                apply(null);
                resetPickup();
            }
            setJoining(false);
            setPairCode("");
        } catch (caught) {
            const failure = caught as Failure;
            if (action === "disconnect" && failure.status === 404) {
                apply(null);
            } else {
                setError(failure.message || "Permintaan pairing belum berhasil. Coba kembali.");
            }
        } finally {
            finish();
        }
    }

    return (
        <StaffLayout title={manual ? "Ambil Race Pack" : "Pengambilan Race Pack"}>
            {manual ? (
                <div className="button-row">
                    <Link className="button button-outline" href={manual.back_url}>Kembali ke Peserta &amp; Ekspor</Link>
                </div>
            ) : <section className="panel mb-4" aria-label="Mode pemindaian race pack">
                <h2>{pair ? "Mode dua perangkat" : "Mode pemindaian"}</h2>
                {restoring ? (
                    <>
                        <p role="status">Memulihkan pasangan perangkat…</p>
                        <button type="button" className="button button-outline" disabled={busy} onClick={() => void pairingAction("disconnect")}>Gunakan Validasi Langsung</button>
                    </>
                ) : pair ? (
                    <>
                        <p role="status">
                            {pair.role === "scanner"
                                ? (pair.waiting ? "Hasil dikirim. Tunggu konfirmasi atau lewati di laptop." : "Laptop terhubung. Siap memindai.")
                                : (pair.connected ? "HP terhubung. Hasil pemindaian akan tampil di sini." : "Masukkan kode pasangan ini di HP yang masuk dengan akun yang sama.")}
                        </p>
                        {pair.role === "host" && !pair.connected && (
                            pair.code ? <p><strong className="text-2xl tracking-widest">{pair.code}</strong> · Berlaku 5 menit</p>
                                : <Notice error>Kode sudah kedaluwarsa. Putuskan pasangan untuk membuat kode baru.</Notice>
                        )}
                        <div className="button-row">
                            <button type="button" className="button button-outline" disabled={busy} onClick={() => void pairingAction("disconnect")}>Putuskan &amp; Validasi Langsung</button>
                            {pair.role === "host" && pair.waiting && (
                                <button type="button" className="button button-outline" disabled={busy} onClick={() => void pairingAction("skip")}>Lewati Pemindaian</button>
                            )}
                        </div>
                    </>
                ) : joining ? (
                    <form onSubmit={event => { event.preventDefault(); void pairingAction("join"); }}>
                        <Field label="Kode pasangan dari laptop" error={error}>
                            <input value={pairCode} onChange={event => { setPairCode(event.target.value.replace(/\D/g, "")); setError(""); }}
                                inputMode="numeric" pattern="[0-9]{8}" maxLength={8} required autoFocus autoComplete="off" disabled={busy} />
                        </Field>
                        <div className="button-row">
                            <button type="submit" className="button" disabled={busy}>Hubungkan</button>
                            <button type="button" className="button button-outline" disabled={busy} onClick={() => { setJoining(false); setError(""); }}>Batal</button>
                        </div>
                    </form>
                ) : (
                    <>
                        <p>Validasi langsung di perangkat ini, atau gunakan HP untuk memindai dan laptop untuk mengonfirmasi.</p>
                        <div className="button-row">
                            <button type="button" className="button button-outline" disabled={busy} onClick={() => { setJoining(true); setError(""); }}>Mulai Pairing di HP</button>
                            <button type="button" className="button button-outline" disabled={busy} onClick={() => void pairingAction("create")}>Buat Kode di Laptop</button>
                        </div>
                    </>
                )}
                {connectionError && <Notice error>{connectionError}</Notice>}
                {pairHost && busy && <p role="status">Memeriksa server…</p>}
                {pairHost && error && <Notice error>{error}</Notice>}
            </section>}
            <div className={pair || manual ? "grid" : "operation-grid"}>
                {!pairHost && !manual && (
                    <section className="panel">
                        <h2>Periksa tiket</h2>
                        {!joining && !restoring && (
                            <Scanner onScan={scan} prepareScan={pairScanner ? scanTone.prepare : undefined} disabled={busy || !!pair?.waiting} continuous />
                        )}
                        {busy && <p role="status">Memeriksa server…</p>}
                        {error && !joining && <Notice error>{error}</Notice>}
                    </section>
                )}
                {!pairScanner && <section
                    ref={ticketPanel}
                    className="panel pickup-panel"
                    aria-label="Detail pengambilan race pack"
                >
                    {manual && error && <Notice error>{error}</Notice>}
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
                                    <div style={{ gridColumn: "1 / -1" }}>
                                        <dt>NIK</dt>
                                        <dd>{data.nik || "Tidak tersedia"}</dd>
                                    </div>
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
                                    {user?.role === "admin" && !pair && !manual && (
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
                                {manual
                                    ? "Muat ulang halaman untuk melihat status terbaru."
                                    : pair?.waiting
                                    ? "Tiket sudah tidak tersedia. Lewati pemindaian untuk melanjutkan."
                                    : "Hasil pemindaian tampil di sini. Pemindaian saja tidak menandai pengambilan."}
                            </p>
                        </div>
                    )}
                </section>}
            </div>
        </StaffLayout>
    );
}
