import { useRef, useEffect, useState } from "react";
import { Camera, CameraOff } from "lucide-react";
import { Notice } from "./UI";
export default function Scanner({
    onScan,
    disabled = false,
}: {
    onScan: (token: string) => void;
    disabled?: boolean;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const controls = useRef<{ stop: () => void } | null>(null);
    const running = useRef(false);
    const [active, setActive] = useState(false);
    const [error, setError] = useState("");
    const [token, setToken] = useState("");
    useEffect(
        () => () => {
            running.current = false;
            controls.current?.stop();
        },
        [],
    );
    const stop = () => {
        running.current = false;
        controls.current?.stop();
        controls.current = null;
        setActive(false);
    };
    async function start() {
        setError("");
        running.current = true;
        setActive(true);
        try {
            const { BrowserQRCodeReader } = await import("@zxing/browser");
            const reader = new BrowserQRCodeReader();
            const c = await reader.decodeFromVideoDevice(
                undefined,
                video.current!,
                (result, _error, scanControls) => {
                    if (result && running.current) {
                        scanControls.stop();
                        setToken(result.getText());
                        stop();
                        onScan(result.getText());
                    }
                },
            );
            if (running.current) controls.current = c;
            else c.stop();
        } catch {
            setError(
                "Kamera belum dapat dibuka. Izinkan akses kamera di HTTPS atau gunakan input kode.",
            );
            setActive(false);
        }
    }
    return (
        <div className="scanner">
            {error && <Notice error>{error}</Notice>}
            <video
                ref={video}
                muted
                playsInline
                className={active ? "" : "scanner-hidden"}
                aria-label="Pratinjau kamera scanner"
            />
            <div className="button-row">
                <button
                    type="button"
                    className="button button-outline"
                    disabled={disabled}
                    onClick={active ? stop : start}
                >
                    {active ? <CameraOff size={19} /> : <Camera size={19} />}{" "}
                    {active ? "Hentikan Kamera" : "Aktifkan Kamera"}
                </button>
            </div>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    stop();
                    onScan(token.trim());
                }}
            >
                <label className="field">
                    <span>Kode QR (fallback tanpa kamera)</span>
                    <input
                        value={token}
                        onChange={(e) => setToken(e.target.value)}
                        autoComplete="off"
                        placeholder="Masukkan 64 karakter kode QR"
                        minLength={64}
                        maxLength={64}
                        required
                    />
                </label>
                <button className="button" disabled={disabled}>
                    Periksa Kode
                </button>
            </form>
        </div>
    );
}
