import { Link, router, useForm, usePage } from '@inertiajs/react';
import MarketplaceNavigation from '../components/marketplace-navigation';
import PageBreadcrumbs from '../components/page-breadcrumbs';
import { ArrowUpRight, Heart, MapPin, MessageSquare, ShieldCheck, ShoppingCart, Star, Store } from 'lucide-react';
import { useEffect, useState } from 'react';
import ProfileMenu from '../components/profile-menu';
import SellerLink from '../components/seller-link';
import { addProductToCart, getCartCount } from '../lib/cart';

const formatPrice = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

export default function ProductDetail({ product, related_products = [], reviewable_items = [], auth }) {
    const user = auth?.user;
    const { props } = usePage();
    const favoriteIds = props.favorite_product_ids ?? [];
    const isFavorite = favoriteIds.includes(Number(product?.id)) || favoriteIds.includes(product?.id);
    const [cartCount, setCartCount] = useState(() => (user ? getCartCount(user.id) : 0));
    const reviewForm = useForm({
        order_item_id: reviewable_items[0]?.id ? String(reviewable_items[0].id) : '',
        rating: 5,
        comment: '',
    });

    const submitReview = (event) => {
        event.preventDefault();
        reviewForm.post(`/products/${product.id}/reviews`, {
            preserveScroll: true,
            onSuccess: () => reviewForm.reset('comment'),
        });
    };

    useEffect(() => {
        const syncCart = () => setCartCount(user ? getCartCount(user.id) : 0);
        syncCart();
        window.addEventListener('storage', syncCart);
        window.addEventListener('cart-updated', syncCart);
        return () => {
            window.removeEventListener('storage', syncCart);
            window.removeEventListener('cart-updated', syncCart);
        };
    }, [user]);

    const handleAddToCart = () => {
        if (!user) {
            router.visit('/login');
            return;
        }

        const nextItems = addProductToCart(product, user.id);
        setCartCount(nextItems.reduce((total, item) => total + Number(item.qty || 0), 0));
    };

    const toggleFavorite = () => {
        if (!user) {
            router.visit('/login');
            return;
        }

        if (isFavorite) router.delete(`/favorites/${product.id}`, { preserveScroll: true, preserveState: true });
        else router.post(`/favorites/${product.id}`, {}, { preserveScroll: true, preserveState: true });
    };

    const contactSeller = () => {
        if (!user) {
            router.visit('/login');
            return;
        }

        router.post(`/products/${product.id}/chat`);
    };

    if (!product) {
        return (
            <main className="flex min-h-screen items-center justify-center bg-background p-6 text-foreground">
                <div className="max-w-md rounded-[28px] border border-border bg-card p-8 text-center shadow-sm">
                    <h1 className="text-2xl font-semibold">Produk tidak ditemukan</h1>
                    <p className="mt-2 text-sm text-muted-foreground">Produk ini mungkin telah dihapus atau sedang tidak tersedia.</p>
                    <Link href="/products" className="mt-6 inline-flex items-center justify-center rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">
                        Kembali ke produk
                    </Link>
                </div>
            </main>
        );
    }

    const gallery = Array.isArray(product.images) && product.images.length > 0 ? product.images : [{ image: product.image || '/images/producs/image_1.webp', alt_text: product.name }];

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
                    <div className="flex items-center gap-2 sm:gap-3">
                        <Link href={user ? '/cart' : '/login'} className="inline-flex items-center gap-2 rounded-full border border-border bg-background px-3 py-2 text-sm font-medium text-foreground transition hover:border-primary/30 hover:text-primary">
                            <ShoppingCart className="size-4" />
                            <span className="hidden sm:inline">Keranjang</span>
                            {user && cartCount > 0 ? (
                                <span className="inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-semibold text-primary-foreground">
                                    {cartCount}
                                </span>
                            ) : null}
                        </Link>
                        <ProfileMenu user={user} />
                    </div>
                </div>
            </header>

            <section className="mx-auto page-container page-gutter py-8">
                <PageBreadcrumbs items={[{ label: 'Beranda', href: '/' }, { label: 'Produk', href: '/products' }, { label: product.name }]} />

                <div className="mt-6 grid gap-8 lg:grid-cols-[1.1fr_0.9fr]">
                    <div className="space-y-4">
                        <div className="overflow-hidden rounded-[30px] border border-border bg-card shadow-sm">
                            <img src={gallery[0].image || '/images/producs/image_1.webp'} alt={product.name} className="h-[420px] w-full object-cover" />
                        </div>
                        <div className="grid gap-3 sm:grid-cols-3">
                            {gallery.slice(0, 3).map((image, index) => (
                                <div key={`${image.image}-${index}`} className="overflow-hidden rounded-[22px] border border-border bg-card shadow-sm">
                                    <img src={image.image || '/images/producs/image_1.webp'} alt={image.alt_text || product.name} className="h-28 w-full object-cover" />
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-[30px] border border-border bg-card p-6 shadow-sm sm:p-7">
                        <div className="flex items-center justify-between gap-3">
                            {product.badge ? (
                                <span className="rounded-full bg-primary/10 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[0.12em] text-primary">
                                    {product.badge}
                                </span>
                            ) : null}
                            <div className="flex items-center gap-1 text-sm text-muted-foreground">
                                <Star className="size-3.5 fill-yellow-400 text-yellow-400" />
                                {product.rating === null || product.rating === undefined ? 'Belum ada rating' : `${Number(product.rating).toFixed(1)} (${product.review_count || 0})`}
                            </div>
                        </div>

                        <h1 className="mt-4 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">{product.name}</h1>

                        <div className="mt-3 flex items-center gap-2 text-sm text-muted-foreground">
                            <MapPin className="size-4 text-primary" />
                            {product.city || 'Lokasi tidak tersedia'}
                        </div>

                        <div className="mt-6 flex items-center justify-between gap-4 rounded-2xl border border-border bg-background p-4">
                            <div>
                                <p className="text-xs uppercase tracking-[0.15em] text-muted-foreground">Harga</p>
                                <p className="mt-2 text-3xl font-semibold text-foreground">{formatPrice(product.price)}</p>
                            </div>
                            <div className="text-right text-sm text-muted-foreground">
                                <p className="text-xs uppercase tracking-[0.15em]">Stok</p>
                                <p className="mt-2 font-semibold text-foreground">{product.stock ?? 0} tersedia</p>
                            </div>
                        </div>

                        <div className="mt-6 flex flex-col gap-3 sm:flex-row">
                            <button
                                type="button"
                                onClick={handleAddToCart}
                                className="inline-flex items-center justify-center gap-2 rounded-full bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                            >
                                <ShoppingCart className="size-4" />
                                Tambah ke keranjang
                            </button>
                            <Link href="/products" className="inline-flex items-center justify-center rounded-full border border-border bg-background px-5 py-2.5 text-sm font-medium text-foreground hover:border-primary/40 hover:text-primary">
                                Lanjutkan belanja
                            </Link>
                            <button type="button" onClick={contactSeller} className="inline-flex items-center justify-center gap-2 rounded-full border border-border bg-background px-5 py-2.5 text-sm font-medium text-foreground hover:border-primary/40 hover:text-primary">
                                <MessageSquare className="size-4" />
                                Chat penjual
                            </button>
                            <button type="button" onClick={toggleFavorite} aria-pressed={isFavorite} className={`inline-flex items-center justify-center gap-2 rounded-full border px-5 py-2.5 text-sm font-medium transition ${isFavorite ? 'border-rose-500/30 bg-rose-500/5 text-rose-600' : 'border-border bg-background text-foreground hover:border-primary/40 hover:text-primary'}`}>
                                <Heart className={`size-4 ${isFavorite ? 'fill-current' : ''}`} />{isFavorite ? 'Tersimpan di favorit' : 'Simpan favorit'}
                            </button>
                        </div>

                        <div className="mt-8 rounded-2xl border border-border bg-background p-4">
                            <div className="flex items-center gap-2 text-sm font-medium text-foreground">
                                <ShieldCheck className="size-4 text-primary" />
                                Informasi penjual
                            </div>
                            <div className="mt-3 flex items-center gap-2">
                                <Store className="size-4 text-primary" />
                                <SellerLink
                                    storeSlug={product.store_slug}
                                    seller={product.seller}
                                    className="text-lg font-semibold text-foreground transition hover:text-primary"
                                />
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">{product.category_name || 'Kategori belum tersedia'}</p>
                            {product.store_slug ? (
                                <SellerLink
                                    storeSlug={product.store_slug}
                                    className="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-primary hover:underline"
                                >
                                    Lihat profil toko
                                    <ArrowUpRight className="size-3.5" />
                                </SellerLink>
                            ) : null}
                        </div>

                        <div className="mt-8">
                            <h2 className="text-lg font-semibold text-foreground">Tentang produk ini</h2>
                            <p className="mt-3 text-sm leading-7 text-muted-foreground">{product.description}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section className="mx-auto page-container page-gutter pb-10" aria-labelledby="reviews-heading">
                {props.flash?.success ? <p role="status" className="mb-5 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">{props.flash.success}</p> : null}
                <div className="grid gap-6 lg:grid-cols-[minmax(0,1.2fr)_minmax(300px,0.8fr)]">
                    <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-7">
                        <div className="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Pengalaman pembeli</p>
                                <h2 id="reviews-heading" className="mt-2 text-2xl font-semibold tracking-tight">Rating & komentar</h2>
                            </div>
                            <div className="inline-flex items-center gap-2 rounded-full bg-amber-500/10 px-3 py-1.5 text-sm font-semibold text-amber-700 dark:text-amber-300">
                                <Star className="size-4 fill-current" />
                                {product.rating === null || product.rating === undefined ? '—' : Number(product.rating).toFixed(1)}
                                <span className="font-normal text-muted-foreground">({product.review_count || 0} ulasan)</span>
                            </div>
                        </div>

                        <div className="mt-6 space-y-4">
                            {(product.reviews || []).length ? product.reviews.map((review) => (
                                <article key={review.id} className="rounded-2xl border border-border bg-background p-4 sm:p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold">{review.buyer_name}</p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Pembelian terverifikasi{review.order_number ? ` · ${review.order_number}` : ''}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-1" aria-label={`Rating ${review.rating} dari 5`}>
                                            {Array.from({ length: 5 }, (_, index) => <Star key={index} className={`size-4 ${index < review.rating ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/30'}`} />)}
                                        </div>
                                    </div>
                                    {review.comment ? <p className="mt-4 whitespace-pre-line text-sm leading-6 text-muted-foreground">{review.comment}</p> : <p className="mt-4 text-sm italic text-muted-foreground">Pembeli memberi rating tanpa komentar.</p>}
                                    {review.seller_reply ? <div className="mt-4 rounded-xl bg-muted/60 p-3"><p className="text-xs font-semibold text-foreground">Balasan toko</p><p className="mt-1 whitespace-pre-line text-sm leading-6 text-muted-foreground">{review.seller_reply}</p></div> : null}
                                    <time className="mt-3 block text-xs text-muted-foreground" dateTime={review.created_at}>{new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(new Date(review.created_at))}</time>
                                </article>
                            )) : (
                                <div className="rounded-2xl border border-dashed border-border px-5 py-10 text-center">
                                    <Star className="mx-auto size-8 text-muted-foreground/50" />
                                    <p className="mt-3 font-medium">Belum ada ulasan</p>
                                    <p className="mt-1 text-sm text-muted-foreground">Jadilah pembeli pertama yang memberi rating untuk produk ini.</p>
                                </div>
                            )}
                        </div>
                    </div>

                    {reviewable_items.length > 0 ? (
                        <form onSubmit={submitReview} className="h-fit rounded-[28px] border border-primary/20 bg-primary/5 p-5 shadow-sm sm:p-6">
                            <h3 className="text-lg font-semibold">Bagikan pengalaman Anda</h3>
                            <p className="mt-1 text-sm text-muted-foreground">Ulasan tersedia untuk produk dari pesanan yang sudah selesai.</p>
                            <label htmlFor="review-order-item" className="mt-5 block text-sm font-medium">Pesanan</label>
                            <select id="review-order-item" value={reviewForm.data.order_item_id} onChange={(event) => reviewForm.setData('order_item_id', event.target.value)} className="mt-2 w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm">
                                {reviewable_items.map((item) => <option key={item.id} value={item.id}>{item.order_number}</option>)}
                            </select>
                            {reviewForm.errors.order_item_id ? <p className="mt-1 text-xs text-destructive">{reviewForm.errors.order_item_id}</p> : null}

                            <fieldset className="mt-5">
                                <legend className="text-sm font-medium">Rating</legend>
                                <div className="mt-2 flex gap-1" role="radiogroup" aria-label="Pilih rating">
                                    {Array.from({ length: 5 }, (_, index) => {
                                        const rating = index + 1;
                                        return <button key={rating} type="button" role="radio" aria-checked={reviewForm.data.rating === rating} aria-label={`${rating} bintang`} onClick={() => reviewForm.setData('rating', rating)} className="rounded-md p-1 text-amber-500 focus-visible:outline-2 focus-visible:outline-primary"><Star className={`size-7 ${rating <= reviewForm.data.rating ? 'fill-current' : 'text-muted-foreground/30'}`} /></button>;
                                    })}
                                </div>
                                {reviewForm.errors.rating ? <p className="mt-1 text-xs text-destructive">{reviewForm.errors.rating}</p> : null}
                            </fieldset>

                            <label htmlFor="review-comment" className="mt-5 block text-sm font-medium">Komentar <span className="font-normal text-muted-foreground">(opsional)</span></label>
                            <textarea id="review-comment" rows="4" maxLength="2000" value={reviewForm.data.comment} onChange={(event) => reviewForm.setData('comment', event.target.value)} placeholder="Ceritakan kualitas produk atau pengalaman Anda…" className="mt-2 w-full resize-y rounded-xl border border-border bg-background px-3 py-2.5 text-sm" />
                            {reviewForm.errors.comment ? <p className="mt-1 text-xs text-destructive">{reviewForm.errors.comment}</p> : null}
                            <button type="submit" disabled={reviewForm.processing} className="mt-4 inline-flex w-full items-center justify-center rounded-full bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground transition hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-60">
                                {reviewForm.processing ? 'Mengirim ulasan…' : 'Kirim ulasan'}
                            </button>
                        </form>
                    ) : null}
                </div>
            </section>

            {related_products.length > 0 ? (
                <section className="mx-auto page-container page-gutter pb-12">
                    <div className="mb-5 flex items-center justify-between gap-4">
                        <div>
                            <p className="text-sm font-medium uppercase tracking-[0.2em] text-primary">Pilihan lainnya</p>
                            <h2 className="mt-2 text-2xl font-semibold tracking-tight text-foreground">Produk terkait</h2>
                        </div>
                    </div>
                    <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                        {related_products.map((item) => (
                            <article key={item.id} className="overflow-hidden rounded-[26px] border border-border bg-card shadow-sm">
                                <Link href={`/products/${item.id}`} className="block overflow-hidden">
                                    <img src={item.image || '/images/producs/image_1.webp'} alt={item.name} className="h-48 w-full object-cover transition hover:scale-105" />
                                </Link>
                                <div className="p-4">
                                    <Link href={`/products/${item.id}`} className="text-lg font-semibold text-foreground hover:text-primary">
                                        {item.name}
                                    </Link>
                                    <SellerLink
                                        storeSlug={item.store_slug}
                                        seller={item.seller}
                                        className="mt-2 block text-sm text-muted-foreground transition hover:text-primary"
                                    />
                                    <div className="mt-3 flex items-center justify-between">
                                        <p className="text-base font-semibold text-foreground">{formatPrice(item.price)}</p>
                                        <Link href={`/products/${item.id}`} className="text-sm font-medium text-primary hover:underline">Lihat</Link>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                </section>
            ) : null}
        </main>
    );
}
