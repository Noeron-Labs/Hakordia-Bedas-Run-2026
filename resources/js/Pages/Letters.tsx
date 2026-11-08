import { Download, ArrowUpRight, FileText } from 'lucide-react';
import { PublicLayout } from '../Components/UI';

const letters = [
    {
        title: 'Surat Kuasa Pengambilan Race Pack',
        description: 'Untuk peserta yang pengambilan race pack-nya diwakilkan.',
        file: 'surat-kuasa-pengambilan-race-pack.pdf',
    },
    {
        title: 'Surat Persetujuan Orang Tua',
        description: 'Untuk peserta yang belum berusia 17 tahun pada hari acara.',
        file: 'surat-persetujuan-orang-tua.pdf',
    },
    {
        title: 'Surat Pemberitahuan Perlindungan Data Pribadi',
        description: 'Informasi pengelolaan dan perlindungan data pribadi peserta.',
        file: 'surat-pemberitahuan-perlindungan-data-pribadi.pdf',
    },
];

export default function Letters() {
    return <PublicLayout title="Persuratan">
        <section className="letters-page section">
            <div className="container">
                <div className="letters-heading">
                    <p className="eyebrow">DOKUMEN PESERTA / HAKORDIA 2026</p>
                    <h1>unduh dokumen</h1>
                    <p>Lihat dan unduh surat yang kamu perlukan untuk mengikuti kegiatan.</p>
                </div>
                <div className="letters-grid">
                    {letters.map((letter, index) => {
                        const url = `/documents/${letter.file}`;
                        return <article className="letter-card" key={letter.file}>
                            <div className="letter-card-top">
                                <span className="letter-icon"><FileText size={26} aria-hidden="true" /></span>
                                <span className="eyebrow">0{index + 1} / PDF</span>
                            </div>
                            <h2>{letter.title}</h2>
                            <p>{letter.description}</p>
                            <div className="letter-actions">
                                <a className="button button-outline" href={url} target="_blank" rel="noopener noreferrer" aria-label={`Lihat ${letter.title} (tab baru)`}>
                                    Lihat Surat <ArrowUpRight size={18} aria-hidden="true" />
                                </a>
                                <a className="button" href={url} download aria-label={`Unduh ${letter.title}`}>
                                    Unduh PDF <Download size={18} aria-hidden="true" />
                                </a>
                            </div>
                        </article>;
                    })}
                </div>
                <p className="letters-note">Surat dibuka dalam format PDF di tab baru. Kamu juga dapat mengunduh dan mencetaknya.</p>
            </div>
        </section>
    </PublicLayout>;
}
