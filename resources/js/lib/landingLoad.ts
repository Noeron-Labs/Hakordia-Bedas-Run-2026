export function prepareLanding(root: HTMLElement | null): () => void {
    if (!root) return () => {};

    const reveal = (event: Event) => {
        if (event.target instanceof HTMLImageElement) event.target.dataset.loaded = 'true';
    };
    const header = document.querySelector<HTMLElement>('.landing-header');
    const containers = header ? [root, header] : [root];
    containers.forEach(container => {
        container.addEventListener('load', reveal, true);
        container.addEventListener('error', reveal, true);
        container.querySelectorAll<HTMLImageElement>('img').forEach(image => {
            if (image.complete) image.dataset.loaded = 'true';
        });
        container.dataset.images = 'on';
    });

    let disposed = false;
    const ready = () => document.dispatchEvent(new Event('hakordia:landing-ready'));
    if (document.getElementById('landing-preloader')) {
        const logo = root.querySelector<HTMLImageElement>('#event-title img');
        const headerLogo = header?.querySelector<HTMLImageElement>('.brand img');
        const poster = new Image();
        poster.src = '/assets/hero-poster.webp';
        // Aset tampilan awal saja; gambar lazy dan video tetap dimuat bertahap.
        void Promise.allSettled([poster.decode(), logo?.decode(), headerLogo?.decode(), document.fonts?.ready]).then(() => {
            if (!disposed) ready();
        });
    }

    return () => {
        disposed = true;
        containers.forEach(container => {
            container.removeEventListener('load', reveal, true);
            container.removeEventListener('error', reveal, true);
            delete container.dataset.images;
        });
        ready();
    };
}
