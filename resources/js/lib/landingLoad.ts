export function prepareLanding(root: HTMLElement | null): () => void {
    if (!root) return () => {};

    const reveal = (event: Event) => {
        if (event.target instanceof HTMLImageElement) event.target.dataset.loaded = 'true';
    };
    root.addEventListener('load', reveal, true);
    root.addEventListener('error', reveal, true);
    root.querySelectorAll<HTMLImageElement>('img[loading="lazy"]').forEach(image => {
        if (image.complete) image.dataset.loaded = 'true';
    });
    root.dataset.images = 'on';

    let disposed = false;
    const ready = () => document.dispatchEvent(new Event('hakordia:landing-ready'));
    if (document.getElementById('landing-preloader')) {
        const logo = root.querySelector<HTMLImageElement>('#event-title img');
        const poster = new Image();
        poster.src = '/assets/hero-poster.webp';
        // Hanya logo dan poster hero yang menahan loader awal.
        void Promise.allSettled([poster.decode(), logo?.decode()]).then(() => {
            if (!disposed) ready();
        });
    }

    return () => {
        disposed = true;
        root.removeEventListener('load', reveal, true);
        root.removeEventListener('error', reveal, true);
        delete root.dataset.images;
        ready();
    };
}
