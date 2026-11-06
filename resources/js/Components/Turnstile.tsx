import { useEffect, useRef } from "react";
declare global {
    interface Window {
        turnstile?: {
            render: (
                el: HTMLElement,
                options: Record<string, unknown>,
            ) => string;
            remove: (id: string) => void;
            reset: (id: string) => void;
        };
    }
}
export default function Turnstile({
    siteKey,
    onToken,
    reset,
    action = "registration",
}: {
    siteKey: string;
    onToken: (token: string) => void;
    reset: number;
    action?: string;
}) {
    const el = useRef<HTMLDivElement>(null);
    useEffect(() => {
        let id: string | undefined;
        let stopped = false;
        const render = () => {
            if (!stopped && el.current && window.turnstile)
                id = window.turnstile.render(el.current, {
                    sitekey: siteKey,
                    action,
                    callback: onToken,
                    "expired-callback": () => onToken(""),
                    "error-callback": () => onToken(""),
                });
        };
        if (window.turnstile) render();
        else {
            let s = document.getElementById(
                "turnstile-script",
            ) as HTMLScriptElement | null;
            if (!s) {
                s = document.createElement("script");
                s.id = "turnstile-script";
                s.src =
                    "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
                document.head.appendChild(s);
            }
            s.addEventListener("load", render, { once: true });
        }
        return () => {
            stopped = true;
            if (id) window.turnstile?.remove(id);
        };
    }, [siteKey, reset, action]);
    return <div ref={el} />;
}
