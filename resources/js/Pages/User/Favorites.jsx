import { Link, router, usePage } from '@inertiajs/react';
import { Heart, ShoppingCart, Trash2 } from 'lucide-react';
import MarketplaceNavigation from '../../components/marketplace-navigation';
import ProfileMenu from '../../components/profile-menu';
import SellerLink from '../../components/seller-link';

const formatPrice = (amount) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(amount || 0));

export default function Favorites({ auth, favorites = {} }) {
    const rows = favorites.data ?? [];
    const { props } = usePage();

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="border-b border-border bg-background/80 backdrop-blur-sm">
                <div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-3">
                    <Link href="/" className="flex items-center gap-3"><img src="/images/logo.png" alt="Pasaraya" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" /><span className="text-sm font-semibold">Favorit saya</span></Link>
                    <MarketplaceNavigation />
                    <ProfileMenu user={auth?.user} />
                </div>
            </header>
            <section className="mx-auto page-container page-gutter py-8 sm:py-10">
                <header className="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-7">
                    <p className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Daftar tersimpan</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight">Produk favorit</h1>
                    <p className="mt-2 text-sm text-muted-foreground">{favorites.total ?? rows.length} produk tersimpan di akun Anda.</p>
                </header>
                {props.flash?.success ? <p role="status" className="mt-5 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">{props.flash.success}</p> : null}
                {rows.length ? (
                    <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {rows.map((product) => (
                            <article key={product.id} className="overflow-hidden rounded-[26px] border border-border bg-card shadow-sm">
                                <Link href={`/products/${product.product_id}`} className="block"><img src={product.image} alt={product.name} className="h-48 w-full object-cover" /></Link>
                                <div className="space-y-3 p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0"><Link href={`/products/${product.product_id}`} className="font-semibold hover:text-primary">{product.name}</Link><SellerLink storeSlug={product.store_slug} seller={product.store_name} className="mt-1 block text-sm text-muted-foreground hover:text-primary" /></div>
                                        <span className="shrink-0 text-sm font-semibold">{formatPrice(product.price)}</span>
                                    </div>
                                    <p className="text-xs text-muted-foreground">{product.stock > 0 ? `${product.stock} tersedia` : 'Stok habis'}</p>
                                    <div className="flex gap-2 border-t border-border pt-3">
                                        <Link href={`/products/${product.product_id}`} className="inline-flex flex-1 items-center justify-center gap-2 rounded-full bg-primary px-3 py-2 text-sm font-medium text-primary-foreground"><ShoppingCart className="size-4" />Lihat produk</Link>
                                        <button type="button" aria-label={`Hapus ${product.name} dari favorit`} onClick={() => router.delete(`/favorites/${product.product_id}`, { preserveScroll: true })} className="inline-flex size-10 items-center justify-center rounded-full border border-border text-muted-foreground hover:border-destructive/40 hover:text-destructive"><Trash2 className="size-4" /></button>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                ) : (
                    <div className="mt-6 rounded-[28px] border border-dashed border-border bg-card px-6 py-12 text-center">
                        <Heart className="mx-auto size-10 text-muted-foreground/60" /><h2 className="mt-4 text-xl font-semibold">Belum ada produk favorit</h2><p className="mt-2 text-sm text-muted-foreground">Simpan produk yang Anda sukai agar mudah ditemukan lagi.</p><Link href="/products" className="mt-5 inline-flex rounded-full bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground">Jelajahi produk</Link>
                    </div>
                )}
            </section>
        </main>
    );
}
