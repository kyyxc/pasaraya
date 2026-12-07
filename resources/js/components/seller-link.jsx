import { Link } from '@inertiajs/react';

/**
 * Renders a store name as a link to the seller's public profile.
 * Falls back to plain text when a product has no linked store.
 */
export default function SellerLink({ storeSlug, seller, className = '', children = null }) {
    const content = children ?? seller ?? 'Nama toko tidak tersedia';

    if (!storeSlug) {
        return <span className={className}>{content}</span>;
    }

    return (
        <Link href={`/stores/${storeSlug}`} className={className} title={`Lihat profil toko ${seller ?? ''}`.trim()}>
            {content}
        </Link>
    );
}
