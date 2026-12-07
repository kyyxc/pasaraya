import { Link } from '@inertiajs/react';
import MarketplaceNavigation from '../components/marketplace-navigation';
import { ArrowRight, Search, ShoppingCart, Ticket } from 'lucide-react';
import { useMemo, useState } from 'react';
import ProfileMenu from '../components/profile-menu';

export default function Deals({ message = 'Promo hari ini', auth, deals: dealList = [] }) {
    const user = auth?.user;
    const [searchQuery, setSearchQuery] = useState('');
    const deals = Array.isArray(dealList) ? dealList : [];

    const filteredDeals = useMemo(() => {
        const query = searchQuery.trim().toLowerCase();

        if (!query) {
            return deals;
        }

        return deals.filter((deal) =>
            `${deal.title ?? ''} ${deal.description ?? ''} ${deal.discount ?? ''}`.toLowerCase().includes(query),
        );
    }, [deals, searchQuery]);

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
                            placeholder="Cari promo dan kupon harian"
                            className="w-full bg-transparent text-sm text-foreground placeholder:text-muted-foreground focus:outline-none"
                        />
                    </div>

                    <div className="flex items-center gap-2 sm:gap-3">

                        <Link href={user ? '/cart' : '/login'} className="inline-flex items-center rounded-full border border-border bg-background px-2.5 py-2 text-sm font-medium text-foreground transition hover:border-primary/30 hover:text-primary">
                            <ShoppingCart className="size-4" />
                            <span className="ml-2 hidden sm:inline">Keranjang</span>
                        </Link>
                        <ProfileMenu user={user} />
                    </div>
                </div>


            </header>

            <section className="mx-auto page-container page-gutter py-8">
                <div className="rounded-[28px] border border-border bg-card p-6 shadow-sm sm:p-8">
                    <div className="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                        <div>
                            <p className="text-sm font-medium uppercase tracking-[0.2em] text-primary">Promo</p>
                            <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">{message}</h1>
                        </div>
                    </div>
                </div>
            </section>

            <section className="mx-auto grid page-container gap-5 page-gutter pb-12 md:grid-cols-2 lg:grid-cols-3">
                {filteredDeals.length > 0 ? (
                    filteredDeals.map((deal) => (
                        <article key={deal.id ?? deal.title} className="overflow-hidden rounded-[26px] border border-border bg-card shadow-sm">
                            <div className={`relative h-44 bg-gradient-to-br ${deal.accent ?? 'from-emerald-500/15 to-emerald-500/5'} p-5`}>
                                {deal.image_url ? (
                                    <img src={deal.image_url} alt={deal.title} className="absolute inset-0 h-full w-full object-cover" />
                                ) : null}
                                <div className="absolute inset-0 bg-gradient-to-t from-black/20 to-transparent" />
                                <div className="absolute left-4 top-4 rounded-full bg-background/90 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[0.12em] text-primary ring-1 ring-border">
                                    {deal.discount ?? 'Promo'}
                                </div>
                                <div className="absolute bottom-4 left-4 flex size-10 items-center justify-center rounded-2xl bg-background/80 ring-1 ring-border">
                                    <Ticket className="size-5 text-primary" />
                                </div>
                            </div>
                            <div className="space-y-3 p-5">
                                <h2 className="text-xl font-semibold text-foreground">{deal.title}</h2>
                                <p className="text-sm leading-6 text-muted-foreground">{deal.description}</p>
                                {deal.button_link ? (
                                    <Link
                                        href={deal.button_link}
                                        className="inline-flex items-center gap-2 rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                                    >
                                        {deal.button_text ?? 'Lihat promo'}
                                        <ArrowRight className="size-4" />
                                    </Link>
                                ) : null}
                            </div>
                        </article>
                    ))
                ) : (
                    <div className="col-span-full rounded-[26px] border border-dashed border-border bg-card p-8 text-center shadow-sm">
                        <p className="text-xl font-semibold text-foreground">Tidak ada promo yang cocok dengan pencarian Anda</p>
                        <button
                            type="button"
                            onClick={() => setSearchQuery('')}
                            className="mt-4 inline-flex items-center justify-center rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                        >
                            Hapus pencarian
                        </button>
                    </div>
                )}
            </section>
        </main>
    );
}
