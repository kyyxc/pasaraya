import { Link } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Clock3, Package, XCircle } from 'lucide-react';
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
    label: status?.replaceAll('_', ' ') ?? 'Unknown',
    className: 'bg-muted text-muted-foreground ring-1 ring-border',
    Icon: Package,
};

export default function Orders({ auth, orders = {}, flash = {} }) {
    const user = auth?.user;
    const orderList = Array.isArray(orders.data) ? orders.data : [];
    const links = Array.isArray(orders.links) ? orders.links : [];

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
                    <Link href="/" className="flex items-center gap-3">
                        <img src="/images/logo.png" alt="Pasaraya logo" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" />
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Pasaraya</p>
                            <p className="text-[10px] text-muted-foreground">Pesanan Anda</p>
                        </div>
                    </Link>
                    <nav className="hidden items-center gap-6 text-sm font-medium text-muted-foreground md:flex">
                        <Link href="/">Beranda</Link>
                        <Link href="/products">Produk</Link>
                        <Link href="/cart">Keranjang</Link>
                        <Link href="/orders">Pesanan</Link>
                    </nav>
                    <ProfileMenu user={user} />
                </div>
            </header>

            <section className="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
                <div>
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-primary">Pesanan</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight">Riwayat pesanan</h1>
                    <p className="mt-1 text-sm text-muted-foreground">Pantau status pesanan dan pembayaran Anda.</p>
                </div>

                {flash.success ? (
                    <div className="mt-6 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">
                        {flash.success}
                    </div>
                ) : null}

                <div className="mt-8 space-y-4">
                    {orderList.length > 0 ? orderList.map((order) => {
                        const status = getStatus(order.status);
                        const StatusIcon = status.Icon;

                        return (
                            <Link
                                key={order.id}
                                href={`/orders/${order.id}`}
                                className="block rounded-[28px] border border-border bg-card p-5 shadow-sm transition hover:border-primary/40 sm:p-6"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p className="text-sm font-semibold text-foreground">{order.order_number}</p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {order.store?.name} · {formatDate(order.created_at)}
                                        </p>
                                    </div>
                                    <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium ${status.className}`}>
                                        <StatusIcon className="size-3.5" />
                                        {status.label}
                                    </span>
                                </div>

                                <div className="mt-5 flex items-center gap-4 border-t border-border pt-4">
                                    <div className="flex -space-x-2">
                                        {order.items.slice(0, 3).map((item) => (
                                            <img
                                                key={item.id}
                                                src={item.image}
                                                alt={item.product_name}
                                                className="size-10 rounded-xl border-2 border-card bg-muted object-cover"
                                            />
                                        ))}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {order.items.reduce((count, item) => count + item.quantity, 0)} barang
                                    </p>
                                    <div className="ml-auto text-right">
                                        <p className="text-xs text-muted-foreground">Total</p>
                                        <p className="text-lg font-semibold text-foreground">{formatPrice(order.total)}</p>
                                    </div>
                                    <ArrowRight className="size-4 text-muted-foreground" />
                                </div>
                            </Link>
                        );
                    }) : (
                        <div className="rounded-[28px] border border-dashed border-border bg-card p-10 text-center">
                            <Package className="mx-auto size-10 text-muted-foreground" />
                            <p className="mt-4 text-lg font-semibold">Belum ada pesanan.</p>
                            <p className="mt-1 text-sm text-muted-foreground">Mulai belanja untuk membuat pesanan pertama Anda.</p>
                            <Link href="/products" className="mt-6 inline-flex items-center gap-2 rounded-full bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground">
                                Jelajahi produk
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    )}
                </div>

                {links.length > 1 ? (
                    <nav className="mt-8 flex flex-wrap items-center justify-center gap-2">
                        {links.map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url ?? '#'}
                                className={`rounded-full border px-3 py-1.5 text-xs font-medium transition ${
                                    link.active
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-muted-foreground hover:text-primary'
                                } ${link.url ? '' : 'pointer-events-none opacity-50'}`}
                            >
                                {link.label}
                            </Link>
                        ))}
                    </nav>
                ) : null}
            </section>
        </main>
    );
}
