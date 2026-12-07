import { Link, router } from '@inertiajs/react';
import {
    BarChart3,
    Boxes,
    CalendarRange,
    MessageSquare,
    Package,
    PackageCheck,
    Search,
    Settings,
    ShoppingBag,
    ShoppingCart,
    Store,
    TrendingUp,
    TriangleAlert,
    UserCircle2,
} from 'lucide-react';
import { useState } from 'react';
import ProfileMenu from '../../components/profile-menu';
import SellerSidebar from '../../components/seller-sidebar';
import { Button } from '../../components/ui/button';

const formatCurrency = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const formatDate = (value) => {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
    }).format(new Date(value));
};

const statusBadgeClass = {
    pending_payment: 'bg-amber-500/10 text-amber-700 ring-1 ring-amber-500/20 dark:text-amber-300',
    confirmed: 'bg-blue-500/10 text-blue-700 ring-1 ring-blue-500/20 dark:text-blue-300',
    processing: 'bg-violet-500/10 text-violet-700 ring-1 ring-violet-500/20 dark:text-violet-300',
    ready_for_pickup: 'bg-emerald-500/10 text-emerald-700 ring-1 ring-emerald-500/20 dark:text-emerald-300',
    out_for_delivery: 'bg-sky-500/10 text-sky-700 ring-1 ring-sky-500/20 dark:text-sky-300',
    completed: 'bg-emerald-500/10 text-emerald-700 ring-1 ring-emerald-500/20 dark:text-emerald-300',
    cancelled: 'bg-rose-500/10 text-rose-700 ring-1 ring-rose-500/20 dark:text-rose-300',
};

const statusLabel = {
    pending_payment: 'Menunggu Pembayaran',
    confirmed: 'Terkonfirmasi',
    processing: 'Sedang Diproses',
    ready_for_pickup: 'Siap Diambil',
    out_for_delivery: 'Sedang Dikirim',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
};

export default function SellerOrders({ auth, store = null, orders = [], filters = {}, pagination = {}, statuses = [], flash = {} }) {
    const user = auth?.user;
    const [query, setQuery] = useState(filters.q || '');
    const [status, setStatus] = useState(filters.status || 'all');
    const [startDate, setStartDate] = useState(filters.start_date || '');
    const [endDate, setEndDate] = useState(filters.end_date || '');
    const [updatingOrderId, setUpdatingOrderId] = useState(null);
    const [deliveryDrafts, setDeliveryDrafts] = useState({});
    const [refundDrafts, setRefundDrafts] = useState({});

    const applyFilters = () => router.get('/seller/orders', {
        q: query.trim() || undefined,
        status: status === 'all' ? undefined : status,
        start_date: startDate || undefined,
        end_date: endDate || undefined,
    }, { preserveState: true, replace: true });

    const updateOrderStatus = (order, nextStatus) => {
        setUpdatingOrderId(order.id);
        router.patch(`/seller/orders/${order.id}/status`, { status: nextStatus }, {
            preserveScroll: true,
            onFinish: () => setUpdatingOrderId(null),
        });
    };

    const saveDelivery = (event, order) => {
        event.preventDefault();
        const data = deliveryDrafts[order.id] ?? {};
        router.put(`/seller/orders/${order.id}/delivery`, data, { preserveScroll: true });
    };

    const requestRefund = (event, order) => {
        event.preventDefault();
        router.post(`/seller/orders/${order.id}/refund-requests`, refundDrafts[order.id] ?? {}, { preserveScroll: true });
    };

    return (
        <main className="min-h-screen bg-background text-foreground">
            <SellerSidebar currentPath="/seller/orders" store={store} />

            <div className="lg:pl-72">
                <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm">
                    <div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-4">
                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-[0.18em] text-primary">Pesanan</p>
                            <h1 className="mt-1 text-2xl font-semibold text-foreground">Manajemen Pesanan</h1>
                        </div>
                        <div className="flex items-center gap-3">
                            <Button type="button" variant="outline" asChild>
                                <Link href="/seller/dashboard">Kembali ke dashboard</Link>
                            </Button>
                            <ProfileMenu user={user} />
                        </div>
                    </div>
                </header>

                <div className="mx-auto page-container page-gutter py-6">
                    {flash.success ? <div className="mb-4 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">{flash.success}</div> : null}
                    <section className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex flex-1 flex-col gap-3 sm:flex-row">
                            <label className="relative block flex-1">
                                <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                <input
                                    value={query}
                                    onChange={(event) => setQuery(event.target.value)}
                                    onKeyDown={(event) => { if (event.key === 'Enter') applyFilters(); }}
                                    placeholder="Cari nomor atau pembeli"
                                    className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                />
                            </label>
                            <select
                                value={status}
                                onChange={(event) => { setStatus(event.target.value); router.get('/seller/orders', { ...filters, status: event.target.value === 'all' ? undefined : event.target.value, page: 1 }, { preserveState: true, replace: true }); }}
                                className="rounded-xl border border-border bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                            >
                                <option value="all">Semua status</option>
                                {statuses.map((statusOption) => (
                                    <option key={statusOption} value={statusOption}>{statusLabel[statusOption] ?? statusOption}</option>
                                ))}
                            </select>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <CalendarRange className="size-4 text-muted-foreground" />
                            <input type="date" aria-label="Dari tanggal" value={startDate} onChange={(event) => setStartDate(event.target.value)} className="rounded-xl border border-border bg-background px-2 py-2 text-xs" />
                            <input type="date" aria-label="Sampai tanggal" value={endDate} onChange={(event) => setEndDate(event.target.value)} className="rounded-xl border border-border bg-background px-2 py-2 text-xs" />
                            <button type="button" onClick={applyFilters} className="rounded-xl bg-primary px-3 py-2 text-xs font-semibold text-primary-foreground">Terapkan</button>
                        </div>
                    </div>

                    <div className="mt-6 overflow-hidden rounded-[24px] border border-border">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-border text-left text-sm">
                                <thead className="bg-muted/60">
                                    <tr>
                                        <th className="px-4 py-3 font-medium text-muted-foreground">Nomor Pesanan</th>
                                        <th className="px-4 py-3 font-medium text-muted-foreground">Pembeli</th>
                                        <th className="px-4 py-3 font-medium text-muted-foreground">Tanggal</th>
                                        <th className="px-4 py-3 font-medium text-muted-foreground">Total</th>
                                        <th className="px-4 py-3 font-medium text-muted-foreground">Status</th>
                                        <th className="px-4 py-3 font-medium text-muted-foreground">Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border bg-background">
                                    {orders.length === 0 ? (
                                        <tr>
                                            <td colSpan={6} className="px-4 py-10 text-center text-muted-foreground">
                                                Belum ada pesanan untuk toko ini.
                                            </td>
                                        </tr>
                                    ) : (
                                        orders.map((order) => (
                                            <tr key={order.id}>
                                                <td className="px-4 py-3 font-medium text-foreground">{order.order_number}</td>
                                                <td className="px-4 py-3 text-muted-foreground">{order.buyer_name || order.buyer_email || 'Pelanggan'}</td>
                                                <td className="px-4 py-3 text-muted-foreground">{formatDate(order.created_at)}</td>
                                                <td className="px-4 py-3 font-medium text-foreground">{formatCurrency(order.total)}</td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-col items-start gap-1.5">
                                                        <span className={`inline-flex rounded-full px-2.5 py-1 text-[11px] font-medium ${statusBadgeClass[order.status] ?? 'bg-muted text-foreground'}`}>
                                                            {statusLabel[order.status] ?? order.status}
                                                        </span>
                                                        <span className="text-[11px] text-muted-foreground">Pembayaran: {order.payment_status ?? 'belum tersedia'}</span>
                                                        {order.delivery?.method ? <span className="text-[11px] text-muted-foreground">{order.delivery.method === 'pickup' ? 'Diambil di toko' : 'Diantar ke alamat'}</span> : null}
                                                        {order.refund_request ? <span className="text-[11px] text-muted-foreground">Refund: {order.refund_request.status} · {formatCurrency(order.refund_request.amount)}</span> : null}
                                                        {order.delivery?.tracking_number ? <a href={order.delivery.tracking_url || '#'} target={order.delivery.tracking_url ? '_blank' : undefined} rel="noreferrer" className="text-xs text-primary">{order.delivery.carrier}: {order.delivery.tracking_number}</a> : null}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex min-w-48 flex-col items-start gap-2">
                                                    {order.status === 'confirmed' ? (
                                                        <Button type="button" size="sm" disabled={updatingOrderId === order.id || !['paid', 'partially_refunded'].includes(order.payment_status)} onClick={() => updateOrderStatus(order, 'processing')}>
                                                            {updatingOrderId === order.id ? 'Memproses…' : 'Mulai proses'}
                                                        </Button>
                                                    ) : order.status === 'processing' ? (
                                                        <div className="flex flex-wrap gap-2">
                                                            {(!order.delivery?.method || order.delivery.method === 'pickup') ? (
                                                                <Button type="button" size="sm" variant="outline" disabled={updatingOrderId === order.id} onClick={() => updateOrderStatus(order, 'ready_for_pickup')}>
                                                                    Siap diambil
                                                                </Button>
                                                            ) : null}
                                                            {(!order.delivery?.method || order.delivery.method === 'seller_delivery') ? (
                                                                <Button type="button" size="sm" disabled={updatingOrderId === order.id} onClick={() => updateOrderStatus(order, 'out_for_delivery')}>
                                                                    Kirim pesanan
                                                                </Button>
                                                            ) : null}
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">{order.status === 'completed' ? 'Pesanan selesai' : '—'}</span>
                                                    )}
                                                    {order.status === 'out_for_delivery' ? <details className="w-full rounded-xl border border-border p-2"><summary className="cursor-pointer text-xs font-medium">Atur resi / pelacakan</summary><form onSubmit={(event) => saveDelivery(event, order)} className="mt-2 space-y-2">
                                                        <input required maxLength={100} placeholder="Nama kurir / jasa" value={deliveryDrafts[order.id]?.carrier ?? order.delivery?.carrier ?? ''} onChange={(event) => setDeliveryDrafts((current) => ({ ...current, [order.id]: { ...current[order.id], carrier: event.target.value, tracking_number: current[order.id]?.tracking_number ?? order.delivery?.tracking_number ?? '', tracking_url: current[order.id]?.tracking_url ?? order.delivery?.tracking_url ?? '' } }))} className="w-full rounded-lg border border-border bg-background px-2 py-1.5 text-xs" />
                                                        <input required maxLength={120} placeholder="Nomor resi" value={deliveryDrafts[order.id]?.tracking_number ?? order.delivery?.tracking_number ?? ''} onChange={(event) => setDeliveryDrafts((current) => ({ ...current, [order.id]: { ...current[order.id], carrier: current[order.id]?.carrier ?? order.delivery?.carrier ?? '', tracking_number: event.target.value, tracking_url: current[order.id]?.tracking_url ?? order.delivery?.tracking_url ?? '' } }))} className="w-full rounded-lg border border-border bg-background px-2 py-1.5 text-xs" />
                                                        <input type="url" maxLength={2048} placeholder="URL tracking (opsional)" value={deliveryDrafts[order.id]?.tracking_url ?? order.delivery?.tracking_url ?? ''} onChange={(event) => setDeliveryDrafts((current) => ({ ...current, [order.id]: { ...current[order.id], carrier: current[order.id]?.carrier ?? order.delivery?.carrier ?? '', tracking_number: current[order.id]?.tracking_number ?? order.delivery?.tracking_number ?? '', tracking_url: event.target.value } }))} className="w-full rounded-lg border border-border bg-background px-2 py-1.5 text-xs" />
                                                        <button className="rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-primary-foreground">Simpan resi</button>
                                                    </form></details> : null}
                                                    {order.payment_status === 'paid' && order.status !== 'cancelled' && !['requested', 'processing', 'completed'].includes(order.refund_request?.status) ? <details className="w-full rounded-xl border border-border p-2"><summary className="cursor-pointer text-xs font-medium">Ajukan refund</summary><form onSubmit={(event) => requestRefund(event, order)} className="mt-2 space-y-2">
                                                        <input required type="number" min="1" max={Math.round(order.total)} placeholder="Nominal rupiah" value={refundDrafts[order.id]?.amount ?? ''} onChange={(event) => setRefundDrafts((current) => ({ ...current, [order.id]: { ...current[order.id], amount: Number(event.target.value), reason: current[order.id]?.reason ?? '' } }))} className="w-full rounded-lg border border-border bg-background px-2 py-1.5 text-xs" />
                                                        <textarea required minLength={5} maxLength={2000} rows={2} placeholder="Alasan refund" value={refundDrafts[order.id]?.reason ?? ''} onChange={(event) => setRefundDrafts((current) => ({ ...current, [order.id]: { ...current[order.id], amount: current[order.id]?.amount ?? '', reason: event.target.value } }))} className="w-full rounded-lg border border-border bg-background px-2 py-1.5 text-xs" />
                                                        <button className="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold">Kirim untuk review admin</button>
                                                    </form></details> : null}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="text-sm text-muted-foreground">{pagination.total ?? 0} pesanan</div>
                        <div className="flex items-center gap-2">
                            <Button type="button" variant="outline" size="sm" disabled={(pagination.current_page ?? 1) <= 1} onClick={() => router.get('/seller/orders', { ...filters, page: (pagination.current_page ?? 1) - 1 }, { preserveState: true })}>Sebelumnya</Button>
                            <span className="text-sm text-muted-foreground">Halaman {pagination.current_page ?? 1}</span>
                            <Button type="button" variant="outline" size="sm" disabled={(pagination.current_page ?? 1) >= (pagination.last_page ?? 1)} onClick={() => router.get('/seller/orders', { ...filters, page: (pagination.current_page ?? 1) + 1 }, { preserveState: true })}>Selanjutnya</Button>
                        </div>
                    </div>
                </section>
                </div>
            </div>
        </main>
    );
}
