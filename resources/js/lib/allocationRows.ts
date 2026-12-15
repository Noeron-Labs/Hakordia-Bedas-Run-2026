export type Allocation = {
    id: number; batch_id: number; activity_id: number; lane: string;
    quota: number; issued: number; held: number; pending: number;
};
export type AllocationFilters = {
    batch: string; activity: string; lane: string;
    sort: 'batch' | 'activity' | 'lane' | 'quota' | 'available';
    direction: 'asc' | 'desc';
};
export const defaultAllocationFilters: AllocationFilters = {
    batch: '', activity: '', lane: '', sort: 'batch', direction: 'asc',
};

export default function allocationRows<T extends Allocation>(
    rows: T[], batches: { id: number; name?: string }[], activities: { id: number; name?: string }[], filters: AllocationFilters,
): T[] {
    const batchNames = new Map(batches.map(row => [row.id, row.name || '']));
    const activityNames = new Map(activities.map(row => [row.id, row.name || '']));
    const collator = new Intl.Collator('id', { numeric: true, sensitivity: 'base' });
    const value = (row: T): string | number => {
        switch (filters.sort) {
            case 'batch': return batchNames.get(row.batch_id) || '';
            case 'activity': return activityNames.get(row.activity_id) || '';
            case 'lane': return row.lane === 'public' ? 'Umum' : 'Undangan';
            case 'quota': return row.quota;
            case 'available': return Math.max(0, row.quota - row.issued - row.held - row.pending);
        }
    };
    return rows.filter(row => (!filters.batch || String(row.batch_id) === filters.batch)
        && (!filters.activity || String(row.activity_id) === filters.activity)
        && (!filters.lane || row.lane === filters.lane))
        .sort((a, b) => {
            const first = value(a), second = value(b);
            const comparison = typeof first === 'number' && typeof second === 'number'
                ? first - second : collator.compare(String(first), String(second));
            return (comparison
                || collator.compare(batchNames.get(a.batch_id) || '', batchNames.get(b.batch_id) || '')
                || collator.compare(activityNames.get(a.activity_id) || '', activityNames.get(b.activity_id) || '')
                || a.id - b.id) * (filters.direction === 'desc' ? -1 : 1);
        });
}
