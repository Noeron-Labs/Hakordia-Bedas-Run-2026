import { useEffect, useState, useRef } from "react";
import { StaffLayout, Notice, api } from "../Components/UI";
import Scanner from "../Components/Scanner";
type Entry = {
    id: string;
    name: string;
    bib: string;
    activity: string;
    status: string;
};
type State = { current: Entry | null; entries: Entry[] };
export default function Booth({
    booths,
}: {
    booths: { id: number; name: string }[];
}) {
    const [id, setId] = useState(booths[0]?.id || 0);
    const [state, setState] = useState<State>({ current: null, entries: [] });
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const pending = useRef<{ token: string; key: string } | null>(null);
    const load = async () => {
        if (!id) return;
        try {
            setState(await api<State>(`/petugas/booth/${id}/state`));
            setError("");
        } catch (e) {
            setError((e as Error).message);
        }
    };
    useEffect(() => {
        load();
        const t = setInterval(load, 2000);
        return () => clearInterval(t);
    }, [id]);
    async function scan(token: string) {
        setBusy(true);
        if (pending.current?.token !== token)
            pending.current = { token, key: crypto.randomUUID() };
        try {
            await api(`/petugas/booth/${id}/antrean`, {
                token,
                request_key: pending.current.key,
            });
            pending.current = null;
            await load();
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    }
    async function control(command: string, entry?: string) {
        setBusy(true);
        try {
            await api(`/petugas/booth/${id}/kontrol`, { command, entry });
            await load();
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    }
    return (
        <StaffLayout title="Operator Photo Booth">
            {!booths.length ? (
                <Notice>Buat booth melalui panel admin terlebih dahulu.</Notice>
            ) : (
                <>
                    <label className="field">
                        <span>Pilih booth</span>
                        <select
                            value={id}
                            onChange={(e) => {
                                setId(Number(e.target.value));
                                pending.current = null;
                            }}
                        >
                            {booths.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {b.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    {error && <Notice error>{error}</Notice>}
                    {/* <Notice>
                        Scan hanya menambah antrean. Poster berubah setelah
                        perintah operator. Photo booth tidak mengubah
                        pengambilan race pack.
                    </Notice> */}
                    <div className="operation-grid">
                        <section className="panel">
                            <h2>Tambahkan peserta</h2>
                            <Scanner onScan={scan} disabled={busy} />
                        </section>
                        <section className="panel">
                            <span className="eyebrow">SEDANG TAMPIL</span>
                            {state.current ? (
                                <>
                                    <h2>{state.current.name}</h2>
                                    <div className="large-bib">
                                        {state.current.bib}
                                    </div>
                                    <p>{state.current.activity}</p>
                                </>
                            ) : (
                                <h2>Poster utama acara</h2>
                            )}
                            <div className="button-row">
                                <button
                                    className="button"
                                    disabled={busy}
                                    onClick={() => control("next")}
                                >
                                    Peserta Berikutnya
                                </button>
                                <button
                                    className="button button-outline"
                                    disabled={busy}
                                    onClick={() => control("reset")}
                                >
                                    Poster Utama
                                </button>
                            </div>
                        </section>
                    </div>
                    <section className="panel">
                        <h2>Antrean & riwayat terakhir</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Peserta</th>
                                        <th>BIB</th>
                                        <th>Status</th>
                                        <th>Kontrol</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {[...state.entries]
                                        .sort(
                                            (a, b) =>
                                                Number(b.status === "queued") -
                                                Number(a.status === "queued"),
                                        )
                                        .map((e) => (
                                            <tr key={e.id}>
                                                <td>
                                                    {e.name}
                                                    <small>{e.activity}</small>
                                                </td>
                                                <td>{e.bib}</td>
                                                <td>
                                                    {
                                                        {
                                                            queued: "Antrean",
                                                            showing:
                                                                "Sedang tampil",
                                                            done: "Selesai",
                                                        }[e.status]
                                                    }
                                                </td>
                                                <td>
                                                    <div className="row-actions">
                                                        <button
                                                            disabled={busy}
                                                            onClick={() =>
                                                                control(
                                                                    "show",
                                                                    e.id,
                                                                )
                                                            }
                                                        >
                                                            {e.status === "done"
                                                                ? "Tampilkan Ulang"
                                                                : "Tampilkan"}
                                                        </button>
                                                        {e.status ===
                                                            "queued" && (
                                                            <button
                                                                disabled={busy}
                                                                onClick={() =>
                                                                    control(
                                                                        "remove",
                                                                        e.id,
                                                                    )
                                                                }
                                                            >
                                                                Hapus
                                                            </button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                </tbody>
                            </table>
                            {!state.entries.length && (
                                <p className="empty">Antrean masih kosong.</p>
                            )}
                        </div>
                    </section>
                </>
            )}
        </StaffLayout>
    );
}
