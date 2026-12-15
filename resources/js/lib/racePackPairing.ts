import { useEffect, useRef, useState, type RefObject } from "react";
import { api } from "../Components/UI";

export const pairPath = "/petugas/race-pack/pasangan";
const storageKey = "hakordia.race-pack-pair";

export type PairState<T> = {
    id: string;
    role: "host" | "scanner";
    connected: boolean;
    code?: string | null;
    scan_id: string | null;
    waiting: boolean;
    preview?: T | null;
};

export function useScanTone() {
    const audio = useRef<AudioContext | null>(null);
    useEffect(() => () => {
        const context = audio.current;
        audio.current = null;
        if (context) void context.close().catch(() => {});
    }, []);

    function prepare() {
        try {
            const Audio = window.AudioContext ??
                (window as Window & { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
            if (!Audio) return;
            const context = audio.current ??= new Audio();
            if (context.state !== "running") void context.resume().catch(() => {});
        } catch {
            // Pemindaian tetap berjalan bila browser tidak menyediakan audio.
        }
    }

    function play() {
        const context = audio.current;
        if (context?.state !== "running") return;
        try {
            const tone = context.createOscillator();
            const volume = context.createGain();
            const now = context.currentTime;
            tone.frequency.value = 950;
            volume.gain.setValueAtTime(0, now);
            volume.gain.linearRampToValueAtTime(0.2, now + 0.015);
            volume.gain.linearRampToValueAtTime(0, now + 0.19);
            tone.connect(volume);
            volume.connect(context.destination);
            tone.onended = () => { tone.disconnect(); volume.disconnect(); };
            tone.start(now);
            tone.stop(now + 0.19);
        } catch {
            // Bunyi tidak boleh mengganggu hasil pemindaian yang sudah diterima.
        }
    }

    return { prepare, play };
}

export function useRacePackPairing<T>(busy: RefObject<boolean>, reset: () => void, enabled = true) {
    const [id, setId] = useState(() =>
        !enabled || typeof window === "undefined" ? null : window.sessionStorage.getItem(storageKey),
    );
    const [pair, setPair] = useState<PairState<T> | null>(null);
    const [connectionError, setConnectionError] = useState("");
    const latest = useRef<PairState<T> | null>(null);
    const resetRef = useRef(reset);
    resetRef.current = reset;

    function apply(next: PairState<T> | null) {
        const previous = latest.current;
        if (next && previous && next.id === previous.id && next.scan_id === previous.scan_id && next.preview === undefined) {
            next = { ...next, preview: previous.preview };
        }
        const nextId = next?.id ?? null;
        if (previous?.id !== next?.id || previous?.scan_id !== next?.scan_id) resetRef.current();
        if (nextId) window.sessionStorage.setItem(storageKey, nextId);
        else window.sessionStorage.removeItem(storageKey);
        latest.current = next;
        setId(nextId);
        setPair(next);
        setConnectionError("");
    }

    useEffect(() => {
        if (!enabled || !id) return;
        let stopped = false;
        let timer: ReturnType<typeof setTimeout> | undefined;
        async function poll() {
            if (!busy.current && !document.hidden) {
                const before = latest.current;
                const seen = before?.scan_id && before.preview != null
                    ? `?seen=${before.scan_id}:${before.waiting ? "waiting" : "confirmed"}`
                    : "";
                try {
                    const next = await api<PairState<T>>(`${pairPath}/${id}${seen}`);
                    if (!stopped && !busy.current && latest.current === before) apply(next);
                } catch (caught) {
                    if (!stopped && !busy.current && latest.current === before) {
                        const status = (caught as { status?: number }).status;
                        if (status === 404 || status === 401 || status === 403) {
                            apply(null);
                            setConnectionError("Pasangan perangkat berakhir. Hubungkan ulang atau gunakan validasi langsung.");
                            return;
                        }
                        setConnectionError("Koneksi pasangan terganggu. Sistem akan mencoba lagi.");
                    }
                }
            }
            if (!stopped) timer = setTimeout(poll, 2000);
        }
        timer = setTimeout(poll, latest.current ? 2000 : 0);
        return () => {
            stopped = true;
            clearTimeout(timer);
        };
    }, [id, busy, enabled]);

    return { pair, apply, connectionError, restoring: id !== null && pair === null };
}
