import {
    BarChart3,
    MessageSquare,
    Package,
    Star,
    ShoppingBag,
    ShoppingCart,
    Store,
    UserCircle2,
    Wallet,
} from 'lucide-react';
import RoleSidebar from './role-sidebar';

const groups = [
    {
        label: 'Ringkasan',
        items: [{ label: 'Dashboard', href: '/seller/dashboard', icon: ShoppingCart }],
    },
    {
        label: 'Operasional',
        items: [
            { label: 'Pesanan', href: '/seller/orders', icon: ShoppingBag },
            { label: 'Produk & stok', href: '/seller/products', icon: Package },
            { label: 'Ulasan produk', href: '/seller/reviews', icon: Star },
        ],
    },
    {
        label: 'Performa',
        items: [{ label: 'Statistik penjualan', href: '/seller/statistics', icon: BarChart3 }],
    },
    {
        label: 'Keuangan & komunikasi',
        items: [
            { label: 'Saldo & payout', href: '/seller/wallet', icon: Wallet },
            { label: 'Chat dengan pembeli', href: '/seller/chat', icon: MessageSquare },
        ],
    },
    {
        label: 'Pengaturan',
        items: [
            { label: 'Profil toko', href: '/seller/store-profile', icon: Store },
            { label: 'Profil & akun', href: '/seller/account', icon: UserCircle2 },
        ],
    },
];

export default function SellerSidebar({ store = null, currentPath = '/seller/dashboard' }) {
    return (
        <RoleSidebar
            currentPath={currentPath}
            title="Seller"
            roleLabel="Pusat Penjual"
            groups={groups}
            footerLabel="Toko"
            footerTitle={store?.name ?? 'Toko belum dibuat'}
            footerDescription={store ? 'Status aktif' : 'Belum tersedia'}
            collapsedLabel="Toko"
        />
    );
}
