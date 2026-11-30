import { Link, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CreditCard, Info, MapPin, Package } from 'lucide-react';
import { useMemo, useState } from 'react';
import ProfileMenu from '../components/profile-menu';
import { getCartItems, saveCartItems } from '../lib/cart';

const formatPrice = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

export default function Checkout({
    auth,
    errors = {},
    deliveryFee = 25000,
    discountThreshold = 300000,
    discountAmount = 30000,
}) {
    const user = auth?.user;
    const [items] = useState(() => (user ? getCartItems(user.id) : []));
    const [form, setForm] = useState({
        recipient_name: [user?.first_name, user?.last_name].filter(Boolean).join(' '),
        recipient_phone: user?.phone ?? '',
        delivery_address: '',
        buyer_note: '',
    });
    const [isSubmitting, setIsSubmitting] = useState(false);

    const groups = useMemo(() => {
        const grouped = new Map();

        items.forEach((item) => {
            const key = item.store_slug || item.seller || 'pasaraya';
            if (!grouped.has(key)) {
                grouped.set(key, { key, seller: item.seller || 'Pasaraya Seller', items: [] });
            }
            grouped.get(key).items.push(item);
        });

        return [...grouped.values()].map((group) => {
            const subtotal = group.items.reduce((total, item) => total + Number(item.price || 0) * Number(item.qty || 0), 0);
            const discount = subtotal >= discountThreshold ? discountAmount : 0;

            return {
                ...group,
                subtotal,
                shipping: subtotal > 0 ? deliveryFee : 0,
                discount,
                total: Math.max(0, subtotal + (subtotal > 0 ? deliveryFee : 0) - discount),
            };
        });
    }, [items, deliveryFee, discountThreshold, discountAmount]);

    const grandTotal = groups.reduce((total, group) => total + group.total, 0);

    const updateField = (field, value) => {
        setForm((current) => ({ ...current, [field]: value }));
    };

    const submitCheckout = (event) => {
        event.preventDefault();
        if (items.length === 0 || isSubmitting) {
            return;
        }

        setIsSubmitting(true);
        router.post('/checkout', {
            items: items.map((item) => ({ product_id: item.id, qty: item.qty })),
            ...form,
        }, {
            preserveScroll: true,
            onFinish: () => setIsSubmitting(false),
            onSuccess: () => {
                if (user) {
                    saveCartItems([], user.id);
                }
            },
        });
    };

    const fieldError = (field) => (
        errors[field] ? <p className="mt-1.5 text-xs text-destructive">{errors[field]}</p> : null
    );

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
                    <Link href="/" className="flex items-center gap-3">
                        <img src="/images/logo.png" alt="Pasaraya logo" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" />
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Pasaraya</p>
                            <p className="text-[10px] text-muted-foreground">Checkout</p>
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

            <section className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <Link href="/cart" className="inline-flex items-center gap-2 text-sm text-muted-foreground transition hover:text-primary">
                    <ArrowLeft className="size-4" />
                    Kembali ke keranjang
                </Link>

                <div className="mt-5 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-sm font-medium uppercase tracking-[0.2em] text-primary">Checkout</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight">Detail pesanan</h1>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {groups.length} toko · {items.reduce((count, item) => count + Number(item.qty || 0), 0)} barang
                    </p>
                </div>

                {items.length === 0 ? (
                    <div className="mt-8 rounded-[28px] border border-dashed border-border bg-card p-10 text-center">
                        <Package className="mx-auto size-10 text-muted-foreground" />
                        <p className="mt-4 text-lg font-semibold">Keranjang Anda masih kosong.</p>
                        <p className="mt-1 text-sm text-muted-foreground">Tambahkan produk terlebih dahulu sebelum checkout.</p>
                        <Link href="/products" className="mt-6 inline-flex items-center gap-2 rounded-full bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground">
                            Jelajahi produk
                            <ArrowRight className="size-4" />
                        </Link>
                    </div>
                ) : (
                    <form onSubmit={submitCheckout} className="mt-8 grid gap-6 lg:grid-cols-[1.25fr_0.75fr]">
                        <div className="space-y-6">
                            <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                                <div className="flex items-center gap-3">
                                    <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <MapPin className="size-5" />
                                    </span>
                                    <div>
                                        <h2 className="text-lg font-semibold">Data penerima</h2>
                                        <p className="text-xs text-muted-foreground">Pesanan akan dikirim ke alamat ini.</p>
                                    </div>
                                </div>

                                <div className="mt-5 grid gap-4 sm:grid-cols-2">
                                    <label className="block text-sm">
                                        <span className="mb-1 block font-medium">Nama penerima</span>
                                        <input
                                            type="text"
                                            value={form.recipient_name}
                                            onChange={(event) => updateField('recipient_name', event.target.value)}
                                            className="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none"
                                        />
                                        {fieldError('recipient_name')}
                                    </label>
                                    <label className="block text-sm">
                                        <span className="mb-1 block font-medium">Nomor telepon</span>
                                        <input
                                            type="tel"
                                            value={form.recipient_phone}
                                            onChange={(event) => updateField('recipient_phone', event.target.value)}
                                            className="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none"
                                        />
                                        {fieldError('recipient_phone')}
                                    </label>
                                </div>

                                <label className="mt-4 block text-sm">
                                    <span className="mb-1 block font-medium">Alamat pengiriman</span>
                                    <textarea
                                        rows={3}
                                        value={form.delivery_address}
                                        onChange={(event) => updateField('delivery_address', event.target.value)}
                                        placeholder="Nama jalan, nomor rumah, kota, kode pos"
                                        className="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none"
                                    />
                                    {fieldError('delivery_address')}
                                </label>

                                <label className="mt-4 block text-sm">
                                    <span className="mb-1 block font-medium">Catatan untuk penjual (opsional)</span>
                                    <textarea
                                        rows={2}
                                        value={form.buyer_note}
                                        onChange={(event) => updateField('buyer_note', event.target.value)}
                                        className="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none"
                                    />
                                    {fieldError('buyer_note')}
                                </label>
                            </div>

                            {errors.items ? (
                                <div className="rounded-2xl border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive">
                                    {errors.items}
                                </div>
                            ) : null}

                            {groups.map((group) => (
                                <div key={group.key} className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="text-xs font-medium uppercase tracking-[0.18em] text-primary">Toko</p>
                                            <h2 className="mt-1 text-lg font-semibold">{group.seller}</h2>
                                        </div>
                                        <span className="rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground">
                                            {group.items.length} produk
                                        </span>
                                    </div>

                                    <div className="mt-4 space-y-3">
                                        {group.items.map((item) => (
                                            <div key={item.id} className="flex items-center gap-3 rounded-2xl border border-border bg-background p-3">
                                                <img
                                                    src={item.image || '/images/producs/image_1.webp'}
                                                    alt={item.name}
                                                    className="size-14 rounded-xl border border-border bg-muted object-cover"
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium">{item.name}</p>
                                                    <p className="text-xs text-muted-foreground">{Number(item.qty)} barang × {formatPrice(item.price)}</p>
                                                </div>
                                                <p className="text-sm font-semibold">{formatPrice(Number(item.price) * Number(item.qty))}</p>
                                            </div>
                                        ))}
                                    </div>

                                    <div className="mt-4 space-y-2 border-t border-border pt-4 text-sm text-muted-foreground">
                                        <div className="flex justify-between"><span>Subtotal</span><span className="text-foreground">{formatPrice(group.subtotal)}</span></div>
                                        <div className="flex justify-between"><span>Pengiriman</span><span className="text-foreground">{formatPrice(group.shipping)}</span></div>
                                        <div className="flex justify-between"><span>Diskon</span><span className="text-foreground">-{formatPrice(group.discount)}</span></div>
                                        <div className="flex justify-between text-base font-semibold text-foreground"><span>Total toko</span><span>{formatPrice(group.total)}</span></div>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <aside className="h-fit space-y-6 lg:sticky lg:top-24">
                            <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                                <div className="flex items-center gap-3">
                                    <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <CreditCard className="size-5" />
                                    </span>
                                    <div>
                                        <h2 className="text-lg font-semibold">Pembayaran</h2>
                                        <p className="text-xs text-muted-foreground">Metode pembayaran akan tersedia setelah integrasi gateway.</p>
                                    </div>
                                </div>

                                <div className="mt-5 flex items-start gap-2 rounded-2xl border border-border bg-background p-3 text-xs text-muted-foreground">
                                    <Info className="mt-0.5 size-4 shrink-0 text-primary" />
                                    <p>
                                        Saat ini pesanan dibuat dengan status menunggu pembayaran. Instruksi pembayaran akan muncul setelah
                                        integrasi Midtrans aktif.
                                    </p>
                                </div>
                            </div>

                            <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                                <h2 className="text-lg font-semibold">Ringkasan pesanan</h2>
                                <div className="mt-5 space-y-2 text-sm text-muted-foreground">
                                    {groups.map((group) => (
                                        <div key={group.key} className="flex justify-between gap-3">
                                            <span className="truncate">{group.seller}</span>
                                            <span className="shrink-0 text-foreground">{formatPrice(group.total)}</span>
                                        </div>
                                    ))}
                                </div>

                                <div className="my-5 h-px bg-border" />

                                <div className="flex items-center justify-between text-base font-semibold">
                                    <span>Total</span>
                                    <span>{formatPrice(grandTotal)}</span>
                                </div>

                                <button
                                    type="submit"
                                    disabled={isSubmitting}
                                    className="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-full bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground transition hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    {isSubmitting ? 'Memproses...' : 'Buat Pesanan'}
                                    <ArrowRight className="size-4" />
                                </button>

                                <p className="mt-3 text-center text-xs text-muted-foreground">
                                    Dengan melanjutkan, harga akan dihitung ulang oleh sistem.
                                </p>
                            </div>
                        </aside>
                    </form>
                )}
            </section>
        </main>
    );
}
