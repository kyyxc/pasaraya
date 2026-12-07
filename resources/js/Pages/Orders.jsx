import { Link } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Clock3, Package, Store, Truck, XCircle } from 'lucide-react';
import MarketplaceNavigation from '../components/marketplace-navigation';
import MidtransPayButton from '../components/midtrans-pay-button';
import PageBreadcrumbs from '../components/page-breadcrumbs';
import ProfileMenu from '../components/profile-menu';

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
        className: 'bg-blue-500/10 text-blue-700 ring-1 ring-blue-500/20 dark:text-blue-300',
        Icon: CheckCircle2,
    },
    processing: {
        label: 'Sedang diproses',
        className: 'bg-violet-500/10 text-violet-700 ring-1 ring-violet-500/20 dark:text-violet-300',
        Icon: Package,
    },
    ready_for_pickup: {
        label: 'Siap diambil',
        className: 'bg-emerald-500/10 text-emerald-700 ring-1 ring-emerald-500/20 dark:text-emerald-300',
        Icon: Store,
    },
    out_for_delivery: {
        label: 'Sedang dikirim',
        className: 'bg-sky-500/10 text-sky-700 ring-1 ring-sky-500/20 dark:text-sky-300',
        Icon: Truck,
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

const getStatus = (status) => statusStyle[status] ?? {
    label: status?.replaceAll('_', ' ') ?? 'Status tidak tersedia',
    className: 'bg-muted text-muted-foreground ring-1 ring-border',
    Icon: Package,
};

export default function Orders({ auth, orders = {}, flash = {} }) {
    const user = auth?.user;
    const orderList = Array.isArray(orders.data) ? orders.data : [];
    const links = Array.isArray(orders.links) ? orders.links : [];

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="sticky top-0 z-20 border-b border-border bg-background/90 backdrop-blur-sm">
                <div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-3">
                    <Link href="/" className="flex items-center gap-3">
                        <img src="/images/logo.png" alt="Pasaraya" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" />
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Pasaraya</p>
                            <p className="text-[10px] text-muted-foreground">Marketplace lokal</p>
                        </div>
                    </Link>
                    <MarketplaceNavigation />
                    <ProfileMenu user={user} />
                </div>
            </header>

            <div className="mx-auto page-container page-gutter py-8 sm:py-10">
                <PageBreadcrumbs items={[{ label: 'Beranda', href: '/' }, { label: 'Pesanan' }]} />

                <header className="mt-5 flex flex-col gap-5 rounded-[28px] border border-border bg-card p-5 shadow-sm sm:flex-row sm:items-end sm:justify-between sm:p-7">
                    <div>
                        <p className="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Area pembeli</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Pesanan saya</h1>
                        <p className="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground">Lihat perkembangan pesanan, lanjutkan pembayaran, dan buka detail transaksi Anda.</p>
                    </div>
                    <div className="flex shrink-0 items-center gap-3 rounded-2xl border border-primary/15 bg-primary/5 px-4 py-3">
                        <span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary"><Package className="size-5" /></span>
                        <div>
                            <p className="text-xs text-muted-foreground">Total pesanan</p>
                            <p className="text-lg font-semibold text-foreground">{orders.total ?? orderList.length}</p>
                        </div>
                    </div>
                </header>

                {flash.success ? (
                    <div role="status" className="mt-5 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">
                        {flash.success}
                    </div>
                ) : null}

                <section className="mt-7 space-y-4" aria-label="Daftar pesanan">
                    {orderList.length > 0 ? orderList.map((order) => {
                        const status = getStatus(order.status);
                        const StatusIcon = status.Icon;
                        const items = Array.isArray(order.items) ? order.items : [];
                        const itemCount = items.reduce((count, item) => count + Number(item.quantity || 0), 0);

                        return (
                            <article key={order.id} className="overflow-hidden rounded-[26px] border border-border bg-card shadow-sm transition hover:border-primary/30 hover:shadow-md">
                                <Link href={`/orders/${order.id}`} className="group block p-5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary sm:p-6">
                                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                        <div className="min-w-0">
                                            <p className="text-xs font-medium uppercase tracking-[0.14em] text-muted-foreground">Nomor pesanan</p>
                                            <h2 className="mt-1 break-all text-base font-semibold text-foreground group-hover:text-primary">{order.order_number}</h2>
                                            <p className="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                                                <span>{order.store?.name || 'Nama toko tidak tersedia'}</span>
                                                <span aria-hidden="true">·</span>
                                                <time dateTime={order.created_at}>{formatDate(order.created_at)}</time>
                                            </p>
                                        </div>
                                        <span className={`inline-flex w-fit shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium ${status.className}`}>
                                            <StatusIcon className="size-3.5" />
                                            {status.label}
                                        </span>
                                    </div>

                                    <div className="mt-5 flex flex-col gap-4 border-t border-border pt-4 sm:flex-row sm:items-center">
                                        <div className="flex min-w-0 flex-1 items-center gap-3">
                                            <div className="flex shrink-0 -space-x-2">
                                                {items.slice(0, 3).map((item) => (
                                                    <img
                                                        key={item.id}
                                                        src={item.image || '/images/producs/image_1.webp'}
                                                        alt={item.product_name}
                                                        className="size-11 rounded-xl border-2 border-card bg-muted object-cover"
                                                    />
                                                ))}
                                                {items.length === 0 ? <span className="flex size-11 items-center justify-center rounded-xl border border-border bg-muted text-muted-foreground"><Package className="size-5" /></span> : null}
                                            </div>
                                            <div className="min-w-0">
                                                <p className="font-medium text-foreground">{itemCount} barang</p>
                                                <p className="text-xs text-muted-foreground">{order.payment?.status ? `Pembayaran: ${order.payment.status.replaceAll('_', ' ')}` : 'Detail pembayaran belum tersedia'}</p>
                                            </div>
                                        </div>
                                        <div className="flex items-center justify-between gap-4 sm:justify-end">
                                            <div className="text-left sm:text-right">
                                                <p className="text-xs text-muted-foreground">Total pembayaran</p>
                                                <p className="mt-0.5 text-lg font-semibold text-foreground">{formatPrice(order.total)}</p>
                                            </div>
                                            <ArrowRight className="size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-primary" />
                                        </div>
                                    </div>
                                </Link>

                                {order.payment?.can_pay ? (
                                    <div className="flex flex-col gap-2 border-t border-border bg-muted/20 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                                        <p className="text-sm text-muted-foreground">Selesaikan pembayaran untuk mulai memproses pesanan.</p>
                                        <MidtransPayButton orderId={order.id} />
                                    </div>
                                ) : null}
                            </article>
                        );
                    }) : (
                        <div className="rounded-[28px] border border-dashed border-border bg-card px-6 py-12 text-center shadow-sm sm:px-10">
                            <span className="mx-auto flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary"><Package className="size-7" /></span>
                            <h2 className="mt-4 text-xl font-semibold text-foreground">Belum ada pesanan</h2>
                            <p className="mx-auto mt-2 max-w-md text-sm leading-6 text-muted-foreground">Pesanan yang Anda buat akan muncul di sini. Jelajahi produk lokal untuk memulai.</p>
                            <Link href="/products" className="mt-6 inline-flex items-center justify-center gap-2 rounded-full bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground transition hover:bg-primary/90">
                                Jelajahi produk
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    )}
                </section>

                {links.length > 1 ? (
                    <nav aria-label="Halaman pesanan" className="mt-8 flex flex-wrap items-center justify-center gap-2">
                        {links.map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url ?? '#'}
                                aria-current={link.active ? 'page' : undefined}
                                className={`rounded-xl border px-3 py-2 text-xs font-medium transition ${
                                    link.active
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-muted-foreground hover:border-primary/40 hover:text-primary'
                                } ${link.url ? '' : 'pointer-events-none opacity-50'}`}
                            >
                                {link.label}
                            </Link>
                        ))}
                    </nav>
                ) : null}
            </div>
        </main>
    );
}
