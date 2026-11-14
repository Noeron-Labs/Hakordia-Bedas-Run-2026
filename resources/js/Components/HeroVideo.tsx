import { useEffect, useRef } from "react";

export default function HeroVideo({ enabled = true }: { enabled?: boolean } = {}) {
    const video = useRef<HTMLVideoElement>(null);
    useEffect(() => {
        const element = video.current;
        if (!element || !enabled) return;
        const media = window.matchMedia('(prefers-reduced-motion: reduce)');
        let visible = !('IntersectionObserver' in window);
        let disposed = false;
        let failed = false;
        let pending: number | null = null;
        const idle = typeof window.requestIdleCallback === 'function';
        const allowed = () => !disposed && !failed && visible && !document.hidden && !media.matches;
        const cancel = () => {
            if (pending === null) return;
            if (idle) window.cancelIdleCallback(pending);
            else window.clearTimeout(pending);
            pending = null;
        };
        const play = () => { void element.play().catch(() => {}); };
        const start = () => {
            pending = null;
            if (!allowed()) return;
            element.src = '/assets/hero-event.mp4';
            play();
        };
        const update = () => {
            if (!allowed()) {
                cancel();
                element.pause();
            } else if (document.readyState === 'complete') {
                if (element.getAttribute('src')) {
                    if (element.paused) play();
                } else if (pending === null) {
                    // Poster dan konten awal selesai dimuat sebelum video memakai jaringan.
                    pending = idle ? window.requestIdleCallback(start, { timeout: 1500 }) : window.setTimeout(start, 200);
                }
            }
        };
        const error = () => { failed = true; update(); };
        const observer = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
            visible = entries.some(entry => entry.isIntersecting);
            update();
        }) : null;
        observer?.observe(element);
        window.addEventListener('load', update, { once: true });
        document.addEventListener('visibilitychange', update);
        media.addEventListener('change', update);
        element.addEventListener('error', error);
        update();
        return () => {
            disposed = true;
            cancel();
            observer?.disconnect();
            window.removeEventListener('load', update);
            document.removeEventListener('visibilitychange', update);
            media.removeEventListener('change', update);
            element.removeEventListener('error', error);
            element.pause();
        };
    }, [enabled]);

    return <video
        ref={video}
        className="story-hero-video"
        poster="/assets/hero-poster.webp"
        width="1280"
        height="720"
        muted
        loop
        playsInline
        preload="none"
        aria-hidden="true"
    />;
}
