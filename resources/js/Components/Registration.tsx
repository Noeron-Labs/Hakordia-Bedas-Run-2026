import { Link, router, usePage } from "@inertiajs/react";
import { ArrowUpRight, Timer } from "lucide-react";
import {
    createContext,
    useContext,
    useEffect,
    useRef,
    useState,
    type ReactNode,
} from "react";
import {
    registrationStatus,
    registrationRefreshDelay,
    type InvitationAccess,
    type Option,
} from "../lib/registration";
import { useServerNow, wib } from "../lib/time";
import LandingAdmission from "./LandingAdmission";

const RegistrationContext = createContext<ReturnType<
    typeof useRegistration
> | null>(null);

function useRegistration() {
    const { options, server_time, invitation, registration_path, reservation } = usePage<{
        options?: Option[];
        server_time?: string;
        invitation?: InvitationAccess | null;
        registration_path?: string;
        reservation?: { id: string } | null;
    }>().props;
    const now = useServerNow(server_time || "1970-01-01T00:00:00Z");
    const status = registrationStatus(options || [], now);
    const invitationExpiry = invitation?.expires_at
        ? Date.parse(invitation.expires_at)
        : null;
    const invitationElapsed =
        invitationExpiry !== null && now >= invitationExpiry;
    if (invitation?.accepting && invitationElapsed) status.needsRefresh = true;
    if (
        invitation?.accepting &&
        invitationExpiry !== null &&
        !invitationElapsed
    ) {
        status.nextTransition = Math.min(
            status.nextTransition ?? invitationExpiry,
            invitationExpiry,
        );
    }
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const inFlight = useRef(false);
    const refresh = () => {
        if (
            !options ||
            reservation ||
            inFlight.current ||
            document.visibilityState === "hidden"
        )
            return;
        inFlight.current = true;
        router.reload({
            only: [
                "options",
                "server_time",
                "invitation",
                "public_institution",
            ],
            async: true,
            showProgress: false,
            onSuccess: () => setFailed(false),
            onError: () => setFailed(true),
            onHttpException: () => {
                setFailed(true);
                return false;
            },
            onNetworkError: () => {
                setFailed(true);
                return false;
            },
            onFinish: () => {
                inFlight.current = false;
                setAttempt((value) => value + 1);
            },
        });
    };
    useEffect(() => {
        if (!options || !server_time || reservation) return;
        // Sebar polling agar browser tidak serentak; pemilik slot fokus menyelesaikan formulir.
        const delay = registrationRefreshDelay(failed, status.needsRefresh, status.nextTransition, now);
        const timer = window.setTimeout(refresh, delay);
        const visible = () => {
            if (document.visibilityState === "visible") refresh();
        };
        window.addEventListener("online", refresh);
        document.addEventListener("visibilitychange", visible);
        return () => {
            clearTimeout(timer);
            window.removeEventListener("online", refresh);
            document.removeEventListener("visibilitychange", visible);
        };
    }, [options, server_time, invitation, reservation, attempt, failed]);

    return {
        ...status,
        now,
        known: options !== undefined,
        failed,
        refresh,
        invitation,
        registrationPath: registration_path || "/daftar",
        canRegister:
            status.canRegister &&
            !failed &&
            (!invitation || (invitation.accepting && !invitationElapsed)),
    };
}

export function RegistrationProvider({ children }: { children: ReactNode }) {
    const value = useRegistration();
    return (
        <RegistrationContext.Provider value={value}>
            {children}
        </RegistrationContext.Provider>
    );
}

function useStatus() {
    const status = useContext(RegistrationContext);
    if (!status) throw new Error("Status pendaftaran belum tersedia.");
    return status;
}

export function RegistrationLink({
    children,
    className,
    hideWhenClosed = false,
    header = false,
}: {
    children?: ReactNode;
    className?: string;
    hideWhenClosed?: boolean;
    header?: boolean;
}) {
    const status = useStatus();
    if (status.canRegister)
        return (
            <Link href={status.registrationPath} className={className}>
                {children || (
                    <>
                        Daftar Gratis <ArrowUpRight size={17} />
                    </>
                )}
            </Link>
        );
    if (hideWhenClosed) return null;
    return (
        <a
            href={
                status.invitation
                    ? "/daftar-undangan#pendaftaran"
                    : "/#pendaftaran"
            }
            className={header ? "registration-nav-link" : className}
        >
            {header
                ? status.state === "scheduled"
                    ? "Segera Dibuka"
                    : "Pendaftaran"
                : "Lihat Jadwal Pendaftaran"}
            {!header && <ArrowUpRight size={18} />}
        </a>
    );
}

export function RegistrationCountdown() {
    const status = useStatus();
    const waiting = status.needsRefresh && !status.failed;
    const seconds = status.upcoming
        ? Math.max(
              0,
              Math.ceil(
                  (Date.parse(status.upcoming.opens_at) - status.now) / 1000,
              ),
          )
        : 0;
    const units = [
        [Math.floor(seconds / 86400), "Hari"],
        [Math.floor((seconds % 86400) / 3600), "Jam"],
        [Math.floor((seconds % 3600) / 60), "Menit"],
        [seconds % 60, "Detik"],
    ] as const;
    const heading = status.failed
        ? "Status belum dapat diperbarui"
        : status.invitation?.message ||
          (waiting
              ? "Memeriksa pembukaan pendaftaran…"
              : status.canRegister
                ? "Pendaftaran dibuka"
                : status.state === "held"
                  ? "Semua slot sedang dipesan"
                  : status.upcoming
                    ? "Pendaftaran dibuka dalam"
                    : status.state === "sold_out"
                      ? "Tiket sudah habis"
                      : status.state === "unavailable"
                        ? "Pendaftaran Umum belum tersedia"
                        : status.state === "closed"
                          ? "Pendaftaran ditutup"
                          : "Jadwal pendaftaran segera diumumkan");

    return (
        <LandingAdmission><section
            className="registration-launch"
            id="pendaftaran"
            aria-labelledby="registration-heading"
        >
            <div className="container registration-launch-inner">
                <div className="launch-label">
                    <Timer size={17} aria-hidden="true" />{" "}
                    {status.invitation
                        ? "PENDAFTARAN UNDANGAN"
                        : "PENDAFTARAN HAKORDIA BEDAS RUN 2026"}
                </div>
                <h2 id="registration-heading" aria-live="polite">
                    {heading}
                </h2>
                {status.upcoming && !waiting && !status.failed && (
                    <>
                        <div
                            className="launch-timer"
                            role="timer"
                            aria-label="Waktu menuju pembukaan pendaftaran"
                            aria-live="off"
                        >
                            {units.map(([value, label]) => (
                                <div className="launch-unit" key={label}>
                                    <strong>
                                        {String(value).padStart(2, "0")}
                                    </strong>
                                    <span>{label}</span>
                                </div>
                            ))}
                        </div>
                        <p className="launch-schedule">
                            {status.upcoming.batch}{" "}
                            <span aria-hidden="true">/</span>{" "}
                            <time dateTime={status.upcoming.opens_at}>
                                {wib(status.upcoming.opens_at)}
                            </time>
                        </p>
                    </>
                )}
                {status.state === "unavailable" && !status.failed && (
                    <p className="launch-message">
                        Silakan tunggu informasi terbaru dari panitia.
                    </p>
                )}
                {status.state === "held" && !status.failed && (
                    <p className="launch-message">
                        Slot dapat kembali tersedia saat reservasi berakhir.
                    </p>
                )}
                {status.failed ? (
                    <>
                        <p className="launch-message">
                            Periksa koneksi untuk memastikan jadwal terbaru.
                        </p>
                        <button
                            type="button"
                            className="button button-yellow launch-button"
                            onClick={status.refresh}
                        >
                            Coba Lagi <ArrowUpRight size={20} />
                        </button>
                    </>
                ) : (
                    status.canRegister && (
                        <RegistrationLink className="button button-yellow launch-button">
                            Daftar Gratis <ArrowUpRight size={23} />
                        </RegistrationLink>
                    )
                )}
            </div>
        </section></LandingAdmission>
    );
}

export function RegistrationAccess({
    allow,
    children,
}: {
    allow: boolean;
    children: ReactNode;
}) {
    const { canRegister } = useStatus();
    const [visited, setVisited] = useState(canRegister || allow);
    useEffect(() => {
        if (canRegister || allow) setVisited(true);
    }, [canRegister, allow]);
    return (
        <>
            {!allow && !canRegister && <RegistrationCountdown />}
            {(visited || canRegister || allow) && (
                <div hidden={!allow && !canRegister}>{children}</div>
            )}
        </>
    );
}
