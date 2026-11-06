export function watchStory(root: HTMLElement | null): () => void {
    if (!root || !('IntersectionObserver' in window)) return () => {};
    const media = window.matchMedia('(prefers-reduced-motion: reduce)');
    const touch = window.matchMedia('(hover: none) and (pointer: coarse)');
    const scenes = Array.from(root.querySelectorAll<HTMLElement>('[data-scene]'));
    const moving = new Set(scenes.filter(scene => scene.hasAttribute('data-parallax')));
    const reveals = Array.from(root.querySelectorAll<HTMLElement>('[data-reveal]'));
    const visible = new Set<HTMLElement>();
    let frame = 0;
    const draw = () => {
        frame = 0;
        if (media.matches || touch.matches || document.hidden) return;
        // Baca seluruh posisi terlebih dahulu; hanya scene yang terlihat ditulis per frame.
        const positions = [...visible].map(scene => {
            const bounds = scene.getBoundingClientRect();
            return [scene, Math.max(-1, Math.min(1, (window.innerHeight / 2 - bounds.top - bounds.height / 2) / window.innerHeight))] as const;
        });
        positions.forEach(([scene, progress]) => {
            const value = progress.toFixed(3);
            if (scene.style.getPropertyValue('--scene-progress') !== value) scene.style.setProperty('--scene-progress', value);
        });
    };
    const schedule = () => { if (!media.matches && !touch.matches && !document.hidden && visible.size && !frame) frame = requestAnimationFrame(draw); };
    const visibility = () => {
        if (document.hidden) { cancelAnimationFrame(frame); frame = 0; }
        else schedule();
    };
    const motion = () => {
        cancelAnimationFrame(frame);
        frame = 0;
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
            if (entry.isIntersecting) scene.classList.add('is-inview');
            if (entry.isIntersecting && moving.has(scene)) visible.add(scene);
            else visible.delete(scene);
        });
        schedule();
    }, { threshold: [0, 0.12] });
    motion();
    [...scenes, ...reveals].forEach(node => observer.observe(node));
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    media.addEventListener('change', motion);
    touch.addEventListener('change', motion);
    document.addEventListener('visibilitychange', visibility);
    return () => {
        observer.disconnect();
        cancelAnimationFrame(frame);
        window.removeEventListener('scroll', schedule);
        window.removeEventListener('resize', schedule);
        media.removeEventListener('change', motion);
        touch.removeEventListener('change', motion);
        document.removeEventListener('visibilitychange', visibility);
        delete root.dataset.motion;
    };
}
