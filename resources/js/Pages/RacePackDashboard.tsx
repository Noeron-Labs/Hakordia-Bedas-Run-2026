import { usePage } from '@inertiajs/react';
import { CalendarCheck, PackageCheck, RefreshCw, ScanLine, Shirt, TicketCheck, Timer } from 'lucide-react';
import { Field, Link, Notice, StaffLayout, wib } from '../Components/UI';
import useAutomaticFilters from '../lib/useAutomaticFilters';

export type RacePackParticipant = {
    id: string; name: string; bib: string; jersey_size: string; lane: string; batch: string; activity: string; institution_name: string;
    collected_at: string | null; staff: string | null; method_label: string; receiver_name: string | null;
    note?: string | null; representative_whatsapp?: string | null;
};
type Choice = { id: number; name: string };
type Jersey = { size: string; total: number; collected: number; remaining: number };
type Props = {
    summary: { total: number; collected: number; remaining: number; today: number; updated_at: string; jersey_groups: { lane: string; label: string; total: number; jerseys: Jersey[] }[] };
    participants: { data: RacePackParticipant[]; total: number; from: number | null; current_page: number; links: { url: string | null; label: string; active: boolean }[] };
    filters: Record<string, string>; batches: Choice[]; activities: Choice[]; staff: Choice[];
};
const keys = ['lane', 'batch', 'activity', 'q', 'pickup', 'method', 'staff'];
const count = (value: number) => value.toLocaleString('id-ID');

export default function RacePackDashboard(p: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { filters, update, reset, busy, blocked, failure, retry } = useAutomaticFilters({ path: '/petugas/race-pack/dashboard', applied: p.filters, currentPage: p.participants.current_page, keys, only: ['summary', 'participants', 'filters'] });
    const select = (key: string, label: string, options: { value: string; label: string }[]) => <Field label={label} error={errors[key]}><select value={filters[key] || ''} onChange={event => update(key, event.target.value)}><option value="">Semua</option>{options.map(option => <option key={option.value} value={option.value}>{option.label}</option>)}</select></Field>;
    const choices = (items: Choice[]) => items.map(item => ({ value: String(item.id), label: item.name }));
    const s = p.summary;
    const progress = s.total ? Math.round(s.collected / s.total * 100) : 0;
    const metrics = [
        { label: 'Peserta bertiket berlaku', value: s.total, Icon: TicketCheck, note: 'Termasuk peserta utama dan pendamping' },
        { label: 'Sudah mengambil', value: s.collected, Icon: PackageCheck, note: 'Pengambilan yang masih tercatat aktif' },
        { label: 'Belum mengambil', value: s.remaining, Icon: Timer, note: 'Race pack belum diserahkan' },
        { label: 'Pengambilan hari ini', value: s.today, Icon: CalendarCheck, note: 'Dihitung berdasarkan tanggal WIB' },
    ];
    const detailUrl = (row: RacePackParticipant) => `/petugas/race-pack/peserta/${row.id}?${new URLSearchParams({ ...p.filters, page: String(p.participants.current_page) })}`;
    return <StaffLayout title="Dashboard Race Pack"><div className="dashboard race-pack-dashboard" aria-busy={busy}>
        <div className="dashboard-banner">
            <div><p className="eyebrow">DISTRIBUSI RACE PACK / HAKORDIA 2026</p><h2>Distribusi race pack</h2><p>Pantau jersey dan pengambilan perlengkapan.</p></div>
            <div className="dashboard-refresh"><small>Data per {wib(s.updated_at)}</small><Link className="button button-yellow" href="/petugas/race-pack"><ScanLine size={18} aria-hidden="true" />Mulai Scan</Link><button className="button button-outline button-small" disabled={busy} onClick={retry}><RefreshCw size={16} aria-hidden="true" />{busy ? 'Memperbarui…' : 'Perbarui Data'}</button></div>
        </div>
        <section className="dashboard-card"><div className="panel-heading"><div><h2>Lingkup data</h2><p className="muted">Jalur, batch dan kategori berlaku untuk ringkasan, jersey serta daftar peserta.</p></div><button className="button button-outline button-small" onClick={reset}>Reset filter</button></div>
            <div className="race-pack-scope">
                {select('lane', 'Jalur', [{ value: 'public', label: 'Umum' }, { value: 'internal', label: 'Undangan' }])}
                {select('batch', 'Batch', choices(p.batches))}
                {select('activity', 'Kategori', choices(p.activities))}
            </div>
            {busy && <p role="status" className="participant-loading">Memperbarui data…</p>}
            {failure && <Notice error>{failure} <button className="text-link" onClick={retry}>Coba lagi</button></Notice>}
        </section>
        <div className="dashboard-metrics">{metrics.map(({ label, value, Icon, note }) => <article className="dashboard-metric" key={label}><span className="dashboard-metric-label"><span className="dashboard-icon"><Icon size={21} aria-hidden="true" /></span>{label}</span><strong>{count(value)}</strong><small>{note}</small></article>)}</div>
        <div className="dashboard-overview">
            <section className="dashboard-card"><div className="dashboard-card-heading"><h2><Shirt size={22} aria-hidden="true" />Distribusi jersey per ukuran</h2><span className="dashboard-total">{count(s.total)} jersey</span></div>
                <p className="muted">Kebutuhan dari tiket berlaku. Jumlah belum diserahkan mengikuti peserta, tanpa pencatatan stok gudang.</p>
                <div className="race-pack-jersey-grid">{s.jersey_groups.map(group => <section className="race-pack-jersey-group" aria-labelledby={`jersey-${group.lane}`} key={group.lane}>
                    <div className="dashboard-card-heading"><h3 id={`jersey-${group.lane}`}>Peserta {group.label}</h3><span className="dashboard-total">{count(group.total)} jersey</span></div>
                    <div className="table-wrap" role="region" aria-label={`Rekap ukuran jersey ${group.label}`} tabIndex={0}><table><thead><tr><th scope="col">Ukuran</th><th scope="col">Total kebutuhan</th><th scope="col">Diserahkan</th><th scope="col">Belum diserahkan</th></tr></thead><tbody>{group.jerseys.map(row => <tr key={row.size}><th scope="row">{row.size}</th><td>{count(row.total)}</td><td>{count(row.collected)}</td><td><strong>{count(row.remaining)}</strong></td></tr>)}</tbody></table></div>
                    {!group.jerseys.length && <p className="empty">Belum ada data ukuran jersey.</p>}
                </section>)}</div>
            </section>
            <section className="dashboard-card dashboard-pickups race-pack-pickup-summary"><div><p className="eyebrow">PROGRES DISTRIBUSI</p><h2>Race pack tersalurkan</h2><p className="muted">Tiket dibatalkan dan pengajuan belum disetujui tidak dihitung. Pengambilan yang dikoreksi kembali berstatus belum diambil.</p></div><div><strong className="dashboard-percentage">{progress}<span>%</span></strong><progress max={Math.max(1, s.total)} value={s.collected} aria-label={`${s.collected} dari ${s.total} race pack diserahkan`} /><dl><div><dt>Diserahkan</dt><dd>{count(s.collected)}</dd></div><div><dt>Belum diserahkan</dt><dd>{count(s.remaining)}</dd></div></dl></div></section>
        </div>
        <section className="dashboard-card"><div className="panel-heading"><div><h2>Peserta & penerima race pack</h2><p className="muted">Pengambilan terbaru ditampilkan lebih dahulu. Filter berikut hanya berlaku pada daftar ini.</p></div><strong>{count(p.participants.total)} peserta</strong></div>
            <div className="race-pack-list-filters">
                <Field label="Nama peserta atau BIB" error={errors.q}><input value={filters.q || ''} maxLength={150} placeholder="Cari nama atau BIB…" onChange={event => update('q', event.target.value)} /></Field>
                {select('pickup', 'Status pengambilan', [{ value: 'collected', label: 'Sudah diambil' }, { value: 'not_collected', label: 'Belum diambil' }])}
                {select('method', 'Metode pengambilan', [{ value: 'self', label: 'Diambil sendiri' }, { value: 'representative', label: 'Diwakilkan' }, { value: 'unknown', label: 'Metode belum tercatat' }])}
                {select('staff', 'Petugas penyerahan', [{ value: 'me', label: 'Pengambilan saya' }, ...choices(p.staff)])}
            </div>
            <div className="table-wrap race-pack-recipients" role="region" aria-label="Daftar peserta dan penerima, geser untuk melihat seluruh kolom" tabIndex={0}><table><thead><tr>{['No', 'Peserta / BIB', 'Jalur / Kategori', 'Jersey', 'Status', 'Metode / Penerima', 'Waktu (WIB)', 'Petugas', 'Aksi'].map(label => <th key={label} scope="col">{label}</th>)}</tr></thead><tbody>{p.participants.data.map((row, index) => <tr key={row.id}>
                <td>{(p.participants.from || 1) + index}</td><td><strong>{row.name}</strong><small>{row.bib}</small></td><td>{row.lane}<small>{row.activity}</small></td><td><strong>{row.jersey_size}</strong></td><td><span className={`participant-validation status-${row.collected_at ? 'valid' : 'pending'}`}>{row.collected_at ? 'Sudah diambil' : 'Belum diambil'}</span></td><td>{row.method_label}<small>{row.receiver_name || '—'}</small></td><td>{row.collected_at ? wib(row.collected_at) : '—'}</td><td>{row.staff || '—'}</td><td>{blocked ? <span aria-disabled="true">Detail</span> : <Link className="participant-detail-button" href={detailUrl(row)}>Detail</Link>}</td>
            </tr>)}</tbody></table></div>
            {!p.participants.data.length && <p className="empty">Tidak ada peserta yang sesuai dengan filter.</p>}
            <nav className="pagination" aria-label="Halaman peserta race pack">{p.participants.links.map((link, index) => {
                const label = link.label.toLowerCase().includes('previous') ? 'Sebelumnya' : link.label.toLowerCase().includes('next') ? 'Berikutnya' : link.label;
                if (!link.url) return null;
                return blocked ? <span key={index} aria-disabled="true" className={link.active ? 'selected' : ''}>{label}</span> : <Link key={index} href={link.url} preserveState preserveScroll className={link.active ? 'selected' : ''}>{label}</Link>;
            })}</nav>
        </section>
    </div></StaffLayout>;
}
