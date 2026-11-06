export function watchStory(root: HTMLElement | null): () => void {
    if (!root || !('IntersectionObserver' in window)) return () => {};
    const media = window.matchMedia('(prefers-reduced-motion: reduce)');
    const scenes = Array.from(root.querySelectorAll<HTMLElement>('[data-scene]'));
    const reveals = Array.from(root.querySelectorAll<HTMLElement>('[data-reveal]'));
    const visible = new Set<HTMLElement>();
    let frame = 0;
    const draw = () => {
        frame = 0;
        if (media.matches) return;
        // Baca seluruh posisi terlebih dahulu; hanya scene yang terlihat ditulis per frame.
        const positions = [...visible].map(scene => {
            const bounds = scene.getBoundingClientRect();
            return [scene, Math.max(-1, Math.min(1, (window.innerHeight / 2 - bounds.top - bounds.height / 2) / window.innerHeight))] as const;
        });
        positions.forEach(([scene, progress]) => scene.style.setProperty('--scene-progress', progress.toFixed(3)));
    };
    const schedule = () => { if (!media.matches && !frame) frame = requestAnimationFrame(draw); };
    const motion = () => {
        root.dataset.motion = media.matches ? 'off' : 'on';
        scenes.forEach(scene => scene.style.removeProperty('--scene-progress'));
        schedule();
    };
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            const scene = entry.target as HTMLElement;
            if (!scene.dataset.scene) {
                if (entry.isIntersecting) {
                    scene.classList.add('is-revealed');
                    observer.unobserve(scene);
                }
                return;
            }
            scene.classList.toggle('is-inview', entry.isIntersecting);
            if (entry.isIntersecting) visible.add(scene);
            else visible.delete(scene);
        });
        schedule();
    }, { threshold: [0, 0.12] });
    motion();
    [...scenes, ...reveals].forEach(node => observer.observe(node));
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    media.addEventListener('change', motion);
    return () => {
        observer.disconnect();
        cancelAnimationFrame(frame);
        window.removeEventListener('scroll', schedule);
        window.removeEventListener('resize', schedule);
        media.removeEventListener('change', motion);
        delete root.dataset.motion;
    };
}
