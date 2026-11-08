import { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, Menu, X } from 'lucide-react';
import { RegistrationLink } from './Registration';

const links = [
    { href: '/#timeline', label: 'Timeline' },
    { href: '/#aktivitas', label: 'Kegiatan' },
    { href: '/#race-kit', label: 'Race Kit' },
    { href: '/#panduan', label: 'Panduan' },
    { href: '/#faq', label: 'FAQ' },
    { href: '/persuratan', label: 'Unduh Dokumen' },
    { href: '/cek-tiket', label: 'Cek Tiket' },
];

export default function LandingHeader() {
    const marker = useRef<HTMLSpanElement>(null);
    const mobile = useRef<HTMLDetailsElement>(null);
    const [scrolled, setScrolled] = useState(false);
    const closeMenu = () => { if (mobile.current) mobile.current.open = false; };
    useEffect(() => {
        const observer = 'IntersectionObserver' in window ? new IntersectionObserver(([entry]) => {
            setScrolled(!entry.isIntersecting && entry.boundingClientRect.top < 0);
        }) : null;
        if (marker.current) observer?.observe(marker.current);
        const outside = (event: PointerEvent) => {
            if (mobile.current?.open && !mobile.current.contains(event.target as Node)) closeMenu();
        };
        document.addEventListener('pointerdown', outside);
        return () => {
            observer?.disconnect();
            document.removeEventListener('pointerdown', outside);
        };
    }, []);
    const navigation = links.map(({ href, label }, index) => {
        const content = <><span className="landing-nav-number" aria-hidden="true">{String(index + 1).padStart(2, '0')}</span>{label}{href === '/cek-tiket' && <ArrowUpRight size={15} aria-hidden="true" />}</>;
        const className = href === '/cek-tiket' ? 'landing-nav-ticket' : undefined;
        return href.startsWith('/#')
            ? <a key={href} href={href} onClick={closeMenu}>{content}</a>
            : <Link key={href} href={href} className={className} onClick={closeMenu}>{content}</Link>;
    });
    return <>
        <span ref={marker} className="landing-header-marker" aria-hidden="true" />
        <header className="site-header landing-header" data-scrolled={scrolled}>
            <div className="landing-header-inner">
                <a href="/" className="brand" aria-label="Beranda HAKORDIA BEDAS RUN 2026">
                    <img src="/assets/hakordia-2026.webp" width="960" height="355" alt="Hari Antikorupsi Sedunia 2026" />
                </a>
                <nav className="desktop-nav" aria-label="Navigasi utama">{navigation}</nav>
                <RegistrationLink header className="button button-small landing-header-register" />
                <details ref={mobile} className="mobile-nav" onKeyDown={event => {
                    if (event.key === 'Escape' && mobile.current?.open) {
                        event.preventDefault(); closeMenu();
                        mobile.current.querySelector('summary')?.focus();
                    }
                }}>
                    <summary aria-label="Menu navigasi" aria-controls="landing-mobile-menu"><Menu className="landing-menu-open" size={21} /><X className="landing-menu-close" size={21} /></summary>
                    <nav id="landing-mobile-menu" aria-label="Navigasi mobile">
                        <span className="landing-menu-label">JELAJAHI ACARA</span>
                        {navigation}
                    </nav>
                </details>
            </div>
        </header>
    </>;
}
