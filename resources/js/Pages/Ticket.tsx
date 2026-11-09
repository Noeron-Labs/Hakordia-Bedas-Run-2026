import { useRef, useState } from "react";
import { PublicLayout, Notice, Link } from "../Components/UI";
import { Download, CheckCircle2 } from "lucide-react";
import { downloadTicketImage } from "../lib/downloadTicketImage";
export type TicketProps = {
    ticket: { name: string; bib: string; activity: string; batch: string; status: string };
    access: string;
    race_pack_info?: string | null;
    qr_code?: string;
};
export default function Ticket(props: TicketProps) {
    return <PublicLayout title="Tiket Peserta"><TicketContent key={props.access} {...props}/></PublicLayout>;
}
export function TicketContent({ ticket, access, race_pack_info, qr_code, participant_role }: TicketProps & { participant_role?: string }) {
    const [copyStatus, setCopyStatus] = useState("");
    const image = useRef<HTMLImageElement>(null);
    const [imageReady, setImageReady] = useState(false);
    const [imageFailed, setImageFailed] = useState(false);
    const [downloading, setDownloading] = useState(false);
    const [downloadError, setDownloadError] = useState("");
    const download = async () => {
        if (!image.current || !imageReady || downloading) return;
        setDownloading(true);
        setDownloadError("");
        try {
            await downloadTicketImage(image.current, `tiket-${ticket.bib.replaceAll(" ", "-")}.png`);
        } catch {
            setDownloadError("Unduhan belum berhasil. Coba kembali atau simpan gambar tiket melalui menu browser.");
        } finally {
            setDownloading(false);
        }
    };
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
                    {ticket.status === "valid" ? <>
                        {!imageFailed && <img
                            ref={image}
                            className="digital-ticket-image"
                            src={`/tiket/${access}/gambar`}
                            alt={`Tiket HAKORDIA BEDAS RUN 2026 milik ${ticket.name}`}
                            width="1000"
                            onLoad={() => setImageReady(true)}
                            onError={() => { setImageFailed(true); setImageReady(false); }}
                        />}
                        <div className="sr-only">
                            <h2>{ticket.name}</h2>
                            <p>Nomor BIB {ticket.bib} · {ticket.activity}</p>
                            <p>Batch pendaftaran {ticket.batch || "Informasi batch belum tersedia"}</p>
                            <h3>Pengambilan race pack</h3>
                            <p>{race_pack_info || "Jadwal dan lokasi race pack collection belum diumumkan."}</p>
                            <h3>Hari acara</h3>
                            <p>12 Desember 2026 · 05.00 WIB · Dome Bale Rame, Kabupaten Bandung</p>
                        </div>
                    </> : <div className="ticket-invalid"><h2>{ticket.name}</h2><strong>{ticket.bib}</strong><p>Tiket ini tidak berlaku. Hubungi panitia.</p></div>}
                </article>
                {imageFailed && <Notice error>Gambar tiket belum dapat dimuat. Muat ulang halaman untuk mencoba kembali.</Notice>}
                {ticket.status === "valid" && (
                    <button type="button" className="button" disabled={!imageReady || downloading} onClick={download}>
                        <Download size={19} aria-hidden="true" /> {downloading ? "Menyiapkan unduhan…" : "Unduh Tiket PNG"}
                    </button>
                )}
                {downloadError && <p className="field-error" role="alert">{downloadError}</p>}
                {qr_code && ticket.status === "valid" && (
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
                <Link href="/">Kembali ke Beranda →</Link>
            </section>
    );
}
