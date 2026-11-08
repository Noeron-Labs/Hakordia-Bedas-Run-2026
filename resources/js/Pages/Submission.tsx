import { PublicLayout, Link, wib } from "../Components/UI";
import { Clock3, CheckCircle2, XCircle } from "lucide-react";

export default function Submission({
    submission,
    ticket_url,
    members = [],
}: {
    members?: {
        name: string;
        role: string;
        ticket_url: string | null;
        qr_url: string | null;
        bib: string | null;
    }[];
    submission: {
        id: string;
        status: string;
        cancelled?: boolean;
        created_at: string;
        rejection_reason: string | null;
    };
    ticket_url: string | null;
}) {
    const Icon =
        submission.cancelled ? XCircle : submission.status === "valid"
            ? CheckCircle2
            : submission.status === "rejected"
              ? XCircle
              : Clock3;
    return (
        <PublicLayout title="Hasil Pendaftaran">
            <section className="container submission-result">
                <img
                    src="/assets/logo.webp"
                    width="210"
                    height="58"
                    alt="HAKORDIA BEDAS RUN 2026"
                />
                <Icon size={48} aria-hidden="true" />
                <h1>
                    {submission.cancelled ? "Pendaftaran Dibatalkan" : submission.status === "valid"
                        ? "Pendaftaran Valid"
                        : submission.status === "rejected"
                          ? "Pendaftaran Ditolak"
                          : "Pendaftaran berhasil dikirim"}
                </h1>
                <p>
                    {submission.cancelled ? "Pendaftaran dibatalkan oleh panitia. Tiket dan QR tidak berlaku. Hubungi panitia untuk informasi lebih lanjut." : submission.status === "pending"
                        ? "Data Anda sedang menunggu validasi admin. Tiket dan QR akan tersedia setelah dinyatakan valid."
                        : submission.status === "valid"
                          ? "Data Anda sudah divalidasi admin. Tiket siap digunakan."
                          : submission.rejection_reason}
                </p>
                <small>Dikirim {wib(submission.created_at)}</small>
                {members.length > 1 && (
                    <div className="submission-tickets">
                        {members.map((member) => (
                            <article className="panel" key={member.role}>
                                <span className="eyebrow">{member.role}</span>
                                <h2>{member.name}</h2>
                                {member.bib && <strong>{member.bib}</strong>}
                                {member.qr_url && (
                                    <img
                                        src={member.qr_url}
                                        width="240"
                                        height="240"
                                        alt={`QR tiket ${member.role.toLowerCase()}`}
                                    />
                                )}
                                <p>
                                    {member.ticket_url ? (
                                        <Link
                                            className="button"
                                            href={member.ticket_url}
                                        >
                                            Buka & Unduh Tiket
                                        </Link>
                                    ) : (
                                        submission.cancelled ? "Tiket dan QR tidak berlaku." : "Tiket dan QR belum diterbitkan."
                                    )}
                                </p>
                            </article>
                        ))}
                    </div>
                )}
                <div className="submission-actions">
                    {members.length < 2 && ticket_url && (
                        <Link className="button" href={ticket_url}>
                            Lihat Tiket
                        </Link>
                    )}
                    <Link className="button button-outline" href="/cek-tiket">
                        Cek Tiket dengan NIK
                    </Link>
                </div>
                <Link href="/">Kembali ke Beranda →</Link>
            </section>
        </PublicLayout>
    );
}
