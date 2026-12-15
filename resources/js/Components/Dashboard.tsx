import { useState } from 'react';
import { router } from '@inertiajs/react';
import { ArrowUpRight, Clock3, PackageCheck, RefreshCw, Shirt, TicketCheck, Users } from 'lucide-react';
import { Link, wib } from './UI';

export type DashboardSummary = {
    tickets: number; valid_tickets: number; pending: number; held: number; allocated: number; picked_up: number;
    jerseys: { size: string; count: number }[]; updated_at: string;
};
type Allocation = { id: number; batch: string; activity: string; lane: string; quota: number; issued: number; held: number; pending: number; available: number };
const number = (value: number) => value.toLocaleString('id-ID');

export default function Dashboard({ summary: s, allocations }: { summary: DashboardSummary; allocations: Allocation[] }) {
    const [refreshing, setRefreshing] = useState(false);
    const available = allocations.reduce((total, a) => total + a.available, 0);
    const waiting = Math.max(0, s.valid_tickets - s.picked_up);
    const progress = s.valid_tickets ? Math.round(s.picked_up / s.valid_tickets * 100) : 0;
    const metrics = [
        { label: 'Tiket valid', value: s.valid_tickets, note: 'Peserta utama & pendamping', Icon: TicketCheck, href: '/admin/peserta?validation=valid' },
        { label: 'Menunggu validasi', value: s.pending, note: 'Peserta yang perlu diperiksa', Icon: Clock3, href: '/admin/validasi' },
        { label: 'Sisa kuota total', value: available, note: `${number(s.held)} reservasi aktif`, Icon: Users, href: '/admin/alokasi' },
        { label: 'Race pack diambil', value: s.picked_up, note: `${number(waiting)} peserta belum mengambil`, Icon: PackageCheck, href: '/admin/peserta?pickup=collected' },
    ];
    return <div className="dashboard">
        <div className="dashboard-banner">
            <div><p className="eyebrow">PUSAT KENDALI / HAKORDIA 2026</p><h2>Operasional acara</h2><p>Peserta, kebutuhan jersey, dan distribusi race pack.</p></div>
            <div className="dashboard-refresh"><small>Data per {wib(s.updated_at)}</small><button className="button button-yellow button-small" disabled={refreshing} onClick={() => {
                setRefreshing(true); router.reload({ only: ['summary', 'allocations'], onFinish: () => setRefreshing(false) });
            }}><RefreshCw size={16} aria-hidden="true" />{refreshing ? 'Memperbarui…' : 'Perbarui data'}</button></div>
        </div>
        <div className="dashboard-metrics">
            {metrics.map(({ label, value, note, Icon, href }) => <Link className="dashboard-metric" key={label} href={href}>
                <span className="dashboard-metric-label"><span className="dashboard-icon"><Icon size={21} aria-hidden="true" /></span>{label}<ArrowUpRight size={16} aria-hidden="true" /></span>
                <strong>{number(value)}</strong><small>{note}</small>
            </Link>)}
        </div>
        <div className="dashboard-overview">
            <section className="dashboard-card dashboard-jerseys" aria-labelledby="jersey-heading">
                <div className="dashboard-card-heading"><div><p className="eyebrow">KEBUTUHAN PERLENGKAPAN</p><h2 id="jersey-heading"><Shirt size={22} aria-hidden="true" />Jumlah jersey per ukuran</h2></div><span className="dashboard-total">{number(s.valid_tickets)} jersey</span></div>
                <p className="muted">Dari tiket valid, termasuk pendamping. Pengajuan menunggu dan ditolak belum dihitung.</p>
                <ul className="dashboard-sizes">{s.jerseys.map(row => <li key={row.size}><span>Ukuran <b>{row.size}</b></span><strong>{number(row.count)}</strong><progress max={Math.max(1, s.valid_tickets)} value={row.count} aria-label={`Jersey ukuran ${row.size}: ${row.count}`} /></li>)}</ul>
                {!s.jerseys.length && <p className="empty">Belum ada ukuran jersey. Atur di Informasi Acara.</p>}
                {!s.valid_tickets && s.jerseys.length > 0 && <p className="muted">Jumlah akan terisi setelah tiket diterbitkan.</p>}
            </section>
            <section className="dashboard-card dashboard-pickups" aria-labelledby="pickup-heading">
                <p className="eyebrow">DISTRIBUSI RACE PACK</p><h2 id="pickup-heading">Progres pengambilan</h2>
                <strong className="dashboard-percentage">{progress}<span>%</span></strong>
                <progress max={Math.max(1, s.valid_tickets)} value={s.picked_up} aria-label={`${s.picked_up} dari ${s.valid_tickets} race pack sudah diambil`} />
                <dl><div><dt>Sudah diambil</dt><dd>{number(s.picked_up)}</dd></div><div><dt>Belum diambil</dt><dd>{number(waiting)}</dd></div></dl>
                <Link href="/admin/peserta?pickup=not_collected" className="text-link">Lihat peserta belum mengambil <ArrowUpRight size={16} aria-hidden="true" /></Link>
            </section>
        </div>
        <section className="dashboard-card dashboard-capacity" aria-labelledby="capacity-heading">
            <div className="dashboard-card-heading"><div><p className="eyebrow">KAPASITAS PENDAFTARAN / {number(s.allocated)} SLOT</p><h2 id="capacity-heading">Kuota per batch & kategori</h2></div><Link href="/admin/alokasi" className="text-link">Kelola kuota <ArrowUpRight size={16} aria-hidden="true" /></Link></div>
            <div className="table-wrap" role="region" aria-label="Kuota batch, geser untuk melihat seluruh kolom" tabIndex={0}><table><thead><tr>
                <th scope="col">Batch / Kategori</th><th scope="col">Jalur</th><th scope="col">Kuota</th><th scope="col">Tiket terbit</th><th scope="col">Menunggu</th><th scope="col">Reservasi aktif</th><th scope="col">Tersedia (total)</th>
            </tr></thead><tbody>{allocations.map(a => <tr key={a.id}><td><strong>{a.batch}</strong><small>{a.activity}</small></td><td><span className="dashboard-lane">{a.lane}</span></td><td>{number(a.quota)}</td><td>{number(a.issued)}</td><td>{number(a.pending)}</td><td>{number(a.held)}</td><td><strong className="green">{number(a.available)}</strong></td></tr>)}</tbody></table></div>
            {!allocations.length && <p className="empty">Belum ada alokasi kuota. Tambahkan batch dan alokasi untuk memulai.</p>}
        </section>
    </div>;
}
