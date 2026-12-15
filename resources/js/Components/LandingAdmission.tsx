import { useEffect, useState, type ReactNode } from 'react';
import { usePage } from '@inertiajs/react';

export default function LandingAdmission({ children }: { children: ReactNode }) {
    const enabled = usePage().component === 'Home';
    const [waiting, setWaiting] = useState(false);
    const [due, setDue] = useState(0);
    const [now, setNow] = useState(0);
    useEffect(() => {
        if (!enabled || !document.cookie.split(';').some(value => value.trim() === 'hakordia_outside=1')) {
            setWaiting(false);
            return;
        }
        let stopped = false, pending = false, timer: number | undefined, clock: number;
        let next = 0;
        let controller: AbortController | undefined;
        setWaiting(true);
        async function poll() {
            if (pending || stopped || Date.now() < next) return;
            pending = true;
            let delay = 45000 + Math.random() * 15000;
            const request = new AbortController();
            controller = request;
            const timeout = window.setTimeout(() => request.abort(), 7000);
            try {
                const response = await fetch('/antrean/pulihkan', { credentials: 'same-origin', cache: 'no-store', signal: request.signal });
                if (!response.ok) throw new Error('unavailable');
                const data = await response.json();
                if (stopped) return;
                if (data.state === 'admitted' || data.state === 'waiting') {
                    stopped = true;
                    window.location.replace(data.state === 'admitted' ? '/daftar' : '/waiting-room.html');
                    return;
                }
                if (['idle', 'sold_out', 'closed', 'scheduled', 'unavailable'].includes(data.state)) {
                    stopped = true;
                    clearInterval(clock);
                    setWaiting(false);
                    return;
                }
                if (data.state === 'full' && Number.isFinite(data.retry_after)) delay = Math.max(1000, Math.min(60000, data.retry_after * 1000));
            } catch {
                // Keep the page usable; reconnect never creates a new position before server permission.
            } finally {
                clearTimeout(timeout);
                pending = false;
                if (!stopped) {
                    next = Date.now() + delay;
                    setDue(next);
                    setNow(Date.now());
                    timer = window.setTimeout(poll, delay);
                }
            }
        }
        const resume = () => { if (!document.hidden) void poll(); };
        window.addEventListener('online', resume);
        document.addEventListener('visibilitychange', resume);
        clock = window.setInterval(() => setNow(Date.now()), 1000);
        void poll();
        return () => {
            stopped = true;
            controller?.abort();
            clearTimeout(timer);
            clearInterval(clock);
            window.removeEventListener('online', resume);
            document.removeEventListener('visibilitychange', resume);
        };
    }, [enabled]);
    if (!enabled || !waiting) return children;
    const seconds = Math.max(0, Math.ceil((due - now) / 1000));
    return <section className="registration-launch" id="pendaftaran" aria-labelledby="registration-heading">
        <div className="container registration-launch-inner">
            <h2 id="registration-heading" aria-live="polite">Antrean Sedang Penuh</h2>
            <p className="launch-message">Mohon tetap berada di halaman ini dan jangan menutup atau me-refresh halaman. Saat ini antrean sedang mencapai kapasitas maksimum.</p>
            <p className="launch-message">Mohon bersabar, sistem akan secara otomatis memasukkan Anda ke dalam antrean apabila tersedia kapasitas.</p>
            <p className="launch-schedule" role="timer" aria-live="off">{seconds > 0 ? <>Mencoba kembali dalam <strong>{String(Math.floor(seconds / 60)).padStart(2, '0')}:{String(seconds % 60).padStart(2, '0')}</strong></> : 'Memeriksa ketersediaan antrean…'}</p>
        </div>
    </section>;
}
