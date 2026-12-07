import { Link, router, usePage } from '@inertiajs/react';
import MarketplaceNavigation from '../../components/marketplace-navigation';
import PageBreadcrumbs from '../../components/page-breadcrumbs';
import { ArrowLeft, CheckCircle2, Clock3, CreditCard, MapPin, Package, Store, XCircle } from 'lucide-react';
import ProfileMenu from '../../components/profile-menu';
import MidtransPayButton from '../../components/midtrans-pay-button';

const formatPrice = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const formatDate = (value) => {
    if (!value) {
        return 'Tidak tersedia';
    }

    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
};

const statusStyle = {
    pending_payment: {
        label: 'Menunggu pembayaran',
        className: 'bg-amber-500/10 text-amber-700 ring-1 ring-amber-500/20 dark:text-amber-300',
        Icon: Clock3,
    },
    confirmed: {
        label: 'Dikonfirmasi',
        className: 'bg-emerald-500/10 text-emerald-700 ring-1 ring-emerald-500/20 dark:text-emerald-300',
        Icon: CheckCircle2,
    },
    processing: {
        label: 'Sedang diproses',
        className: 'bg-sky-500/10 text-sky-700 ring-1 ring-sky-500/20 dark:text-sky-300',
        Icon: Package,
    },
    ready_for_pickup: {
        label: 'Siap diambil',
        className: 'bg-violet-500/10 text-violet-700 ring-1 ring-violet-500/20 dark:text-violet-300',
        Icon: Package,
    },
    out_for_delivery: {
        label: 'Dalam pengiriman',
        className: 'bg-indigo-500/10 text-indigo-700 ring-1 ring-indigo-500/20 dark:text-indigo-300',
        Icon: Package,
    },
    completed: {
        label: 'Selesai',
        className: 'bg-emerald-500/10 text-emerald-700 ring-1 ring-emerald-500/20 dark:text-emerald-300',
        Icon: CheckCircle2,
    },
    cancelled: {
        label: 'Dibatalkan',
        className: 'bg-rose-500/10 text-rose-700 ring-1 ring-rose-500/20 dark:text-rose-300',
        Icon: XCircle,
    },
};

export default function OrderDetail({ auth, order }) {
    const { props } = usePage();
    const user = auth?.user;
    const status = statusStyle[order?.status] ?? {
        label: order?.status?.replaceAll('_', ' ') ?? 'Unknown',
        className: 'bg-muted text-muted-foreground ring-1 ring-border',
        Icon: Package,
    };
    const StatusIcon = status.Icon;
    const items = Array.isArray(order?.items) ? order.items : [];
    const confirmReceived = () => router.patch(`/orders/${order.id}/received`, {}, { preserveScroll: true });
    const cancelOrder = () => {
        if (window.confirm('Batalkan pesanan ini? Pembayaran yang sedang diproses harus lebih dulu dibatalkan oleh Midtrans.')) {
            router.post(`/orders/${order.id}/cancel`, {}, { preserveScroll: true });
        }
    };

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm">
                <div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-3">
                    <Link href="/" className="flex items-center gap-3">
                        <img src="/images/logo.png" alt="Pasaraya logo" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" />
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Pasaraya</p>
                            <p className="text-[10px] text-muted-foreground">Detail pesanan</p>
                        </div>
                    </Link>
                    <MarketplaceNavigation />
                    <ProfileMenu user={user} />
                </div>
            </header>

            <section className="mx-auto page-container page-gutter py-6 sm:py-10">
                <PageBreadcrumbs items={[{ label: 'Beranda', href: '/' }, { label: 'Pesanan', href: '/orders' }, { label: order?.order_number ?? 'Detail pesanan' }]} />

                <header className="mt-5 rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-7">
                    <Link href="/orders" className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground transition hover:text-primary">
                        <ArrowLeft className="size-4" /> Kembali ke pesanan
                    </Link>
                    <div className="mt-5 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                        <div className="min-w-0">
                            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Rincian transaksi</p>
                            <h1 className="mt-2 break-all text-2xl font-semibold tracking-tight sm:text-3xl">{order?.order_number}</h1>
                            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5"><Store className="size-4" />{order?.store?.name}</span>
                                <time dateTime={order?.created_at}>{formatDate(order?.created_at)}</time>
                            </div>
                        </div>
                        <span className={`inline-flex w-fit shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-medium ${status.className}`}>
                            <StatusIcon className="size-4" />{status.label}
                        </span>
                    </div>
                </header>

                {props.flash?.success ? <div role="status" className="mt-5 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">{props.flash.success}</div> : null}

                <div className="mt-6 grid gap-5 lg:grid-cols-[minmax(0,1.35fr)_minmax(300px,0.75fr)] lg:gap-6">
                    <div className="space-y-6">
                        <div className="rounded-[26px] border border-border bg-card p-5 shadow-sm sm:p-6">
                            <div className="flex items-center gap-3">
                                <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <Package className="size-5" />
                                </span>
                                <div>
                                    <h2 className="text-lg font-semibold">Produk Pesanan</h2>
                                    <p className="text-xs text-muted-foreground">{items.reduce((count, item) => count + item.quantity, 0)} barang</p>
                                </div>
                            </div>

                            <div className="mt-5 space-y-3">
                                {items.map((item) => (
                                    <div key={item.id} className="flex flex-wrap items-center gap-3 rounded-2xl border border-border bg-background p-3 sm:flex-nowrap sm:gap-4">
                                        <img
                                            src={item.image || '/images/producs/image_1.webp'}
                                            alt={item.product_name}
                                            className="size-16 rounded-xl border border-border bg-muted object-cover"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{item.product_name}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.quantity} × {formatPrice(item.unit_price)}
                                            </p>
                                        </div>
                                        <p className="ml-auto text-sm font-semibold sm:ml-0">{formatPrice(item.subtotal)}</p>
                                    </div>
                                ))}
                                {items.length === 0 ? <p className="rounded-2xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">Rincian produk tidak tersedia.</p> : null}
                            </div>
                        </div>

                        <div className="rounded-[26px] border border-border bg-card p-5 shadow-sm sm:p-6">
                            <div className="flex items-center gap-3">
                                <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <MapPin className="size-5" />
                                </span>
                                <h2 className="text-lg font-semibold">{order?.delivery?.method === 'pickup' ? 'Pengambilan di toko' : 'Pengiriman'}</h2>
                            </div>
                            <dl className="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                                <div>
                                    <dt className="text-muted-foreground">Nama penerima</dt>
                                    <dd className="mt-1 font-medium">{order?.recipient_name}</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">Nomor telepon</dt>
                                    <dd className="mt-1 font-medium">{order?.recipient_phone}</dd>
                                </div>
                                {order?.delivery?.method === 'pickup' ? (
                                    <div className="sm:col-span-2">
                                        <dt className="text-muted-foreground">Lokasi pengambilan</dt>
                                        <dd className="mt-1 font-medium">{order.delivery.pickup_location || 'Hubungi toko untuk memastikan lokasi pengambilan.'}</dd>
                                    </div>
                                ) : (
                                    <div className="sm:col-span-2">
                                        <dt className="text-muted-foreground">Alamat pengiriman</dt>
                                        <dd className="mt-1 font-medium">{order?.delivery_address}</dd>
                                    </div>
                                )}
                                {order?.delivery?.tracking_number ? <div className="sm:col-span-2 rounded-2xl border border-primary/20 bg-primary/5 p-4"><dt className="text-xs font-medium text-muted-foreground">Informasi pelacakan</dt><dd className="mt-1 font-semibold">{order.delivery.carrier}: {order.delivery.tracking_number}</dd>{order.delivery.tracking_url ? <a href={order.delivery.tracking_url} target="_blank" rel="noreferrer" className="mt-2 inline-flex text-sm text-primary underline">Lacak paket</a> : null}</div> : null}
                                {order?.buyer_note ? (
                                    <div className="sm:col-span-2">
                                        <dt className="text-muted-foreground">Catatan</dt>
                                        <dd className="mt-1 font-medium">{order.buyer_note}</dd>
                                    </div>
                                ) : null}
                            </dl>
                        </div>
                    </div>

                    <aside className="h-fit space-y-6">
                        {order?.can_confirm_received ? (
                            <div className="rounded-[26px] border border-primary/20 bg-primary/5 p-5 shadow-sm sm:p-6">
                                <h2 className="font-semibold">Pesanan sudah diterima?</h2>
                                <p className="mt-1 text-sm text-muted-foreground">Konfirmasi penerimaan untuk menyelesaikan pesanan.</p>
                                <button type="button" onClick={confirmReceived} className="mt-4 inline-flex w-full items-center justify-center rounded-xl bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground transition hover:bg-primary/90">
                                    Konfirmasi pesanan diterima
                                </button>
                            </div>
                        ) : null}
                        {order?.payment?.can_pay ? (
                            <div className="rounded-[26px] border border-amber-500/20 bg-amber-500/5 p-5 shadow-sm sm:p-6">
                                <h2 className="font-semibold">Pembayaran belum selesai</h2>
                                <p className="mt-1 text-sm text-muted-foreground">Lanjutkan pembayaran untuk mulai memproses pesanan.</p>
                                <div className="mt-4"><MidtransPayButton orderId={order.id} /></div>
                            </div>
                        ) : null}
                        {order?.can_cancel ? (
                            <div className="rounded-[26px] border border-destructive/20 bg-destructive/5 p-5 shadow-sm sm:p-6">
                                <h2 className="font-semibold">Batalkan pesanan?</h2>
                                <p className="mt-1 text-sm text-muted-foreground">Stok akan dikembalikan setelah pembatalan pembayaran berhasil dikonfirmasi.</p>
                                {props.errors?.order ? <p role="alert" className="mt-3 text-sm text-destructive">{props.errors.order}</p> : null}
                                <button type="button" onClick={cancelOrder} className="mt-4 inline-flex w-full items-center justify-center rounded-xl border border-destructive/30 px-4 py-2.5 text-sm font-medium text-destructive transition hover:bg-destructive/10">Batalkan pesanan</button>
                            </div>
                        ) : null}
                        <div className="rounded-[26px] border border-border bg-card p-5 shadow-sm sm:p-6">
                            <h2 className="text-lg font-semibold">Ringkasan pembayaran</h2>
                            <div className="mt-5 space-y-2 text-sm text-muted-foreground">
                                <div className="flex justify-between"><span>Subtotal</span><span className="text-foreground">{formatPrice(order?.subtotal)}</span></div>
                                <div className="flex justify-between"><span>Pengiriman</span><span className="text-foreground">{formatPrice(order?.delivery_fee)}</span></div>
                                <div className="flex justify-between"><span>Diskon</span><span className="text-foreground">-{formatPrice(order?.discount_amount)}</span></div>
                            </div>
                            <div className="my-5 h-px bg-border" />
                            <div className="flex items-center justify-between text-base font-semibold">
                                <span>Total</span>
                                <span>{formatPrice(order?.total)}</span>
                            </div>
                        </div>

                        <div className="rounded-[26px] border border-border bg-card p-5 shadow-sm sm:p-6">
                            <div className="flex items-center gap-3">
                                <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <CreditCard className="size-5" />
                                </span>
                                <h2 className="text-lg font-semibold">Pembayaran</h2>
                            </div>
                            <div className="mt-5 space-y-3 text-sm">
                                <div className="flex justify-between gap-3">
                                    <span className="text-muted-foreground">Status</span>
                                    <span className="font-medium capitalize">{(order?.payment?.status ?? 'Belum tersedia').replaceAll('_', ' ')}</span>
                                </div>
                                <div className="flex justify-between gap-3">
                                    <span className="text-muted-foreground">Referensi</span>
                                    <span className="break-all text-right font-medium">{order?.payment?.reference ?? '-'}</span>
                                </div>
                                <div className="flex justify-between gap-3">
                                    <span className="text-muted-foreground">Metode</span>
                                    <span className="font-medium capitalize">{order?.payment?.payment_type ?? order?.payment?.method ?? order?.payment?.provider ?? '-'}</span>
                                </div>
                                {order?.payment?.paid_at ? <div className="flex justify-between gap-3"><span className="text-muted-foreground">Dibayar pada</span><span className="text-right font-medium">{formatDate(order.payment.paid_at)}</span></div> : null}
                            </div>
                            <p className="mt-4 rounded-2xl border border-border bg-background p-3 text-xs text-muted-foreground">
                                {order?.payment?.provider === 'midtrans' ? 'Pembayaran diproses melalui Midtrans.' : 'Pembayaran diproses sesuai metode yang dipilih.'}
                            </p>
                        </div>
                    </aside>
                </div>
            </section>
        </main>
    );
}
