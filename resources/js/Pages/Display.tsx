import { useState, useEffect, useLayoutEffect, useRef } from "react";
import { Head, api } from "../Components/UI";

type Poster = {
    name: string;
    bib: string;
    activity_id: number;
    activity: string;
};
const templates: Record<number, string> = {
    1: "/assets/photobooth-monitor-5k.webp",
    2: "/assets/photobooth-monitor-2k.webp",
    3: "/assets/photobooth-monitor-2k.webp",
};

export default function Display({
    token,
    booth_name,
}: {
    token: string;
    booth_name: string;
}) {
    const [current, setCurrent] = useState<Poster | null>(null);
    const [error, setError] = useState("");
    const nameRef = useRef<HTMLHeadingElement>(null);
    const template = current ? templates[current.activity_id] : undefined;
    useEffect(() => {
        let mounted = true;
        let timer: ReturnType<typeof setTimeout>;
        const load = async () => {
            try {
                const state = await api<{ current: Poster | null }>(
                    `/display/${token}/state`,
                );
                if (mounted) {
                    setCurrent(state.current);
                    setError("");
                }
            } catch {
                if (mounted) {
                    setCurrent(null);
                    setError(
                        "Koneksi display terputus. Menunggu verifikasi server…",
                    );
                }
            } finally {
                if (mounted) timer = setTimeout(load, 1000);
            }
        };
        load();
        return () => {
            mounted = false;
            clearTimeout(timer);
        };
    }, [token]);
    useLayoutEffect(() => {
        const name = nameRef.current;
        const box = name?.parentElement;
        if (!name || !box) return;
        let mounted = true;
        const fit = () => {
            if (!mounted) return;
            name.style.fontSize = "4.8cqw";
            let size = parseFloat(getComputedStyle(name).fontSize);
            while (
                (name.scrollHeight > box.clientHeight * 0.86 ||
                    name.scrollWidth > name.clientWidth) &&
                size > 1
            ) {
                size *= 0.9;
                name.style.fontSize = `${size}px`;
            }
        };
        fit();
        const observer = new ResizeObserver(fit);
        observer.observe(box);
        document.fonts.ready.then(fit);
        return () => {
            mounted = false;
            observer.disconnect();
        };
    }, [current?.name, template]);

    return (
        <>
            <Head title={`Display ${booth_name}`}>
                {[...new Set(Object.values(templates))].map((path) => (
                    <link key={path} rel="preload" as="image" href={path} />
                ))}
            </Head>
            <main
                className={`display-screen${template ? " display-bib-mode" : ""}`}
            >
                {template && current ? (
                    <article
                        className={`display-bib display-bib-${current.activity_id === 1 ? "5k" : "2k"}`}
                        aria-label={`Poster ${current.activity}`}
                    >
                        <img
                            className="display-bib-background"
                            src={template}
                            width="2380"
                            height="1680"
                            alt={`Template resmi ${current.activity} HAKORDIA BEDAS RUN 2026`}
                        />
                        <div className="display-bib-details">
                            <strong
                                className="display-bib-number"
                                style={{
                                    fontSize: `${Math.min(22, 180 / current.bib.length)}cqw`,
                                }}
                                aria-label={`Nomor BIB ${current.bib}`}
                            >
                                {current.bib}
                            </strong>
                            <div className="display-bib-name">
                                <h1 ref={nameRef}>{current.name}</h1>
                            </div>
                        </div>
                    </article>
                ) : (
                    <>
                        <img
                            className="display-clouds"
                            src="/assets/clouds.webp"
                            alt=""
                        />
                        <img
                            className="display-logo"
                            src="/assets/logo.webp"
                            alt="HAKORDIA BEDAS RUN 2026"
                        />
                        <span className="display-tagline">
                            SATU LANGKAH, SATU INTEGRITAS
                        </span>
                        <img
                            className="display-mascot"
                            src="/assets/mascot-run.webp"
                            alt="Maskot resmi HAKORDIA"
                        />
                        {current ? (
                            <div className="display-person">
                                <span>AKU BAGIAN DARI GERAKAN INTEGRITAS</span>
                                <h1
                                    style={{
                                        fontSize:
                                            current.name.length > 70
                                                ? "3.3vw"
                                                : current.name.length > 35
                                                  ? "4.4vw"
                                                  : "6vw",
                                    }}
                                >
                                    {current.name}
                                </h1>
                                <strong>{current.bib}</strong>
                                <p>{current.activity}</p>
                            </div>
                        ) : (
                            <div className="display-person">
                                <span>BERGERAK BERSAMA UNTUK BANDUNG</span>
                                <h1>
                                    SATU LANGKAH.
                                    <br />
                                    SATU INTEGRITAS.
                                </h1>
                                <p>12 Desember 2026 · Dome Bale Rame</p>
                            </div>
                        )}
                        <img
                            className="display-city"
                            src="/assets/city.webp"
                            alt=""
                        />
                        <img
                            className="display-ribbon"
                            src="/assets/ribbon.webp"
                            alt=""
                        />
                    </>
                )}
                {error && (
                    <div className="display-error" role="alert">
                        {error}
                    </div>
                )}
                <button
                    className="fullscreen-button"
                    onClick={() =>
                        document.fullscreenElement
                            ? document.exitFullscreen()
                            : document.documentElement.requestFullscreen()
                    }
                >
                    Layar Penuh
                </button>
            </main>
        </>
    );
}
