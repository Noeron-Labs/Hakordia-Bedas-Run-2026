import { useState } from "react";
import { PublicLayout, Notice, Link } from "../Components/UI";
import { Download, CheckCircle2 } from "lucide-react";
export type TicketProps = {
    ticket: { name: string; bib: string; activity: string; status: string };
    access: string;
    race_pack_info?: string;
    qr_code?: string;
};
export default function Ticket(props: TicketProps) {
    return <PublicLayout title="Tiket Peserta"><TicketContent {...props}/></PublicLayout>;
}
export function TicketContent({ ticket, access, race_pack_info, qr_code, participant_role }: TicketProps & { participant_role?: string }) {
    const [copyStatus, setCopyStatus] = useState("");
    return (
            <section className="ticket-page">
                <div className="ticket-success">
                    <CheckCircle2 />
                    {participant_role ? <h2>{participant_role}</h2> : <h1>
                        {ticket.status === "valid"
                            ? "Sampai jumpa di garis start!"
                            : "Tiket tidak berlaku"}
                    </h1>}
                    <p>Simpan tautan rahasia halaman ini dan unduh tiketmu.</p>
                </div>
                <article className="digital-ticket">
                    <img
                        className="ticket-logo"
                        src="/assets/logo.webp"
                        alt="HAKORDIA BEDAS RUN 2026"
                    />
                    <span className="badge badge-green">
                        TIKET PESERTA · GRATIS
                    </span>
                    <h2>{ticket.name}</h2>
                    <div className="ticket-bib" style={{ fontSize: `min(78px, ${170 / ticket.bib.length}cqw)` }}>{ticket.bib}</div>
                    <strong>{ticket.activity}</strong>
                    {ticket.status === "valid" && (
                        <img
                            className="ticket-qr"
                            src={`/tiket/${access}/qr`}
                            alt="QR tiket peserta untuk race pack dan photo booth"
                        />
                    )}
                    <div className="ticket-perf" />
                    <p>
                        <strong>12 Desember 2026 · 05.00 WIB</strong>
                        <br />
                        Dome Bale Rame, Kabupaten Bandung
                    </p>
                </article>
                {ticket.status === "valid" && (
                    <a className="button" href={`/tiket/${access}/unduh`}>
                        <Download size={19} /> Unduh Tiket PNG
                    </a>
                )}
                {qr_code && (
                    <details className="manual-code">
                        <summary>
                            Kode manual jika kamera petugas tidak tersedia
                        </summary>
                        <label className="field">
                            <span>Kode QR untuk petugas</span>
                            <input
                                readOnly
                                value={qr_code}
                                onFocus={(e) => e.target.select()}
                            />
                        </label>
                        <button
                            className="button button-outline button-small"
                            onClick={async () => {
                                try {
                                    await navigator.clipboard.writeText(
                                        qr_code,
                                    );
                                    setCopyStatus("Kode disalin.");
                                } catch {
                                    setCopyStatus(
                                        "Pilih kode lalu salin secara manual.",
                                    );
                                }
                            }}
                        >
                            Salin Kode
                        </button>
                        <p role="status">{copyStatus}</p>
                    </details>
                )}
                <Notice>
                    Simpan tiket ini. Tiket juga dapat dibuka kembali melalui halaman Cek Tiket menggunakan NIK. QR
                    yang sama digunakan untuk race pack dan photo booth.
                </Notice>
                <h3>Pengambilan race pack</h3>
                <p>
                    {race_pack_info ||
                        "Jadwal dan lokasi belum diumumkan. Pantau informasi resmi di beranda."}
                </p>
                <Link href="/">Kembali ke Beranda →</Link>
            </section>
    );
}
