import { useEffect, useRef, useState } from "react";
import { Pause, Play } from "lucide-react";

export default function HeroVideo() {
    const video = useRef<HTMLVideoElement>(null);
    const [playing, setPlaying] = useState(false);
    const play = () => {
        const element = video.current;
        if (!element) return;
        if (!element.getAttribute("src")) element.src = "/assets/hero-event.mp4";
        void element.play().catch(() => setPlaying(false));
    };

    useEffect(() => {
        const media = window.matchMedia("(prefers-reduced-motion: reduce)");
        const element = video.current;
        const update = () => {
            if (media.matches) element?.pause();
            else play();
        };
        update();
        media.addEventListener("change", update);
        return () => {
            media.removeEventListener("change", update);
            element?.pause();
        };
    }, []);

    return (
        <>
            <video
                ref={video}
                className="story-hero-video"
                poster="/assets/hero-poster.webp"
                width="1280"
                height="720"
                autoPlay
                muted
                loop
                playsInline
                preload="none"
                aria-hidden="true"
                onPlay={() => setPlaying(true)}
                onPause={() => setPlaying(false)}
                onError={() => setPlaying(false)}
            />
        </>
    );
}
