import { Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock3, CreditCard, MapPin, Package, XCircle } from 'lucide-react';
import ProfileMenu from '../../components/profile-menu';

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

export default function OrderDetail({ auth, order }) {
    const user = auth?.user;
    const status = statusStyle[order?.status] ?? {
        label: order?.status?.replaceAll('_', ' ') ?? 'Unknown',
        className: 'bg-muted text-muted-foreground ring-1 ring-border',
        Icon: Package,
    };
    const StatusIcon = status.Icon;
    const items = Array.isArray(order?.items) ? order.items : [];

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
                    <Link href="/" className="flex items-center gap-3">
                        <img src="/images/logo.png" alt="Pasaraya logo" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" />
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Pasaraya</p>
                            <p className="text-[10px] text-muted-foreground">Detail pesanan</p>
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
                <Link href="/orders" className="inline-flex items-center gap-2 text-sm text-muted-foreground transition hover:text-primary">
                    <ArrowLeft className="size-4" />
                    Kembali ke pesanan
                </Link>

                <div className="mt-5 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="text-sm font-medium uppercase tracking-[0.2em] text-primary">Pesanan</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight">{order?.order_number}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {order?.store?.name} · {formatDate(order?.created_at)}
                        </p>
                    </div>
                    <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-medium ${status.className}`}>
                        <StatusIcon className="size-4" />
                        {status.label}
                    </span>
                </div>

                <div className="mt-8 grid gap-6 lg:grid-cols-[1.25fr_0.75fr]">
                    <div className="space-y-6">
                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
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
                                    <div key={item.id} className="flex items-center gap-4 rounded-2xl border border-border bg-background p-3">
                                        <img
                                            src={item.image}
                                            alt={item.product_name}
                                            className="size-16 rounded-xl border border-border bg-muted object-cover"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{item.product_name}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.quantity} × {formatPrice(item.unit_price)}
                                            </p>
                                        </div>
                                        <p className="font-semibold">{formatPrice(item.subtotal)}</p>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                            <div className="flex items-center gap-3">
                                <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <MapPin className="size-5" />
                                </span>
                                <h2 className="text-lg font-semibold">Pengiriman</h2>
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
                                <div className="sm:col-span-2">
                                    <dt className="text-muted-foreground">Alamat</dt>
                                    <dd className="mt-1 font-medium">{order?.delivery_address}</dd>
                                </div>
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
                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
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

                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                            <div className="flex items-center gap-3">
                                <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                    <CreditCard className="size-5" />
                                </span>
                                <h2 className="text-lg font-semibold">Pembayaran</h2>
                            </div>
                            <div className="mt-5 space-y-3 text-sm">
                                <div className="flex justify-between gap-3">
                                    <span className="text-muted-foreground">Status</span>
                                    <span className="font-medium">{order?.payment?.status ?? 'Belum tersedia'}</span>
                                </div>
                                <div className="flex justify-between gap-3">
                                    <span className="text-muted-foreground">Referensi</span>
                                    <span className="break-all text-right font-medium">{order?.payment?.reference ?? '-'}</span>
                                </div>
                                <div className="flex justify-between gap-3">
                                    <span className="text-muted-foreground">Metode</span>
                                    <span className="font-medium">{order?.payment?.provider ?? '-'}</span>
                                </div>
                            </div>
                            <p className="mt-4 rounded-2xl border border-border bg-background p-3 text-xs text-muted-foreground">
                                Instruksi pembayaran akan tersedia setelah integrasi gateway pembayaran aktif.
                            </p>
                        </div>
                    </aside>
                </div>
            </section>
        </main>
    );
}
