export type Option = {
    id: number; batch: string; activity: string; participant_type: string;
    state: string; opens_at: string; closes_at: string;
    issued: number; held: number; available: number;
};

export type InvitationAccess = { name: string; institution_id: number | null; institution_name?: string | null; expires_at: string | null; accepting: boolean; message: string | null };

export function registrationRefreshDelay(failed: boolean, needsRefresh: boolean, nextTransition: number | null, now: number, random = Math.random()) {
    const base = failed ? 45000 : needsRefresh ? 3000 : Math.min(30000, nextTransition === null ? 30000 : Math.max(1000, nextTransition - now));
    return base + Math.floor(random * 5000);
}

export function registrationStatus(options: Option[], now: number) {
    const active = options.filter(o => ['open', 'held', 'scheduled'].includes(o.state));
    const needsRefresh = active.some(o => now >= Date.parse(o.closes_at) || (o.state === 'scheduled' && now >= Date.parse(o.opens_at)));
    const open = options.some(o => o.state === 'open' && now >= Date.parse(o.opens_at) && now < Date.parse(o.closes_at));
    const upcoming = options.filter(o => o.state === 'scheduled' && now < Date.parse(o.closes_at))
        .sort((a, b) => Date.parse(a.opens_at) - Date.parse(b.opens_at))[0];
    const transitions = active.flatMap(o => [Date.parse(o.opens_at), Date.parse(o.closes_at)]).filter(time => time > now);
    const state = open ? 'open' : options.some(o => o.state === 'held' && now < Date.parse(o.closes_at)) ? 'held'
        : upcoming ? 'scheduled' : options.some(o => o.state === 'sold_out') ? 'sold_out'
        : options.some(o => o.state === 'unavailable') ? 'unavailable' : options.length ? 'closed' : 'unscheduled';

    return { state, upcoming: open ? undefined : upcoming, needsRefresh,
        canRegister: open && !needsRefresh,
        nextTransition: transitions.length ? Math.min(...transitions) : null };
}
