import { useEffect, useState } from 'react';

export function useServerNow(server: string) {
    const [base, setBase] = useState(() => ({ time: Date.parse(server), start: performance.now() }));
    const [now, setNow] = useState(base.time);
    useEffect(() => {
        const b = { time: Date.parse(server), start: performance.now() };
        setBase(b);
        setNow(b.time);
    }, [server]);
    useEffect(() => {
        const timer = setInterval(() => setNow(base.time + performance.now() - base.start), 1000);
        return () => clearInterval(timer);
    }, [base]);
    return now;
}

export function wib(date: string) {
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(date)) + ' WIB';
}
