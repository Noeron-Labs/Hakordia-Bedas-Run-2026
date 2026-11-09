import { Head, Link, usePage } from "@inertiajs/react";
import {
    ArrowUpRight,
    ArrowRight,
    Menu,
    LogOut,
    LayoutDashboard,
    Users,
    ScanLine,
    Camera,
    Building2,
    CalendarDays,
    Ticket,
    UserCog,
    Info,
    CircleHelp,
    Mail,
    Tags,
    ScrollText,
    X,
    type LucideIcon,
} from "lucide-react";
import { useState, type ReactNode } from "react";
import { RegistrationLink, RegistrationProvider } from "./Registration";
import LandingHeader from "./LandingHeader";
export { useServerNow, wib } from "../lib/time";
export { Head, Link, ArrowUpRight, ArrowRight };
export type Shared = {
    admin_navigation?: Record<string, { path: string; label: string }>;
    user?: { id: number; name: string; role: string };
    flash: { message?: string };
    [key: string]: unknown;
};
export function Header() {
    return (
        <header className="site-header">
            <a href="/" className="brand">
                <img
                    src="/assets/hakordia-2026.webp"
                    width="210"
                    height="58"
                    alt="HAKORDIA BEDAS RUN 2026"
                />
            </a>
            <nav className="desktop-nav" aria-label="Navigasi utama">
                <a href="/#timeline">Timeline</a>
                <a href="/#aktivitas">Kegiatan</a>
                <a href="/#race-kit">Race Kit</a>
                <a href="/#panduan">Panduan</a>
                <a href="/#faq">FAQ</a>
                <Link href="/persuratan">Unduh Dokumen</Link>
                <Link href="/cek-tiket">Cek Tiket</Link>
            </nav>
            <RegistrationLink header className="button button-small" />
            <details className="mobile-nav">
                <summary aria-label="Buka navigasi">
                    <Menu />
                </summary>
                <nav>
                    <a href="/#timeline">Timeline</a>
                    <a href="/#aktivitas">Kegiatan</a>
                    <a href="/#race-kit">Race Kit</a>
                    <a href="/#panduan">Panduan</a>
                    <a href="/#faq">FAQ</a>
                    <Link href="/persuratan">Unduh Dokumen</Link>
                    <Link href="/cek-tiket">Cek Tiket</Link>
                </nav>
            </details>
        </header>
    );
}
export function Footer() {
    return (
        <footer>
            <div className="container footer-inner">
                <img
                    src="/assets/logo.webp"
                    width="220"
                    height="60"
                    alt="HAKORDIA BEDAS RUN 2026"
                />
                <p>
                    Inspektorat Daerah Kabupaten Bandung
                    <br />
                    <small>Hari Antikorupsi Sedunia 2026</small>
                </p>
                <Link href="/cek-tiket">Cek Tiket <ArrowUpRight size={16}/></Link>
                <Link href="/persuratan">Unduh Dokumen <ArrowUpRight size={16}/></Link>
                <Link href="/masuk">
                    Akses Petugas <ArrowUpRight size={16} />
                </Link>
            </div>
            <div className="container footer-bottom">
                © 2026 HAKORDIA BEDAS RUN{" "}
                <span>12 Desember 2026 · Kabupaten Bandung</span>
            </div>
        </footer>
    );
}
export function PublicLayout({
    title,
    children,
    landing = false,
}: {
    title: string;
    children: ReactNode;
    landing?: boolean;
}) {
    return (
        <RegistrationProvider>
            <Head title={title} />
            <a className="skip-link" href="#utama">
                Lewati ke konten
            </a>
            {landing ? <LandingHeader /> : <Header />}
            <main id="utama">{children}</main>
            <Footer />
        </RegistrationProvider>
    );
}
const adminIcons: Record<string, LucideIcon> = {
    summary: LayoutDashboard,
    reviews: Ticket,
    institutions: Building2,
    institution_directory: Building2,
    batches: CalendarDays,
    allocations: Ticket,
    participant_types: Tags,
    users: UserCog,
    booths: Camera,
    information: Info,
    faqs: CircleHelp,
    invites: Mail,
    logs: ScrollText,
    drafts: Mail,
};
export function StaffLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const page = usePage<Shared>();
    const { user, flash, admin_navigation } = page.props;
    const [menuOpen, setMenuOpen] = useState(false);
    const currentPath = page.url.split("?")[0];
    const navLink = (path: string, label: string, Icon: LucideIcon) => {
        const active = currentPath === path || (path === "/admin/validasi" && currentPath.startsWith("/admin/detail-validasi/")) || (path === "/admin/peserta" && currentPath.startsWith("/admin/detail-peserta/")) || (path === "/petugas/race-pack/dashboard" && currentPath.startsWith("/petugas/race-pack/peserta/"));
        return (
            <Link
                key={path}
                href={path}
                aria-current={active ? "page" : undefined}
                onClick={() => setMenuOpen(false)}
            >
                <Icon size={18} />
                {label}
            </Link>
        );
    };
    return (
        <>
            <Head title={title} />
            <div className="staff-layout">
                <aside>
                    <a href="/">
                        <img
                            src="/assets/logo.webp"
                            alt="HAKORDIA BEDAS RUN 2026"
                        />
                    </a>
                    <p className="eyebrow">RUANG PANITIA</p>
                    <button
                        type="button"
                        className="staff-nav-toggle"
                        aria-expanded={menuOpen}
                        aria-controls="staff-navigation"
                        onClick={() => setMenuOpen(!menuOpen)}
                    >
                        {menuOpen ? <X size={19} /> : <Menu size={19} />} Menu
                        Panitia
                    </button>
                    <nav
                        id="staff-navigation"
                        className={menuOpen ? "is-open" : ""}
                        aria-label="Menu petugas"
                    >
                        {user?.role === "admin"
                            ? Object.entries(admin_navigation || {}).map(
                                  ([key, item]) =>
                                      navLink(
                                          item.path,
                                          item.label,
                                          adminIcons[key] || LayoutDashboard,
                                      ),
                              )
                            : user?.role === 'race_pack'
                              ? navLink('/petugas/race-pack/dashboard', 'Dashboard Race Pack', LayoutDashboard)
                              : navLink("/panel", "Ringkasan", LayoutDashboard)}
                        {user?.role === "admin" && (
                            <span className="staff-nav-label">OPERASIONAL</span>
                        )}
                        {user?.role === "admin" &&
                            navLink(
                                "/admin/peserta",
                                "Peserta & Ekspor",
                                Users,
                            )}
                        {user?.role === 'admin' && navLink('/petugas/race-pack/dashboard', 'Dashboard Race Pack', LayoutDashboard)}
                        {["admin", "race_pack"].includes(user?.role || "") &&
                            navLink(
                                "/petugas/race-pack",
                                "Scan Race Pack",
                                ScanLine,
                            )}
                        {["admin", "booth"].includes(user?.role || "") &&
                            navLink(
                                "/petugas/booth",
                                "Operator Photo Booth",
                                Camera,
                            )}
                    </nav>
                    <div className="staff-user">
                        <strong>{user?.name}</strong>
                        <small>
                            {user?.role === "admin"
                                ? "Administrator"
                                : user?.role === "race_pack"
                                  ? "Petugas race pack"
                                  : "Operator photo booth"}
                        </small>
                        <Link href="/keluar" method="post" as="button">
                            <LogOut size={16} /> Keluar
                        </Link>
                    </div>
                </aside>
                <main className="staff-main">
                    <div className="staff-top">
                        <span>HAKORDIA / PANITIA</span>
                        <span>12 Desember 2026</span>
                    </div>
                    <h1>{title}</h1>
                    {flash?.message && <Notice>{flash.message}</Notice>}
                    {children}
                </main>
            </div>
        </>
    );
}

export function Field({
    label,
    error,
    hint,
    children,
}: {
    label: string;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <label className="field">
            <span>{label}</span>
            {children}
            {hint && <small>{hint}</small>}
            {error && (
                <small className="field-error" role="alert">
                    {error}
                </small>
            )}
        </label>
    );
}
export function Notice({
    children,
    error = false,
}: {
    children: ReactNode;
    error?: boolean;
}) {
    return (
        <div
            className={`notice ${error ? "notice-error" : ""}`}
            role={error ? "alert" : "status"}
        >
            {children}
        </div>
    );
}
export const states: Record<string, string> = {
    open: "Pendaftaran dibuka",
    unavailable: "Pendaftaran belum tersedia",
    scheduled: "Segera dibuka",
    held: "Semua slot sedang dipesan",
    sold_out: "Kuota habis",
    closed: "Pendaftaran ditutup",
};
export function duration(ms: number) {
    const sec = Math.max(0, Math.floor(ms / 1000));
    return `${String(Math.floor(sec / 60)).padStart(2, "0")}:${String(sec % 60).padStart(2, "0")}`;
}
export async function api<T = Record<string, unknown>>(
    path: string,
    body?: unknown,
    method = "POST",
): Promise<T> {
    const response = await fetch(path, {
        method: body === undefined ? "GET" : method,
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-XSRF-TOKEN": decodeURIComponent(
                document.cookie
                    .split("; ")
                    .find((c) => c.startsWith("XSRF-TOKEN="))
                    ?.slice(11) || "",
            ),
        },
        credentials: "same-origin",
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    let data;
    try {
        data = await response.json();
    } catch {
        throw new Error(
            "Respons server belum dapat dibaca. Periksa koneksi dan ulangi.",
        );
    }
    if (!response.ok)
        throw Object.assign(new Error(
            data.errors
                ? Object.values(data.errors).flat().join(" ")
                : data.message || "Permintaan gagal. Coba kembali.",
        ), { status: response.status, errors: data.errors });
    return data as T;
}
