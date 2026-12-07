import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Heart, LogOut, MapPin, MessageSquare, ShoppingBag, UserCircle } from 'lucide-react';
import { useState } from 'react';

export default function ProfileMenu({ user }) {
    const [open, setOpen] = useState(false);
    const { url, props } = usePage();
    const badges = props.navigation_badges ?? {};

    if (!user) {
        return (
            <Link
                href="/login"
                className="inline-flex items-center justify-center gap-2 rounded-full bg-primary px-3 py-2 text-sm font-medium text-primary-foreground transition hover:bg-primary/90"
            >
                <UserCircle className="size-4" />
                <span className="hidden sm:inline">Masuk</span>
            </Link>
        );
    }

    const displayName = [user.first_name, user.last_name].filter(Boolean).join(' ') || user.email || 'Akun';
    const initials = displayName
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('') || 'P';
    const orderHref = user?.role === 'seller' ? '/seller/orders' : '/orders';
    const orderLabel = user?.role === 'seller' ? 'Pesanan Toko' : 'Pesanan Saya';
    const chatHref = user?.role === 'seller' ? '/seller/chat' : '/chat';
    const unpaidOrderCount = Number(badges.unpaid_orders || 0);
    const unreadMessageCount = Number(badges.unread_messages || 0);
    const unreadNotificationCount = Number(badges.unread_notifications || 0);
    const notificationCount = unpaidOrderCount + unreadMessageCount + unreadNotificationCount;
    const formatCount = (count) => count > 99 ? '99+' : count;
    const isCurrentPath = (href) => url.split('?')[0] === href || url.split('?')[0].startsWith(`${href}/`);

    return (
        <div className="relative">
            <button
                type="button"
                onClick={() => setOpen((current) => !current)}
                aria-expanded={open}
                aria-haspopup="menu"
                className="inline-flex items-center justify-center gap-2 rounded-full border border-border bg-background px-2.5 py-2 text-sm font-medium text-foreground transition hover:border-primary/40 hover:text-primary"
            >
                <span className="flex size-7 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">
                    {initials}
                </span>
                <span className="hidden sm:inline">{displayName}</span>
                {notificationCount > 0 ? (
                    <span aria-label={`${notificationCount} notifikasi`} className="inline-flex min-w-5 items-center justify-center rounded-full bg-destructive px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">
                        {formatCount(notificationCount)}
                    </span>
                ) : null}
                <ChevronDown className="size-4 text-muted-foreground" />
            </button>

            {open ? (
                <div className="absolute right-0 top-full z-30 mt-2 w-52 rounded-[20px] border border-border bg-card p-2 shadow-lg">
                    <Link
                        href={user?.role === 'seller' ? '/seller/account' : '/profile'}
                        onClick={() => setOpen(false)}
                        aria-current={isCurrentPath(user?.role === 'seller' ? '/seller/account' : '/profile') ? 'page' : undefined}
                        className={`flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium hover:bg-muted ${isCurrentPath(user?.role === 'seller' ? '/seller/account' : '/profile') ? 'bg-primary/10 text-primary' : 'text-foreground'}`}
                    >
                        <UserCircle className="size-4 text-primary" />
                        <span className="flex-1">{user?.role === 'seller' ? 'Profil & Akun' : 'Profil'}</span>
                        {unreadNotificationCount > 0 ? <span aria-label={`${unreadNotificationCount} notifikasi belum dibaca`} className="inline-flex min-w-5 items-center justify-center rounded-full bg-destructive px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">{formatCount(unreadNotificationCount)}</span> : null}
                    </Link>
                    {user?.role === 'buyer' ? (
                        <>
                            <Link href="/favorites" onClick={() => setOpen(false)} aria-current={isCurrentPath('/favorites') ? 'page' : undefined} className={`flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium hover:bg-muted ${isCurrentPath('/favorites') ? 'bg-primary/10 text-primary' : 'text-foreground'}`}>
                                <Heart className="size-4 text-primary" /> Favorit
                            </Link>
                            <Link href="/addresses" onClick={() => setOpen(false)} aria-current={isCurrentPath('/addresses') ? 'page' : undefined} className={`flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium hover:bg-muted ${isCurrentPath('/addresses') ? 'bg-primary/10 text-primary' : 'text-foreground'}`}>
                                <MapPin className="size-4 text-primary" /> Alamat saya
                            </Link>
                        </>
                    ) : null}
                    <Link
                        href={orderHref}
                        onClick={() => setOpen(false)}
                        aria-current={isCurrentPath(orderHref) ? 'page' : undefined}
                        className={`flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium hover:bg-muted ${isCurrentPath(orderHref) ? 'bg-primary/10 text-primary' : 'text-foreground'}`}
                    >
                        <ShoppingBag className="size-4 text-primary" />
                        <span className="flex-1">{orderLabel}</span>
                        {unpaidOrderCount > 0 ? <span aria-label={`${unpaidOrderCount} pesanan belum dibayar`} className="inline-flex min-w-5 items-center justify-center rounded-full bg-destructive px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">{formatCount(unpaidOrderCount)}</span> : null}
                    </Link>
                    {user?.role === 'seller' ? (
                        <Link
                            href="/seller/dashboard"
                            onClick={() => setOpen(false)}
                            className="flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium text-foreground hover:bg-muted"
                        >
                            <UserCircle className="size-4 text-primary" />
                            Dashboard Penjual
                        </Link>
                    ) : null}
                    <Link
                        href={chatHref}
                        onClick={() => setOpen(false)}
                        aria-current={isCurrentPath(chatHref) ? 'page' : undefined}
                        className={`flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium hover:bg-muted ${isCurrentPath(chatHref) ? 'bg-primary/10 text-primary' : 'text-foreground'}`}
                    >
                        <MessageSquare className="size-4 text-primary" />
                        <span className="flex-1">Pesan</span>
                        {unreadMessageCount > 0 ? <span aria-label={`${unreadMessageCount} pesan belum dibaca`} className="inline-flex min-w-5 items-center justify-center rounded-full bg-destructive px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">{formatCount(unreadMessageCount)}</span> : null}
                    </Link>
                    <form method="post" action="/logout" className="mt-1">
                        <input type="hidden" name="_token" value={typeof document !== 'undefined' ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '' : ''} />
                        <button
                            type="submit"
                            className="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-sm font-medium text-foreground hover:bg-muted"
                        >
                            <LogOut className="size-4 text-primary" />
                            Keluar
                        </button>
                    </form>
                </div>
            ) : null}
        </div>
    );
}
