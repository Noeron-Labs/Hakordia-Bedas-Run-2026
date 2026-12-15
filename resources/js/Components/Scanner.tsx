import { useRef, useEffect, useState } from "react";
import { Camera, CameraOff } from "lucide-react";
import { Notice } from "./UI";

export default function Scanner({ onScan, prepareScan, disabled = false, continuous = false }: {
    onScan: (token: string) => void | Promise<void>;
    prepareScan?: () => void;
    disabled?: boolean;
    continuous?: boolean;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const input = useRef<HTMLInputElement>(null);
    const controls = useRef<{ stop: () => void } | null>(null);
    const session = useRef(0);
    const processing = useRef(false);
    const mounted = useRef(true);
    const latest = useRef({ onScan, prepareScan, disabled, continuous });
    latest.current = { onScan, prepareScan, disabled, continuous };
    const lastCamera = useRef({ token: '', seen: 0 });
    const [active, setActive] = useState(false);
    const [error, setError] = useState("");
    const [token, setToken] = useState("");
    const stop = () => {
        session.current++;
        controls.current?.stop();
        controls.current = null;
        setActive(false);
    };
    async function submit(value: string) {
        if (!mounted.current || latest.current.disabled || processing.current) return;
        const code = value.trim();
        if (!/^[a-f0-9]{64}$/.test(code)) {
            setError('Kode QR harus berupa 64 karakter dari tiket peserta.');
            return;
        }
        latest.current.prepareScan?.();
        processing.current = true;
        setError('');
        setToken('');
        if (!latest.current.continuous) stop();
        try { await latest.current.onScan(code); }
        catch { if (mounted.current) setError('Pemindaian belum berhasil. Silakan pindai ulang.'); }
        finally {
            processing.current = false;
            if (mounted.current) input.current?.focus({ preventScroll: true });
        }
    }
    useEffect(() => {
        mounted.current = true;
        let buffer = '', lastKey = 0;
        const keyboard = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            if (target?.closest('input, textarea, select, [contenteditable], [role="textbox"]')) { buffer = ''; return; }
            if (event.ctrlKey || event.metaKey || event.altKey || event.repeat) { buffer = ''; return; }
            const now = Date.now();
            if (now - lastKey > 150) buffer = '';
            lastKey = now;
            if (event.key === 'Enter' || event.key === 'Tab') {
                if (/^[a-f0-9]{64}$/.test(buffer)) {
                    event.preventDefault();
                    void submit(buffer);
                }
                buffer = '';
            } else buffer = /^[a-f0-9]$/.test(event.key) ? (buffer + event.key).slice(0, 65) : '';
        };
        document.addEventListener('keydown', keyboard);
        return () => {
            mounted.current = false;
            session.current++;
            controls.current?.stop();
            controls.current = null;
            document.removeEventListener('keydown', keyboard);
        };
    }, []);
    async function start() {
        if (active || latest.current.disabled) return;
        latest.current.prepareScan?.();
        const attempt = ++session.current;
        setError('');
        setActive(true);
        lastCamera.current = { token: '', seen: 0 };
        try {
            const { BrowserQRCodeReader } = await import("@zxing/browser");
            if (attempt !== session.current) return;
            const reader = new BrowserQRCodeReader();
            const c = await reader.decodeFromVideoDevice(undefined, video.current!, result => {
                if (!result || attempt !== session.current) return;
                const code = result.getText();
                const now = Date.now();
                const repeated = lastCamera.current.token === code && now - lastCamera.current.seen < 1500;
                if (repeated) { lastCamera.current.seen = now; return; }
                if (latest.current.disabled || processing.current) return;
                lastCamera.current = { token: code, seen: now };
                void submit(code);
            });
            if (attempt === session.current) controls.current = c;
            else c.stop();
        } catch {
            if (attempt !== session.current) return;
            setError('Kamera belum dapat dibuka. Izinkan akses kamera di HTTPS atau gunakan scanner fisik/input kode.');
            setActive(false);
        }
    }
    return <div className="scanner">
        {error && <Notice error>{error}</Notice>}
        <video ref={video} muted playsInline className={active ? '' : 'scanner-hidden'} aria-label="Pratinjau kamera scanner" />
        <div className="button-row">
            <button type="button" className="button button-outline" disabled={!active && disabled} onClick={active ? stop : start}>
                {active ? <CameraOff size={19} /> : <Camera size={19} />}{' '}{active ? 'Hentikan Kamera' : 'Aktifkan Kamera'}
            </button>
        </div>
        {active && continuous && <p role="status">Kamera tetap aktif. Jauhkan QR setelah terbaca, lalu pindai peserta berikutnya.</p>}
        <form onSubmit={event => { event.preventDefault(); void submit(token); }}>
            <label className="field">
                <span id="scanner-input-label">Kode QR / scanner fisik</span>
                <input ref={input} value={token} onChange={event => setToken(event.target.value)}
                    onKeyDown={event => {
                        if (event.key === 'Enter' || (event.key === 'Tab' && /^[a-f0-9]{64}$/.test(event.currentTarget.value.trim()))) {
                            event.preventDefault();
                            if (event.currentTarget.value.trim()) void submit(event.currentTarget.value);
                        }
                    }}
                    readOnly={disabled} autoFocus autoComplete="off" autoCapitalize="none" spellCheck={false}
                    placeholder="Pindai QR atau masukkan kode tiket" minLength={64} maxLength={64} required
                    aria-labelledby="scanner-input-label" aria-describedby="scanner-input-hint" />
                <small id="scanner-input-hint">Scanner USB/Bluetooth mode keyboard: gunakan akhiran Enter atau Tab. Kode juga dapat ditempel lalu diperiksa.</small>
            </label>
            <button className="button" disabled={disabled}>Periksa Kode</button>
        </form>
    </div>;
}
