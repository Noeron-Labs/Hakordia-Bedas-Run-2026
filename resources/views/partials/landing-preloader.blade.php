<style>
    html.landing-loading { overflow: hidden; scrollbar-gutter: stable; }
    #landing-preloader {
        position: fixed;
        inset: 0;
        z-index: 10000;
        display: grid;
        place-items: center;
        padding: 24px;
        background: #fffbed;
        color: #173c26;
        opacity: 1;
        transition: opacity 200ms ease-out;
    }
    #landing-preloader[hidden] { display: none; }
    #landing-preloader[data-ready] { opacity: 0; pointer-events: none; }
    #landing-preloader::after {
        content: "";
        position: absolute;
        bottom: 0;
        width: 100%;
        height: 8px;
        background: repeating-linear-gradient(120deg, #196b35 0 28px, #ffd000 28px 56px);
    }
    .landing-loader-content { width: min(100%, 340px); text-align: center; }
    .landing-loader-content img { display: block; width: 100%; height: auto; }
    .landing-loader-track {
        position: relative;
        height: 5px;
        margin-top: 32px;
        overflow: hidden;
        background: #196b3520;
        border-radius: 3px;
    }
    .landing-loader-track::after {
        content: "";
        position: absolute;
        inset: 0 auto 0 0;
        width: 35%;
        background: linear-gradient(90deg, #196b35 65%, #ffd000 65%);
        transform: skewX(-20deg);
        animation: landing-loader-run 1.2s ease-in-out infinite;
    }
    .landing-loader-content p {
        margin: 16px 0 0;
        font: 700 11px/1.5 Arial, Helvetica, sans-serif;
        letter-spacing: .22em;
        text-transform: uppercase;
    }
    @keyframes landing-loader-run {
        from { transform: translateX(-110%) skewX(-20deg); }
        to { transform: translateX(300%) skewX(-20deg); }
    }
    @media (prefers-reduced-motion: reduce) {
        #landing-preloader { transition: none; }
        .landing-loader-track::after { animation: none; width: 100%; }
    }
</style>
<div id="landing-preloader" role="status" aria-live="polite" hidden>
    <div class="landing-loader-content">
        <img src="/assets/logo.webp" width="1024" height="277" alt="HAKORDIA BEDAS RUN 2026" fetchpriority="high">
        <div class="landing-loader-track" aria-hidden="true"></div>
        <p>Memuat halaman</p>
    </div>
</div>
<script>
    (() => {
        const loader = document.getElementById('landing-preloader');
        const content = document.getElementById('app');
        let dismissed = false;
        const dismiss = () => {
            if (dismissed) return;
            dismissed = true;
            window.clearTimeout(deadline);
            document.removeEventListener('hakordia:landing-ready', dismiss);
            document.documentElement.classList.remove('landing-loading');
            if (content) {
                content.inert = false;
                content.removeAttribute('aria-busy');
            }
            loader.dataset.ready = 'true';
            loader.setAttribute('aria-hidden', 'true');
            window.setTimeout(() => loader.remove(), 200);
        };
        const deadline = window.setTimeout(dismiss, 4500);
        document.addEventListener('hakordia:landing-ready', dismiss);
        loader.hidden = false;
        document.documentElement.classList.add('landing-loading');
        if (content) {
            content.inert = true;
            content.setAttribute('aria-busy', 'true');
        }
    })();
</script>
