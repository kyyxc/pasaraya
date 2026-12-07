import { Link, router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useState } from 'react';
import ProfileMenu from '../../components/profile-menu';
import SellerSidebar from '../../components/seller-sidebar';

export default function SellerReviews({ auth, store = null, reviews = {} }) {
    const [replies, setReplies] = useState({});
    const [busyId, setBusyId] = useState(null);
    const list = reviews.data ?? [];
    const submit = (review) => {
        setBusyId(review.id);
        router.put(`/seller/reviews/${review.id}/reply`, { seller_reply: replies[review.id] ?? review.seller_reply ?? '' }, {
            preserveScroll: true,
            onFinish: () => setBusyId(null),
        });
    };

    return (
        <main className="min-h-screen bg-background text-foreground">
            <SellerSidebar currentPath="/seller/reviews" store={store} />
            <div className="lg:pl-72">
                <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm">
                    <div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-4">
                        <div><p className="text-[11px] font-semibold uppercase tracking-[0.18em] text-primary">Ulasan</p><h1 className="mt-1 text-2xl font-semibold">Ulasan Produk</h1></div>
                        <div className="flex items-center gap-3"><Link href="/seller/dashboard" className="rounded-full border border-border px-4 py-2 text-sm">Dashboard</Link><ProfileMenu user={auth?.user} /></div>
                    </div>
                </header>
                <div className="mx-auto page-container page-gutter py-6">
                    <section className="space-y-4">
                        {list.length ? list.map((review) => (
                            <article key={review.id} className="rounded-3xl border border-border bg-card p-5 shadow-sm">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div><h2 className="font-semibold">{review.product_name}</h2><p className="mt-1 text-sm text-muted-foreground">{review.buyer_name} · {review.order_number}</p></div>
                                    <div className="flex items-center gap-1 rounded-full bg-amber-500/10 px-3 py-1 text-sm text-amber-700"><Star className="size-4 fill-current" />{review.rating}/5</div>
                                </div>
                                <p className="mt-4 whitespace-pre-wrap text-sm leading-6">{review.comment || 'Pembeli tidak menambahkan komentar.'}</p>
                                <label className="mt-5 block text-sm font-medium">Balasan toko<textarea value={replies[review.id] ?? review.seller_reply ?? ''} onChange={(event) => setReplies((current) => ({ ...current, [review.id]: event.target.value }))} maxLength={2000} rows={3} className="mt-2 w-full rounded-xl border border-border bg-background p-3 font-normal" placeholder="Tulis balasan yang akan terlihat pada halaman produk" /></label>
                                <div className="mt-3 flex justify-end"><button type="button" disabled={busyId === review.id || !(replies[review.id] ?? review.seller_reply ?? '').trim()} onClick={() => submit(review)} className="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50">{busyId === review.id ? 'Menyimpan…' : review.seller_reply ? 'Perbarui balasan' : 'Kirim balasan'}</button></div>
                            </article>
                        )) : <div className="rounded-3xl border border-dashed border-border p-12 text-center text-muted-foreground">Belum ada ulasan untuk produk toko ini.</div>}
                    </section>
                    <nav className="mt-5 flex flex-wrap gap-2" aria-label="Halaman ulasan">{(reviews.links ?? []).map((link, index) => link.url ? <Link key={`${link.label}-${index}`} href={link.url} preserveScroll className={`rounded-lg border px-3 py-1.5 text-xs ${link.active ? 'border-primary bg-primary/10 text-primary' : 'border-border text-muted-foreground'}`}>{link.label.replace('&laquo; Previous', 'Sebelumnya').replace('Next &raquo;', 'Berikutnya')}</Link> : null)}</nav>
                </div>
            </div>
        </main>
    );
}
