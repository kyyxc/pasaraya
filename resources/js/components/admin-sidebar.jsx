import {
    BarChart3,
    Boxes,
    ClipboardList,
    RotateCcw,
    Package,
    Settings,
    ShoppingBag,
    Store,
    TrendingUp,
    Users,
} from 'lucide-react';
import RoleSidebar from './role-sidebar';

const groups = [
    {
        label: 'Ringkasan',
        items: [{ label: 'Dashboard', href: '/admin/dashboard', icon: BarChart3 }],
    },
    {
        label: 'Marketplace',
        items: [
            { label: 'Produk', href: '/admin/products', icon: Package },
            { label: 'Toko', href: '/admin/stores', icon: Store },
            { label: 'Pesanan', href: '/admin/orders', icon: ShoppingBag },
            { label: 'Pendapatan & payout', href: '/admin/revenue', icon: TrendingUp },
            { label: 'Permintaan refund', href: '/admin/refunds', icon: RotateCcw },
        ],
    },
    {
        label: 'Kelola',
        items: [
            { label: 'Pengguna', href: '/admin/users', icon: Users },
            { label: 'Kategori', href: '/admin/categories', icon: Boxes },
            { label: 'Review', href: '/admin/reviews', icon: ClipboardList },
            { label: 'Promosi', href: '/admin/promotions', icon: Package },
            { label: 'Notifikasi', href: '/admin/notifications', icon: ClipboardList },
        ],
    },
    {
        label: 'Sistem',
        items: [
            { label: 'Laporan', href: '/admin/reports', icon: BarChart3 },
            { label: 'Pengaturan', href: '/admin/settings', icon: Settings },
        ],
    },
];

export default function AdminSidebar({ currentPath = '/admin/dashboard' }) {
    return (
        <RoleSidebar
            currentPath={currentPath}
            title="Admin"
            roleLabel="Admin Center"
            groups={groups}
            footerLabel="Status"
            footerTitle="Marketplace"
            footerDescription="Operasional normal"
            collapsedLabel="Live"
        />
    );
}
