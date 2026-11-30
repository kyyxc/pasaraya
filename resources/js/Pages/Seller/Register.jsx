import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Check,
    Eye,
    EyeOff,
    FileText,
    LockKeyhole,
    Mail,
    MapPin,
    PackageCheck,
    Phone,
    ShieldCheck,
    Sparkles,
    Store,
    TrendingUp,
    User,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '../../components/ui/button';

const sellerBenefits = [
    {
        title: 'Jangkau Pembeli Lokal',
        desc: 'Produk Anda langsung terlihat oleh pembeli di sekitar kota dan lingkungan Anda.',
    },
    {
        title: 'Kelola Pesanan & Stok Mudah',
        desc: 'Dashboard terintegrasi untuk menambah produk, melacak pesanan, dan mencatat transaksi.',
    },
    {
        title: 'Transaksi Aman & Terjamin',
        desc: 'Sistem pembayaran aman dengan pencairan cepat dan perlindungan penjual terpercaya.',
    },
    {
        title: 'Dukungan Komunitas UMKM',
        desc: 'Dapatkan visibilitas melalui fitur promo lokal dan pendampingan ekosistem Pasaraya.',
    },
];

export default function SellerRegister({ message = 'Daftar sebagai pemilik toko', auth, errors = {} }) {
    const user = auth?.user;
    const csrfToken = typeof document !== 'undefined'
        ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''
        : '';
    const formErrors = Object.values(errors || {}).flatMap((error) => Array.isArray(error) ? error : [error]).filter(Boolean);

    const [showPassword, setShowPassword] = useState(false);

    if (user) {
        return (
            <main className="flex min-h-screen items-center justify-center bg-background p-6 text-foreground">
                <div className="w-full max-w-md rounded-[28px] border border-border bg-card p-8 text-center shadow-sm">
                    <img src="/images/logo.png" alt="Pasaraya logo" className="mx-auto size-14 rounded-2xl border border-border bg-background object-contain p-2" />
                    <h1 className="mt-5 text-3xl font-semibold tracking-tight">Anda sudah masuk</h1>
                    <p className="mt-3 text-sm text-muted-foreground">
                        Halo, {user.first_name || 'teman'}.
                    </p>
                    <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
                        <Link
                            href={user.role === 'seller' ? '/seller/dashboard' : '/'}
                            className="inline-flex items-center justify-center rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                        >
                            {user.role === 'seller' ? 'Ke Dashboard Penjual' : 'Ke Beranda'}
                        </Link>
                        <form method="post" action="/logout">
                            <input type="hidden" name="_token" value={csrfToken} />
                            <button type="submit" className="inline-flex w-full items-center justify-center rounded-full border border-border bg-background px-4 py-2 text-sm font-medium text-foreground">
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </main>
        );
    }

    return (
        <main className="min-h-screen bg-background text-foreground">
            <div className="mx-auto grid min-h-screen max-w-7xl gap-8 px-4 py-6 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:px-8 lg:py-10">
                <section className="flex items-center justify-center">
                    <div className="w-full max-w-xl rounded-[28px] border border-border bg-card p-6 shadow-sm sm:p-8">
                        {/* Selector Tab: Pembeli vs Penjual */}
                        <div className="mb-6 flex rounded-2xl border border-border bg-muted/60 p-1">
                            <Link
                                href="/register"
                                className="flex-1 rounded-xl py-2 text-center text-xs font-medium text-muted-foreground transition hover:text-foreground"
                            >
                                Akun Pembeli
                            </Link>
                            <span className="flex-1 rounded-xl bg-background py-2 text-center text-xs font-semibold text-primary shadow-sm">
                                Pemilik Toko / Seller
                            </span>
                        </div>

                        <div className="mb-7 flex items-center justify-between gap-4">
                            <div>
                                <div className="inline-flex items-center gap-1.5 rounded-full border border-primary/20 bg-primary/5 px-2.5 py-1 text-xs font-medium text-primary">
                                    <Store className="size-3.5" />
                                    Registrasi Toko UMKM
                                </div>
                                <h2 className="mt-2 text-3xl font-semibold tracking-tight text-foreground">Buka Toko Baru</h2>
                                <p className="mt-1 text-sm text-muted-foreground">{message}</p>
                            </div>
                            <img
                                src="/images/logo.png"
                                alt="Pasaraya logo"
                                className="size-12 rounded-2xl border border-border bg-background object-contain p-1.5 shadow-sm"
                            />
                        </div>

                        <form method="post" action="/register/seller" className="space-y-6">
                            <input type="hidden" name="_token" value={csrfToken} />

                            {formErrors.length > 0 && (
                                <div className="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-950/30 dark:text-red-200">
                                    <ul className="list-disc space-y-1 pl-5">
                                        {formErrors.map((error) => (
                                            <li key={error}>{error}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            {/* Section 1: Informasi Toko */}
                            <div className="space-y-4">
                                <div className="flex items-center gap-2 border-b border-border pb-2 text-xs font-semibold uppercase tracking-wider text-primary">
                                    <Store className="size-4" />
                                    Informasi Toko
                                </div>

                                <div className="space-y-2">
                                    <label htmlFor="store_name" className="text-sm font-medium text-foreground">
                                        Nama Toko <span className="text-primary">*</span>
                                    </label>
                                    <div className="relative">
                                        <Store className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <input
                                            id="store_name"
                                            name="store_name"
                                            type="text"
                                            placeholder="Contoh: Toko Berkah Jaya, Batik Nuansa Solo"
                                            className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                            required
                                        />
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <label htmlFor="store_address" className="text-sm font-medium text-foreground">
                                        Alamat Lengkap Toko / Lokasi <span className="text-primary">*</span>
                                    </label>
                                    <div className="relative">
                                        <MapPin className="pointer-events-none absolute left-3 top-3 size-4 text-muted-foreground" />
                                        <textarea
                                            id="store_address"
                                            name="store_address"
                                            rows={2}
                                            placeholder="Jl. Merdeka No. 10, Kel. Braga, Kec. Sumur Bandung, Kota Bandung"
                                            className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                            required
                                        />
                                    </div>
                                    <p className="text-xs text-muted-foreground">Alamat ini akan digunakan untuk perkiraan lokasi pengiriman kepada pembeli sekitar.</p>
                                </div>

                                <div className="space-y-2">
                                    <label htmlFor="store_description" className="text-sm font-medium text-foreground">
                                        Deskripsi Singkat Toko <span className="text-xs text-muted-foreground">(Opsional)</span>
                                    </label>
                                    <div className="relative">
                                        <FileText className="pointer-events-none absolute left-3 top-3 size-4 text-muted-foreground" />
                                        <textarea
                                            id="store_description"
                                            name="store_description"
                                            rows={2}
                                            placeholder="Menyediakan sembako murah, aneka bumbu dapur, dan sayur segar pilihan..."
                                            className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* Section 2: Data Pemilik Toko */}
                            <div className="space-y-4">
                                <div className="flex items-center gap-2 border-b border-border pb-2 text-xs font-semibold uppercase tracking-wider text-primary">
                                    <User className="size-4" />
                                    Data Pemilik Toko
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <label htmlFor="first_name" className="text-sm font-medium text-foreground">
                                            Nama Depan <span className="text-primary">*</span>
                                        </label>
                                        <div className="relative">
                                            <User className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                            <input
                                                id="first_name"
                                                name="first_name"
                                                type="text"
                                                placeholder="Ahmad"
                                                className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                                required
                                            />
                                        </div>
                                    </div>

                                    <div className="space-y-2">
                                        <label htmlFor="last_name" className="text-sm font-medium text-foreground">
                                            Nama Belakang <span className="text-primary">*</span>
                                        </label>
                                        <div className="relative">
                                            <User className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                            <input
                                                id="last_name"
                                                name="last_name"
                                                type="text"
                                                placeholder="Santoso"
                                                className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                                required
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <label htmlFor="phone" className="text-sm font-medium text-foreground">
                                            Nomor Telepon / WhatsApp <span className="text-primary">*</span>
                                        </label>
                                        <div className="relative">
                                            <Phone className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                            <input
                                                id="phone"
                                                name="phone"
                                                type="tel"
                                                placeholder="081234567890"
                                                className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                                required
                                            />
                                        </div>
                                    </div>

                                    <div className="space-y-2">
                                        <label htmlFor="email" className="text-sm font-medium text-foreground">
                                            Alamat Email <span className="text-primary">*</span>
                                        </label>
                                        <div className="relative">
                                            <Mail className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                            <input
                                                id="email"
                                                name="email"
                                                type="email"
                                                placeholder="toko@contoh.com"
                                                autoComplete="email"
                                                className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                                required
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {/* Section 3: Keamanan */}
                            <div className="space-y-4">
                                <div className="flex items-center gap-2 border-b border-border pb-2 text-xs font-semibold uppercase tracking-wider text-primary">
                                    <LockKeyhole className="size-4" />
                                    Kata Sandi Akun
                                </div>

                                <div className="space-y-2">
                                    <label htmlFor="password" className="text-sm font-medium text-foreground">
                                        Kata Sandi <span className="text-primary">*</span>
                                    </label>
                                    <div className="relative">
                                        <LockKeyhole className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <input
                                            id="password"
                                            name="password"
                                            type={showPassword ? 'text' : 'password'}
                                            autoComplete="new-password"
                                            placeholder="Minimal 8 karakter"
                                            className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-10 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                            required
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowPassword((prev) => !prev)}
                                            className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground transition hover:text-foreground"
                                            aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
                                        >
                                            {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                        </button>
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <label htmlFor="password_confirmation" className="text-sm font-medium text-foreground">
                                        Konfirmasi Kata Sandi <span className="text-primary">*</span>
                                    </label>
                                    <div className="relative">
                                        <LockKeyhole className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <input
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            type={showPassword ? 'text' : 'password'}
                                            autoComplete="new-password"
                                            placeholder="Ulangi kata sandi Anda"
                                            className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                            required
                                        />
                                    </div>
                                </div>
                            </div>

                            <label className="flex items-start gap-2 text-sm text-muted-foreground">
                                <input type="checkbox" className="mt-0.5 size-4 rounded border-border text-primary focus:ring-primary/20" required />
                                <span>
                                    Saya menyetujui <Link href="/login" className="font-medium text-primary hover:underline">Syarat & Ketentuan Penjual</Link> dan{' '}
                                    <Link href="/login" className="font-medium text-primary hover:underline">Kebijakan Privasi Pasaraya</Link>.
                                </span>
                            </label>

                            <Button type="submit" className="w-full gap-2 rounded-xl py-3 text-sm font-semibold">
                                <Store className="size-4" />
                                Buka Toko & Mulai Jualan
                                <ArrowRight className="size-4" />
                            </Button>
                        </form>

                        <div className="mt-6 flex flex-col gap-2.5 text-center text-sm text-muted-foreground">
                            <p>
                                Sudah memiliki akun toko?{' '}
                                <Link href="/login" className="font-semibold text-primary hover:underline">
                                    Masuk di sini
                                </Link>
                            </p>
                            <p>
                                Hanya ingin membeli produk?{' '}
                                <Link href="/register" className="font-medium text-foreground hover:text-primary hover:underline">
                                    Daftar sebagai pembeli
                                </Link>
                            </p>
                        </div>
                    </div>
                </section>

                <section className="relative overflow-hidden rounded-[28px] border border-border bg-card p-6 shadow-sm sm:p-8 lg:p-10">
                    <div className="absolute inset-x-0 top-0 h-44 bg-gradient-to-br from-primary/10 via-accent/10 to-transparent" />
                    <div className="relative flex h-full flex-col justify-between gap-8">
                        <div className="flex items-center gap-3">
                            <img
                                src="/images/logo.png"
                                alt="Pasaraya logo"
                                className="size-10 rounded-2xl border border-border bg-background object-contain p-1 shadow-sm"
                            />
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Pasaraya Seller</p>
                                <p className="text-sm text-muted-foreground">Platform UMKM & Toko Lokal</p>
                            </div>
                        </div>

                        <div className="space-y-6">
                            <div className="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-3 py-1.5 text-sm font-medium text-primary">
                                <Sparkles className="size-4" />
                                Kembangkan Bisnis Lokal Anda
                            </div>

                            <div className="space-y-4">
                                <h1 className="max-w-lg text-4xl font-semibold tracking-tight text-foreground sm:text-5xl">
                                    Buka toko online tanpa repot, raih omzet lebih besar.
                                </h1>
                                <p className="max-w-lg text-base leading-7 text-muted-foreground">
                                    Bergabung bersama ribuan UMKM lokal di Pasaraya. Nikmati kemudahan mengelola katalog produk, pesanan pelanggan, dan pengiriman dari satu dashboard yang intuitif.
                                </p>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                {sellerBenefits.map((item) => (
                                    <div key={item.title} className="rounded-2xl border border-border bg-background/80 p-3.5">
                                        <div className="mb-2 flex size-8 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                            <BadgeCheck className="size-4" />
                                        </div>
                                        <h4 className="text-sm font-semibold text-foreground">{item.title}</h4>
                                        <p className="mt-1 text-xs leading-5 text-muted-foreground">{item.desc}</p>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="rounded-2xl border border-border bg-background p-4">
                            <div className="flex items-center justify-between gap-4">
                                <div className="flex items-center gap-3">
                                    <div className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                        <Store className="size-5" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium text-foreground">2.8k+ Toko Lokal Aktif</p>
                                        <p className="text-xs text-muted-foreground">Telah bergabung dan berkembang di Pasaraya</p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-1.5 text-primary">
                                    <ShieldCheck className="size-5" />
                                    <span className="text-sm font-semibold">Terverifikasi</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    );
}
