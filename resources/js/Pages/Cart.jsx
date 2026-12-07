import { Link } from '@inertiajs/react';
import MarketplaceNavigation from '../components/marketplace-navigation';
import { ArrowRight, Minus, Package, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import ProfileMenu from '../components/profile-menu';
import SellerLink from '../components/seller-link';
import { getCartGroups, getCartItems, removeCartItem, saveCartItems } from '../lib/cart';

const formatPrice = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);

export default function Cart({
    message = 'Keranjang belanja Anda',
    auth,
    deliveryFee = 25000,
    discountThreshold = 300000,
    discountAmount = 30000,
}) {
    const user = auth?.user;
    const [searchQuery, setSearchQuery] = useState('');
    const [items, setItems] = useState(() => (user ? getCartItems(user.id) : []));

    useEffect(() => {
        if (!user) {
            window.location.href = '/login';
            return;
        }

        setItems(getCartItems(user.id));
    }, [user]);

    const filteredItems = useMemo(() => {
        const query = searchQuery.trim().toLowerCase();

        if (!query) {
            return items;
        }

        return items.filter((item) =>
            `${item.name} ${item.seller}`.toLowerCase().includes(query),
        );
    }, [items, searchQuery]);

    const groups = useMemo(
        () => getCartGroups(items, deliveryFee, discountThreshold, discountAmount),
        [items, deliveryFee, discountThreshold, discountAmount],
    );
    const subtotal = groups.reduce((total, group) => total + group.subtotal, 0);
    const shipping = groups.reduce((total, group) => total + group.shipping, 0);
    const discount = groups.reduce((total, group) => total + group.discount, 0);
    const total = groups.reduce((sum, group) => sum + group.total, 0);

    const adjustQty = (id, delta) => {
        if (!user) return;
        setItems((current) => {
            const next = current
                .map((item) => (item.id === id ? { ...item, qty: Math.max(1, Number(item.qty || 1) + delta) } : item))
                .filter((item) => Number(item.qty) > 0);

            saveCartItems(next, user.id);
            return next;
        });
    };

    const removeItem = (id) => {
        if (!user) return;
        const next = removeCartItem(id, user.id);
        setItems(next);
    };

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm">
                <div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-3">
                    <Link href="/" className="flex items-center gap-3">
                        <img src="/images/logo.png" alt="Pasaraya logo" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" />
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Pasaraya</p>
                            <p className="text-[10px] text-muted-foreground">Marketplace lokal</p>
                        </div>
                    </Link>

                    <MarketplaceNavigation />

                    <div className="hidden flex-1 max-w-xl items-center rounded-full border border-border bg-card px-3 py-2 shadow-sm md:flex">
                        <Search className="mr-2 size-4 text-muted-foreground" />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(event) => setSearchQuery(event.target.value)}
                            placeholder="Cari di keranjang"
                            className="w-full bg-transparent text-sm text-foreground placeholder:text-muted-foreground focus:outline-none"
                        />
                    </div>

                    <div className="flex items-center gap-2 sm:gap-3">

                        <ProfileMenu user={user} />
                    </div>
                </div>


            </header>

            <section className="mx-auto grid page-container gap-6 page-gutter py-8 lg:grid-cols-[1.2fr_0.8fr]">
                <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                    <div className="mb-6 flex items-center justify-between gap-3">
                        <div>
                            <p className="text-sm font-medium uppercase tracking-[0.2em] text-primary">Keranjang</p>
                            <h1 className="mt-2 text-3xl font-semibold tracking-tight">{message}</h1>
                        </div>
                        <div className="rounded-full bg-primary/5 px-3 py-1.5 text-sm font-medium text-primary">
                            {items.reduce((count, item) => count + Number(item.qty || 0), 0)} barang
                        </div>
                    </div>

                    {items.length === 0 ? (
                        <div className="rounded-[22px] border border-dashed border-border bg-background p-8 text-center">
                            <Package className="mx-auto size-9 text-muted-foreground" />
                            <p className="mt-3 text-xl font-semibold text-foreground">Keranjang Anda masih kosong.</p>
                            <Link href="/products" className="mt-4 inline-flex items-center gap-2 rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">
                                Jelajahi produk
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    ) : filteredItems.length > 0 ? (
                        <div className="space-y-4">
                            {filteredItems.map((item) => (
                                <div key={item.id} className="flex flex-col gap-4 rounded-[22px] border border-border bg-background p-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="flex items-center gap-4">
                                        <div className="overflow-hidden rounded-2xl border border-border bg-gradient-to-br from-emerald-500/10 to-primary/5">
                                            <img
                                                src={item.image || '/images/producs/image_1.webp'}
                                                alt={item.name}
                                                className="size-16 object-cover"
                                            />
                                        </div>
                                        <div>
                                            <h2 className="text-lg font-semibold text-foreground">{item.name}</h2>
                                            <SellerLink
                                                storeSlug={item.store_slug}
                                                seller={item.seller}
                                                className="text-sm text-muted-foreground transition hover:text-primary"
                                            />
                                            <p className="mt-1 text-base font-semibold text-foreground">{formatPrice(Math.round(Number(item.price) || 0) * Number(item.qty || 0))}</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center justify-between gap-3 sm:justify-end">
                                        <div className="flex items-center gap-2 rounded-full border border-border bg-card px-2 py-1.5">
                                            <button type="button" onClick={() => adjustQty(item.id, -1)} className="flex size-7 items-center justify-center rounded-full bg-muted text-foreground">
                                                <Minus className="size-3.5" />
                                            </button>
                                            <span className="min-w-5 text-center text-sm font-medium">{item.qty}</span>
                                            <button type="button" onClick={() => adjustQty(item.id, 1)} className="flex size-7 items-center justify-center rounded-full bg-muted text-foreground">
                                                <Plus className="size-3.5" />
                                            </button>
                                        </div>
                                        <button type="button" onClick={() => removeItem(item.id)} className="flex size-10 items-center justify-center rounded-full border border-border bg-background text-muted-foreground hover:text-destructive">
                                            <Trash2 className="size-4" />
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="rounded-[22px] border border-dashed border-border bg-background p-8 text-center">
                            <p className="text-xl font-semibold text-foreground">Tidak ada barang yang cocok dengan pencarian Anda.</p>
                            <button
                                type="button"
                                onClick={() => setSearchQuery('')}
                                className="mt-4 inline-flex items-center justify-center rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                            >
                                Hapus pencarian
                            </button>
                        </div>
                    )}
                </div>

                <aside className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-6">
                    <h2 className="text-xl font-semibold text-foreground">Ringkasan pesanan</h2>

                    <div className="mt-5 space-y-3 text-sm text-muted-foreground">
                        {groups.map((group) => (
                            <div key={group.key} className="space-y-2 border-b border-border pb-3 last:border-0">
                                <p className="font-medium text-foreground">{group.seller}</p>
                                <div className="flex items-center justify-between">
                                    <span>Subtotal toko</span>
                                    <span className="font-medium text-foreground">{formatPrice(group.subtotal)}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span>Pengiriman</span>
                                    <span className="font-medium text-foreground">{formatPrice(group.shipping)}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span>Diskon toko</span>
                                    <span className="font-medium text-foreground">-{formatPrice(group.discount)}</span>
                                </div>
                                <div className="flex items-center justify-between font-medium text-foreground">
                                    <span>Total toko</span>
                                    <span>{formatPrice(group.total)}</span>
                                </div>
                            </div>
                        ))}
                        <div className="flex items-center justify-between">
                            <span>Total subtotal</span>
                            <span className="font-medium text-foreground">{formatPrice(subtotal)}</span>
                        </div>
                        <div className="flex items-center justify-between">
                            <span>Total pengiriman</span>
                            <span className="font-medium text-foreground">{formatPrice(shipping)}</span>
                        </div>
                        <div className="flex items-center justify-between">
                            <span>Total diskon</span>
                            <span className="font-medium text-foreground">-{formatPrice(discount)}</span>
                        </div>
                    </div>

                    <div className="my-5 h-px bg-border" />

                    <div className="flex items-center justify-between text-base font-semibold text-foreground">
                        <span>Total</span>
                        <span>{formatPrice(total)}</span>
                    </div>

                    <Link
                        href="/checkout"
                        className="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-full bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground transition hover:bg-primary/90"
                    >
                        Lanjut ke Pembayaran
                        <ArrowRight className="size-4" />
                    </Link>

                    <Link href="/products" className="mt-3 inline-flex w-full items-center justify-center rounded-full border border-border bg-background px-4 py-2.5 text-sm font-medium text-foreground transition hover:border-primary/40 hover:text-primary">
                        Lanjutkan belanja
                    </Link>
                </aside>
            </section>
        </main>
    );
}
