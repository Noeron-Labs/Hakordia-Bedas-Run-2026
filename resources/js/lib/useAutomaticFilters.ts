import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';

type Filters = Record<string, string>;
export default function useAutomaticFilters({ path, applied, currentPage, keys, only, defaults = {} }: {
    path: string; applied: Filters; currentPage: number; keys: string[]; only: string[]; defaults?: Filters;
}) {
    const page = usePage();
    const clean = (input: Filters) => Object.fromEntries(keys.flatMap(key => {
        const value = (input[key] || defaults[key] || '').trim();
        return value ? [[key, value]] : [];
    }));
    const keyOf = (input: Filters) => JSON.stringify(clean(input));
    const [filters, setFilters] = useState<Record<string, string>>(() => clean(applied));
    const latest = useRef(filters);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState('');
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const revision = useRef(0);
    const pending = useRef(false);
    const requested = useRef('');
    const cancel = () => {
        revision.current++;
        if (timer.current !== null) clearTimeout(timer.current);
        timer.current = null;
        if (pending.current) router.cancelAll({ sync: true, async: false, prefetch: false });
        pending.current = false;
    };
    useEffect(() => () => cancel(), []);
    useEffect(() => {
        const incoming = clean(applied);
        if (pending.current && keyOf(incoming) === keyOf(latest.current)) return;
        cancel(); latest.current = incoming; setFilters(incoming); setFailure(''); setBusy(false);
    }, [page.url]);
    const request = (next: Record<string, string>, delay = 0, force = false) => {
        const data = clean(next);
        if ((pending.current || timer.current !== null) && requested.current === keyOf(data)) return;
        cancel(); setFailure(''); requested.current = keyOf(data);
        if (!force && keyOf(data) === keyOf(applied) && currentPage === 1) { setBusy(false); return; }
        const current = revision.current;
        setBusy(true);
        const visit = () => {
            timer.current = null; pending.current = true;
            const failed = (message: string) => { if (revision.current === current) setFailure(message); return false; };
            router.get(path, data, {
                replace: true, preserveState: true, preserveScroll: true,
                only,
                onError: () => failed('Filter belum dapat diterapkan. Periksa isian lalu coba lagi.'),
                onNetworkError: () => failed('Koneksi terputus. Daftar belum diperbarui.'),
                onHttpException: () => failed('Daftar belum dapat diperbarui. Coba lagi atau muat ulang halaman.'),
                onCancel: () => failed('Pembaruan dibatalkan. Coba lagi.'),
                onFinish: () => { if (revision.current === current) { pending.current = false; setBusy(false); } },
            });
        };
        if (delay) timer.current = setTimeout(visit, delay);
        else visit();
    };
    const update = (name: string, value: string) => {
        const previous = latest.current;
        const next = { ...previous, [name]: value };
        latest.current = next; setFilters(next);
        if (keyOf(next) !== keyOf(previous)) request(next, name === 'q' ? 400 : 0);
    };
    const reset = () => { latest.current = clean({}); setFilters(latest.current); request(latest.current, 0, true); };
    const blocked = busy || !!failure || keyOf(filters) !== keyOf(applied);
    return { filters, update, reset, busy, blocked, failure, retry: () => request(latest.current, 0, true) };
}
