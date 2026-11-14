import { useEffect, useRef, useState } from "react";
import { PublicLayout, ArrowUpRight, ArrowRight } from "../Components/UI";
import {
    CalendarDays,
    MapPin,
    Ticket,
    Medal,
    Shirt,
    ChevronDown,
    ArrowDown,
    Check,
    Package,
    Flag,
    ShoppingBag,
    ZoomIn,
    MessageCircle,
} from "lucide-react";
import {
    RegistrationCountdown,
    RegistrationLink,
} from "../Components/Registration";
import type { Option } from "../lib/registration";
import { eventRoutes } from "../lib/eventRoutes";
import HeroVideo from "../Components/HeroVideo";
import "../../css/landing.css";
import { watchStory } from "../lib/storyMotion";
import { prepareLanding } from "../lib/landingLoad";

type Settings = {
    hero_video_enabled?: boolean;
    announcement?: string;
    contacts?: { name: string; whatsapp: string | null }[];
    race_pack_info?: string;
    race_pack_invitation_info?: string;
    faqs: { question: string; answer: string }[];
};
const supportingLogos = [
    {
        file: "logo-kabupaten-bandung.webp",
        name: "Pemerintah Kabupaten Bandung",
        width: 351,
        height: 320,
    },
    {
        file: "logo-kpk.webp",
        name: "Komisi Pemberantasan Korupsi",
        width: 640,
        height: 187,
    },
    {
        file: "logo-inspektorat.webp",
        name: "Inspektorat Daerah Kabupaten Bandung",
        width: 300,
        height: 320,
    },
    {
        file: "logo-bedas.webp",
        name: "Bandung Lebih BEDAS",
        width: 640,
        height: 261,
    },
];
export default function Home({
    settings,
}: {
    settings: Settings;
    options: Option[];
    server_time: string;
}) {
    const story = useRef<HTMLDivElement>(null);
    const [jersey, setJersey] = useState<"5k" | "2k">("5k");
    const [route, setRoute] = useState<keyof typeof eventRoutes>("5k");
    const selectedRoute = eventRoutes[route];
    useEffect(() => {
        const stopMotion = watchStory(story.current);
        const stopLoading = prepareLanding(story.current);
        return () => {
            stopLoading();
            stopMotion();
        };
    }, []);

    return (
        <PublicLayout title="Kegiatan & Race Kit" landing>
            <div className="landing-story" ref={story}>
                <section
                    className="story-scene story-intro"
                    id="tentang"
                    data-scene="tentang"
                    data-parallax
                    aria-labelledby="event-title"
                >
                    <HeroVideo enabled={settings.hero_video_enabled ?? true} />
                    <div className="story-intro-layout">
                        <div className="story-intro-copy">
                            <div className="story-hero-caption">
                                <span data-reveal className="story-kicker">
                                    HARI ANTIKORUPSI SEDUNIA 2026
                                </span>
                                <p className="story-hero-tagline">
                                    BERANTAS KORUPSI UNTUK NEGERI
                                </p>
                            </div>
                            <h1 id="event-title">
                                <span className="sr-only">
                                    HAKORDIA BEDAS RUN 2026
                                </span>
                                <img
                                    src="/assets/logo.webp"
                                    alt=""
                                    width="720"
                                    height="200"
                                    fetchPriority="high"
                                />
                            </h1>
                            <div className="story-hero-registration">
                                <RegistrationCountdown />
                            </div>
                        </div>
                    </div>
                    <img
                        className="story-ribbon"
                        src="/assets/ribbon.webp"
                        alt=""
                        width="1400"
                        height="100"
                    />
                </section>

                <section
                    className="story-scene story-about"
                    id="hakordia"
                    data-scene="hakordia"
                    aria-labelledby="hakordia-title"
                >
                    <div className="story-about-grid">
                        <div data-reveal className="story-about-visual">
                            <img
                                src="/assets/hakordia-2026.webp"
                                alt="Hari Antikorupsi Sedunia 2026 — Berantas Korupsi untuk Negeri"
                                width="960"
                                height="355"
                                loading="lazy"
                            />
                        </div>
                        <div className="story-about-copy">
                            <h2 data-reveal id="hakordia-title">
                                MENGENAL HAKORDIA
                            </h2>
                            <p data-reveal>
                                <strong>HAKORDIA</strong> adalah{" "}
                                <strong>Hari Antikorupsi Sedunia</strong> yang
                                diperingati setiap <strong>9 Desember.</strong>{" "}
                                Peringatan ini menjadi pengingat bagi kita semua
                                untuk menolak korupsi, menjunjung kejujuran, dan
                                menerapkan nilai integritas dalam kehidupan
                                sehari-hari.
                            </p>
                            <p data-reveal>
                                Sebagai bagian dari peringatan tersebut,
                                Inspektorat Daerah Kabupaten Bandung
                                menyelenggarakan{" "}
                                <strong>HAKORDIA BEDAS RUN,</strong> kegiatan
                                olahraga yang mengajak masyarakat ikut
                                menyuarakan semangat antikorupsi melalui lari
                                dan jalan bersama.
                            </p>
                            <p data-reveal>
                                <strong>HAKORDIA BEDAS RUN </strong>telah sukses
                                diselenggarakan pada <strong>2025</strong> dan
                                kembali hadir pada <strong>2026</strong>.
                                Melanjutkan keberhasilan tahun sebelumnya,
                                kegiatan ini mempertemukan masyarakat umum,
                                komunitas lari, ASN, serta peserta penyandang
                                disabilitas dalam satu semangat: bergerak
                                bersama untuk Kabupaten Bandung yang
                                berintegritas.
                            </p>
                            <p data-reveal>
                                Melalui{" "}
                                <strong>HAKORDIA BEDAS RUN 2026, </strong>
                                peringatan Hari Antikorupsi Sedunia menjadi
                                kesempatan untuk berolahraga sekaligus
                                menyuarakan komitmen bersama melawan korupsi.
                                Setiap langkah membawa pesan yang sama:
                                menjunjung tinggi kejujuran, menolak korupsi,
                                dan membangun Kabupaten Bandung yang
                                berintegritas.
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    className="story-scene story-timeline"
                    id="timeline"
                    data-scene="timeline"
                    aria-labelledby="timeline-title"
                >
                    <div className="story-section-top">
                        <div>
                            <span data-reveal className="story-kicker">
                                SAVE THE DATE
                            </span>
                            <h2 data-reveal id="timeline-title">
                                EVENT TIMELINE
                            </h2>
                        </div>
                    </div>
                    <ol className="story-timeline-list">
                        <li data-reveal>
                            <span className="story-timeline-marker">
                                <CalendarDays size={22} />
                            </span>
                            <span className="story-timeline-phase">
                                01 / REGISTRATION
                            </span>
                            <h3>Pendaftaran Gratis</h3>
                            <p>
                                Pendaftaran dibuka secara bertahap sesuai jadwal
                                setiap batch. Kuota peserta terbatas.
                            </p>
                        </li>
                        <li data-reveal>
                            <span className="story-timeline-marker">
                                <Package size={22} />
                            </span>
                            <span className="story-timeline-phase">
                                02 / RACE PACK COLLECTION
                            </span>
                            <h3>Peserta Undangan</h3>
                            <p>
                                {settings.race_pack_invitation_info ||
                                    "Jadwal dan lokasi akan diumumkan panitia."}
                            </p>
                        </li>
                        <li data-reveal>
                            <span className="story-timeline-marker">
                                <Package size={22} />
                            </span>
                            <span className="story-timeline-phase">
                                03 / RACE PACK COLLECTION
                            </span>
                            <h3>Peserta Umum</h3>
                            <p>
                                {settings.race_pack_info ||
                                    "Jadwal dan lokasi akan diumumkan panitia."}
                            </p>
                        </li>
                        <li data-reveal>
                            <span className="story-timeline-marker">
                                <Flag size={22} />
                            </span>
                            <span className="story-timeline-phase">
                                04 / EVENT DAY
                            </span>
                            <h3>
                                <time dateTime="2026-12-12">
                                    12 Desember 2026
                                </time>
                            </h3>
                            {/* <p>
                                <ul className="story-timeline-schedule">
                                    <li className="story-timeline-event">06.00 WIB — Flag-off 5K</li>
                                    <li className="story-timeline-event">06.15 WIB — Flag-off 2K & Parade Integrity Walk 2K</li>
                                </ul>
                            </p> */}
                            <p>
                                06.00 WIB — Flag-off 5K
                                <br />
                                06.15 WIB — Flag-off 2K & Parade Integrity Walk
                                2K
                            </p>
                            <a
                                className="story-location"
                                href="https://www.google.com/maps/search/?api=1&query=Dome+Bale+Rame+Kabupaten+Bandung"
                                target="_blank"
                                rel="noreferrer"
                            >
                                <MapPin size={18} />
                                Dome Bale Rame, Kabupaten Bandung{" "}
                                <ArrowUpRight size={16} />
                            </a>
                        </li>
                    </ol>
                </section>

                <section
                    className="story-scene story-run"
                    id="aktivitas"
                    data-scene="aktivitas"
                    data-parallax
                    aria-labelledby="run-title"
                >
                    <div className="story-scene-grid">
                        <div className="story-copy">
                            <span data-reveal className="story-kicker">
                                01 / KEGIATAN
                            </span>
                            <h2
                                data-reveal
                                id="run-title"
                                aria-label="Fun Run 5K"
                                className="story-activity-heading"
                            >
                                <span className="story-distance">5K</span>
                                <span className="story-activity-name">
                                    FUN
                                    <br />
                                    RUN
                                </span>
                            </h2>
                            <p>Fun Run untuk seluruh elemen masyarakat</p>
                            <div className="story-audience">
                                <span>Jalur peserta</span>
                                <strong>Umum & Undangan</strong>
                            </div>
                            <ul className="story-benefits">
                                <li data-reveal>
                                    <Shirt size={18} />
                                    Jersey
                                </li>
                                <li data-reveal>
                                    <Medal size={18} />
                                    Medali finisher
                                </li>
                                <li data-reveal>
                                    <Ticket size={18} />
                                    BIB
                                </li>
                            </ul>
                            <RegistrationLink className="button">
                                Daftar 5K <ArrowUpRight size={18} />
                            </RegistrationLink>
                            <br />
                            <a
                                href="#rute"
                                onClick={() => setRoute("5k")}
                                className="story-link story-route-jump"
                            >
                                Lihat rute lari <ArrowDown size={16} />
                            </a>
                        </div>
                        <div className="story-visual story-run-visual">
                            <img
                                className="story-subject"
                                src="/assets/mascot-sprint.webp"
                                alt="Maskot berlari untuk kegiatan Fun Run 5K"
                                width="800"
                                height="1229"
                                loading="lazy"
                            />
                            <span className="story-image-caption">
                                FUN RUN · 5K
                            </span>
                        </div>
                    </div>
                </section>

                <section
                    className="story-scene story-inclusive"
                    id="inklusif"
                    data-scene="inklusif"
                    data-parallax
                    aria-labelledby="inclusive-title"
                >
                    <div className="story-scene-grid">
                        <div className="story-copy">
                            <span data-reveal className="story-kicker">
                                02 / KEGIATAN
                            </span>
                            <h2
                                data-reveal
                                id="inclusive-title"
                                aria-label="Inclusive Walk 2K"
                                className="story-activity-heading"
                            >
                                <span className="story-distance">2K</span>
                                <span className="story-activity-name">
                                    INCLUSIVE
                                    <br />
                                    WALK
                                </span>
                            </h2>
                            <p>
                                Kegiatan lari dan jalan santai sejauh
                                <br />2 km bagi penyandang disabilitas bersama
                                pendamping, untuk merayakan kebersamaan dan
                                semangat kesetaraan.
                            </p>
                            <div className="story-audience">
                                <span>Jalur peserta</span>
                                <strong>Khusus Peserta Undangan</strong>
                            </div>
                            <ul className="story-benefits">
                                <li data-reveal>
                                    <Shirt size={18} />
                                    Jersey
                                </li>
                                <li data-reveal>
                                    <Medal size={18} />
                                    Medali finisher
                                </li>
                                <li data-reveal>
                                    <Ticket size={18} />
                                    BIB
                                </li>
                            </ul>
                            <a
                                href="#rute"
                                onClick={() => setRoute("2k")}
                                className="story-link"
                            >
                                Lihat rute 2K <ArrowDown size={16} />
                            </a>
                        </div>
                        <div className="story-visual story-inclusive-visual">
                            <img
                                className="story-subject"
                                src="/assets/mascot-wave.webp"
                                alt="Maskot kegiatan Inclusive Walk 2K"
                                width="800"
                                height="1229"
                                loading="lazy"
                            />
                            <span className="story-image-caption">
                                INCLUSIVE WALK · 2K
                            </span>
                        </div>
                    </div>
                </section>

                <section
                    className="story-scene story-parade"
                    id="parade"
                    data-scene="parade"
                    data-parallax
                    aria-labelledby="parade-title"
                >
                    <div className="story-parade-heading">
                        <span data-reveal className="story-kicker">
                            03 / KEGIATAN
                        </span>
                        <h2 data-reveal id="parade-title">
                            INTEGRITY PARADE
                        </h2>
                        <p>Jalan bersama membawa pesan antikorupsi.</p>
                        <div className="story-audience">
                            <span>Jalur peserta</span>
                            <strong>Khusus Peserta Undangan</strong>
                        </div>
                        <a
                            href="#rute"
                            onClick={() => setRoute("2k")}
                            className="story-link"
                        >
                            Lihat rute Parade <ArrowDown size={16} />
                        </a>
                    </div>
                    <div className="story-visual story-parade-visual">
                        <img
                            className="story-parade-left"
                            src="/assets/mascot-wave.webp"
                            alt=""
                            width="800"
                            height="1229"
                            loading="lazy"
                        />
                        <img
                            className="story-subject"
                            src="/assets/mascot-cheer.webp"
                            alt="Maskot menyambut peserta Integrity Parade"
                            width="700"
                            height="1076"
                            loading="lazy"
                        />
                        <img
                            className="story-parade-right"
                            src="/assets/mascot-sprint.webp"
                            alt=""
                            width="800"
                            height="1229"
                            loading="lazy"
                        />
                    </div>
                    <img
                        className="story-ribbon"
                        src="/assets/ribbon.webp"
                        alt=""
                        width="1400"
                        height="100"
                        loading="lazy"
                    />
                </section>

                <section
                    className="story-scene story-route"
                    id="rute"
                    data-scene="rute"
                    aria-labelledby="route-title"
                >
                    <div className="story-section-top">
                        <div>
                            <span data-reveal className="story-kicker">
                                KENALI JALURNYA
                            </span>
                            <h2 data-reveal id="route-title">
                                RUTE KEGIATAN
                            </h2>
                        </div>
                        <span className="story-route-distance">
                            <MapPin size={20} aria-hidden="true" />
                            <span>
                                <strong>{selectedRoute.distance}</strong>
                            </span>
                        </span>
                    </div>
                    <fieldset className="story-route-picker">
                        <legend className="sr-only">Pilih rute kegiatan</legend>
                        {(
                            Object.keys(
                                eventRoutes,
                            ) as (keyof typeof eventRoutes)[]
                        ).map((key) => (
                            <label key={key}>
                                <input
                                    type="radio"
                                    name="event-route"
                                    value={key}
                                    checked={route === key}
                                    onChange={() => setRoute(key)}
                                    aria-controls="event-route-map"
                                />
                                <span>{eventRoutes[key].label}</span>
                            </label>
                        ))}
                    </fieldset>
                    <figure className="story-route-card" id="event-route-map">
                        <a
                            className="story-route-image-link"
                            href={selectedRoute.image}
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label={`Perbesar gambar rute ${selectedRoute.label} (tab baru)`}
                        >
                            <img
                                key={route}
                                src={selectedRoute.preview}
                                srcSet={selectedRoute.srcSet}
                                sizes="(max-width: 700px) calc(100vw - 34px), (max-width: 1454px) calc(88vw - 2px), 1278px"
                                alt={`Peta rute ${selectedRoute.label}, menampilkan jalur, start/finish, dan titik layanan kegiatan.`}
                                width="6188"
                                height="3375"
                                loading="lazy"
                                decoding="async"
                            />
                        </a>
                        <figcaption className="story-route-caption">
                            <p>
                                Ketuk peta untuk membuka ukuran penuh. Cubit
                                layar untuk melihat detailnya.
                            </p>
                            <a
                                className="story-link"
                                href={selectedRoute.image}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <ZoomIn size={18} aria-hidden="true" /> Perbesar
                                peta <span className="sr-only">(tab baru)</span>
                            </a>
                        </figcaption>
                    </figure>
                </section>

                <section
                    className="story-scene story-kit"
                    id="race-kit"
                    data-scene="race-kit"
                    data-parallax
                    aria-labelledby="kit-title"
                >
                    <div className="story-section-top">
                        <div>
                            <span data-reveal className="story-kicker">
                                UNTUK PESERTA 5K & 2K
                            </span>
                            <h2 data-reveal id="kit-title">
                                PARTICIPANT BENEFITS
                            </h2>
                        </div>
                    </div>
                    <div className="story-kit-gallery">
                        <figure data-reveal className="story-kit-jersey">
                            <h3>
                                Official <span>Jersey</span>
                            </h3>
                            <figcaption>
                                <Shirt size={22} aria-hidden="true" />
                                <span
                                    className="story-jersey-options"
                                    aria-label="Lihat desain jersey"
                                >
                                    {(["5k", "2k"] as const).map((category) => (
                                        <button
                                            key={category}
                                            type="button"
                                            aria-pressed={jersey === category}
                                            onClick={() => setJersey(category)}
                                        >
                                            {category.toUpperCase()}
                                        </button>
                                    ))}
                                </span>
                            </figcaption>
                            <div className="story-kit-product">
                                <img
                                    key={jersey}
                                    src={`/assets/jersey-${jersey === "5k" ? "2k" : "5k"}.webp`}
                                    alt={`Desain jersey resmi ${jersey.toUpperCase()}, tampak depan dan belakang`}
                                    width={jersey === "5k" ? 502 : 508}
                                    height={jersey === "5k" ? 497 : 491}
                                    loading="lazy"
                                />
                            </div>
                        </figure>
                        <figure data-reveal className="story-kit-medal">
                            <h3>
                                Finisher <span>Medal</span>
                            </h3>
                            <figcaption>
                                <Medal size={22} aria-hidden="true" />
                            </figcaption>
                            <div className="story-kit-product">
                                <img
                                    src="/assets/medal-full.webp"
                                    alt="Desain lengkap medali finisher HAKORDIA BEDAS RUN 2026 beserta tali"
                                    width="806"
                                    height="1600"
                                    loading="lazy"
                                />
                            </div>
                        </figure>
                        <figure data-reveal className="story-kit-medal">
                            <h3>
                                Drawstring <span>Bag</span>
                            </h3>
                            <figcaption>
                                <ShoppingBag size={22} aria-hidden="true" />
                            </figcaption>
                            <div className="story-kit-product">
                                <img
                                    src="/assets/goodie-bag.webp"
                                    alt="Desain goodie bag resmi HAKORDIA BEDAS RUN 2026"
                                    width="760"
                                    height="676"
                                    loading="lazy"
                                />
                            </div>
                        </figure>
                        <figure data-reveal className="story-kit-bib">
                            <h3>
                                Nomor <span>BIB</span>
                            </h3>
                            <figcaption>
                                <Ticket size={22} aria-hidden="true" />
                            </figcaption>
                            <div className="story-kit-product">
                                <img
                                    src="/assets/bib-benefit-5k.webp"
                                    alt="Contoh desain nomor BIB resmi peserta 5K"
                                    width="900"
                                    height="636"
                                    loading="lazy"
                                    decoding="async"
                                />
                                <img
                                    src="/assets/bib-benefit-2k.webp"
                                    alt="Contoh desain nomor BIB resmi peserta 2K"
                                    width="900"
                                    height="636"
                                    loading="lazy"
                                    decoding="async"
                                />
                            </div>
                        </figure>
                    </div>
                    <div className="story-kit-footer">
                        <a href="#timeline" className="story-link">
                            Race Pack Collection <ArrowRight size={18} />
                        </a>
                    </div>
                </section>

                <section
                    className="story-scene story-guide"
                    id="panduan"
                    data-scene="panduan"
                    data-parallax
                    aria-labelledby="guide-title"
                >
                    <div className="story-guide-heading">
                        <span data-reveal className="story-kicker">
                            PENDAFTARAN & RACE PACK COLLECTION
                        </span>
                        <h2 data-reveal id="guide-title">
                            PANDUAN PENDAFTARAN
                        </h2>
                    </div>
                    <div className="story-guide-grid">
                        <div className="story-guide-art story-visual">
                            <img
                                className="story-subject"
                                src="/assets/mascot-cheer.webp"
                                alt="Maskot siap menyambut peserta"
                                width="700"
                                height="1076"
                                loading="lazy"
                            />
                        </div>
                        <div>
                            <ol className="story-steps">
                                <li data-reveal>
                                    <span>01</span>
                                    <div>
                                        <h3>Pilih Kategori Pendaftaran</h3>
                                        <p>
                                            Peserta umum dapat mendaftar
                                            kategori 5K sesuai jadwal batch yang
                                            dibuka.
                                            <br />
                                            Peserta undangan mendaftar melalui
                                            tautan khusus yang diberikan
                                            panitia.
                                        </p>
                                    </div>
                                </li>
                                <li data-reveal>
                                    <span>02</span>
                                    <div>
                                        <h3>Lengkapi & konfirmasi Data</h3>
                                        <p>
                                            Isi formulir dengan NIK dan nomor
                                            WhatsApp aktif.
                                            <br />
                                            Pastikan seluruh data sudah benar,
                                            lalu setujui pernyataan untuk
                                            menyelesaikan pendaftaran.
                                        </p>
                                    </div>
                                </li>
                                <li data-reveal>
                                    <span>03</span>
                                    <div>
                                        <h3>Cek Status & Simpan Tiket</h3>
                                        <p>
                                            Periksa status pendaftaranmu.
                                            <br />
                                            Setelah terkonfirmasi, simpan tiket
                                            beserta kode QR untuk ditunjukkan
                                            saat pengambilan race pack.
                                        </p>
                                    </div>
                                </li>
                            </ol>
                            <a
                                href="#timeline"
                                className="story-link story-race-pack"
                            >
                                Timeline & Race Pack Collection{" "}
                                <ArrowRight size={18} />
                            </a>
                            <RegistrationLink className="button">
                                Daftar Gratis <ArrowUpRight size={18} />
                            </RegistrationLink>
                        </div>
                    </div>
                </section>

                <section
                    className="story-scene story-faq"
                    id="faq"
                    data-scene="faq"
                    aria-labelledby="faq-title"
                >
                    <div className="story-faq-layout">
                        <div>
                            <span data-reveal className="story-kicker">
                                INFORMASI PESERTA
                            </span>
                            <h2 data-reveal id="faq-title">
                                TANYA
                                <br />
                                JAWAB
                            </h2>
                            <div className="story-contact">
                                <span className="text-sm">
                                    Informasi selengkapnya akan diumumkan
                                    melalui akun Instagram resmi
                                    <br />
                                    <a
                                        href="https://www.instagram.com/hakordiabedasrun/"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="font-bold"
                                    >
                                        @hakordiabedasrun
                                    </a>
                                </span>
                                {/* <strong>Hubungi panitia</strong> */}
                                {/* {settings.contacts?.length ? (
                                    settings.contacts.map((contact, index) => (
                                        <div
                                            className="story-contact-row"
                                            key={index}
                                        >
                                            <span>{contact.name}</span>
                                            {contact.whatsapp && (
                                                <a
                                                    className="button button-small button-outline"
                                                    href={`https://wa.me/${contact.whatsapp}`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    aria-label={`Hubungi ${contact.name} melalui WhatsApp`}
                                                >
                                                    <MessageCircle
                                                        size={17}
                                                        aria-hidden="true"
                                                    />
                                                    WhatsApp
                                                </a>
                                            )}
                                        </div>
                                    ))
                                ) : (
                                    <p>Kontak resmi akan diumumkan.</p>
                                )} */}
                            </div>
                        </div>
                        <div className="faq-list">
                            {(settings.faqs || []).map((faq, index) => (
                                <details data-reveal key={index}>
                                    <summary>
                                        {faq.question}
                                        <ChevronDown size={19} />
                                    </summary>
                                    <p>{faq.answer}</p>
                                </details>
                            ))}
                            {!settings.faqs?.length && (
                                <p>FAQ belum tersedia.</p>
                            )}
                        </div>
                    </div>
                    {settings.announcement && (
                        <aside className="story-announcement">
                            <strong>Pengumuman</strong>
                            <p>{settings.announcement}</p>
                        </aside>
                    )}
                    <a href="#tentang" className="story-link story-back">
                        Kembali ke atas <ArrowUpRight size={18} />
                    </a>
                </section>
                <section
                    className="story-scene story-powered"
                    id="powered-by"
                    data-scene="powered-by"
                    aria-labelledby="powered-title"
                >
                    <h2 data-reveal id="powered-title">
                        POWERED BY
                    </h2>
                    <img
                        data-reveal
                        className="story-powered-main"
                        src="/assets/hakordia-2026.webp"
                        alt="Hari Antikorupsi Sedunia 2026"
                        width="960"
                        height="355"
                        loading="lazy"
                    />
                    <ol
                        className="story-powered-logos"
                        aria-label="Logo pendukung dari kiri ke kanan"
                    >
                        {supportingLogos.map((logo) => (
                            <li data-reveal key={logo.file}>
                                <img
                                    src={`/assets/${logo.file}`}
                                    alt={logo.name}
                                    width={logo.width}
                                    height={logo.height}
                                    loading="lazy"
                                />
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        </PublicLayout>
    );
}
