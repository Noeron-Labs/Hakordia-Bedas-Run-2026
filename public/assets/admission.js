(() => {
    const status = document.getElementById('status');
    const position = document.getElementById('position');
    const retry = document.getElementById('retry');
    let timer, pending = false, entered = false, failures = 0, due = 0;
    async function poll() {
        if (pending || entered) return;
        clearTimeout(timer);
        pending = true;
        retry.disabled = true;
        let delay = 15000 + Math.random() * 5000;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 7000);
        try {
            const response = await fetch('/antrean/status', { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
            if (!response.ok) throw new Error('unavailable');
            const data = await response.json();
            failures = 0;
            if (['full', 'held', 'sold_out', 'closed', 'scheduled', 'unavailable'].includes(data.state)) {
                entered = true;
                status.textContent = 'Slot belum tersedia. Kembali ke informasi pendaftaran…';
                retry.textContent = 'Kembali ke halaman acara…';
                location.replace('/#pendaftaran');
                return;
            }
            if (data.state === 'admitted') {
                entered = true;
                status.textContent = 'Giliranmu sudah tiba. Membuka formulir…';
                retry.textContent = 'Membuka formulir…';
                location.replace('/daftar');
                return;
            }
            position.textContent = data.position > 0 ? new Intl.NumberFormat('id-ID').format(data.position) : '—';
            status.textContent = data.state === 'waiting'
                ? 'Tempatmu tersimpan. Kami memanggil peserta sesuai urutan masuk antrean.'
                : data.state === 'full' ? 'Antrean sedang penuh. Kami akan mencoba kembali secara otomatis.'
                : 'Antrean sedang disiapkan. Halaman ini akan memeriksa kembali secara otomatis.';
            retry.textContent = 'Menunggu giliran';
        } catch {
            failures++;
            delay = Math.min(45000, 15000 * failures) + Math.random() * 5000;
            status.textContent = 'Koneksi sedang sibuk. Jangan tutup halaman; kami akan mencoba kembali.';
            retry.textContent = 'Coba periksa kembali';
        } finally {
            clearTimeout(timeout);
            pending = false;
            if (!entered) {
                due = Date.now() + delay;
                timer = setTimeout(poll, delay);
                retry.disabled = failures === 0;
            }
        }
    }
    retry.addEventListener('click', () => { if (Date.now() >= due - 1000) poll(); });
    // Keep the queue lease alive in background tabs when browser scheduling permits.
    document.addEventListener('visibilitychange', () => { if (!document.hidden && Date.now() >= due) poll(); });
    window.addEventListener('online', () => { if (Date.now() >= due) poll(); });
    timer = setTimeout(poll, Math.random() * 10000);
})();
