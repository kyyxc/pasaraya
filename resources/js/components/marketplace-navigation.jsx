import { Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';

const links = [
    { label: 'Beranda', href: '/' },
    { label: 'Produk', href: '/products' },
    { label: 'Kategori', href: '/categories' },
    { label: 'Promo', href: '/deals' },
    { label: 'Jual', href: '/sell' },
];

export default function MarketplaceNavigation() {
    const { url } = usePage();
    const currentPath = url.split('?')[0].replace(/\/$/, '') || '/';
    const isActive = (href) => currentPath === href || (href !== '/' && currentPath.startsWith(`${href}/`));

    const renderLinks = (mobile = false) => links.map((link) => {
        const active = isActive(link.href);

        return (
            <Link
                key={link.href}
                href={link.href}
                aria-current={active ? 'page' : undefined}
                className={[
                    mobile ? 'rounded-lg px-3 py-2.5' : 'rounded-full px-2 py-1',
                    'text-sm font-medium transition-colors',
                    active ? 'bg-primary/10 text-primary' : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                ].join(' ')}
            >
                {link.label}
            </Link>
        );
    });

    return (
        <>
            <nav className="hidden items-center gap-2 lg:flex" aria-label="Navigasi utama">
                {renderLinks()}
            </nav>
            <details className="relative lg:hidden">
                <summary className="flex size-10 cursor-pointer list-none items-center justify-center rounded-full border border-border bg-background text-foreground [&::-webkit-details-marker]:hidden">
                    <Menu className="size-4" />
                    <span className="sr-only">Buka navigasi</span>
                </summary>
                <nav className="absolute right-0 top-full z-50 mt-2 flex w-56 flex-col gap-1 rounded-2xl border border-border bg-card p-2 shadow-lg" aria-label="Navigasi utama">
                    {renderLinks(true)}
                </nav>
            </details>
        </>
    );
}
