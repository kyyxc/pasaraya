import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Check,
    Mail,
    MapPin,
    PackageCheck,
    Phone,
    ShieldCheck,
    Store,
    User,
} from 'lucide-react';
import { Button } from '../../components/ui/button';

const buyerBenefits = [
    'Jelajahi produk segar dan kerajinan lokal terbaik',
    'Pembayaran aman dan perlindungan pembeli terpercaya',
    'Pengiriman lokal cepat langsung ke lokasi Anda',
];

export default function Register({ message = 'Silakan daftar', auth, errors = {} }) {
    const user = auth?.user;
    const csrfToken = typeof document !== 'undefined'
        ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''
        : '';
    const formErrors = Object.values(errors || {}).flatMap((error) => Array.isArray(error) ? error : [error]).filter(Boolean);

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
                        <Link href="/" className="inline-flex items-center justify-center rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90">
                            Ke beranda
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
            <div className="mx-auto grid min-h-screen max-w-7xl gap-8 px-4 py-6 sm:px-6 lg:grid-cols-[0.95fr_1.05fr] lg:px-8 lg:py-10">
                <section className="flex items-center justify-center">
                    <div className="w-full max-w-xl rounded-[28px] border border-border bg-card p-6 shadow-sm sm:p-8">
                        {/* Selector Tab: Pembeli vs Penjual */}
                        <div className="mb-6 flex rounded-2xl border border-border bg-muted/60 p-1">
                            <span className="flex-1 rounded-xl bg-background py-2 text-center text-xs font-semibold text-primary shadow-sm">
                                Akun Pembeli
                            </span>
                            <Link
                                href="/register/seller"
                                className="flex-1 rounded-xl py-2 text-center text-xs font-medium text-muted-foreground transition hover:text-foreground"
                            >
                                Pemilik Toko / Seller
                            </Link>
                        </div>

                        <div className="mb-7 flex items-center justify-between gap-4">
                            <div>
                                <p className="text-sm font-medium uppercase tracking-[0.22em] text-primary">Bergabung dengan Pasaraya</p>
                                <h2 className="mt-2 text-3xl font-semibold tracking-tight text-foreground">Buat akun Anda</h2>
                            </div>
                            <img
                                src="/images/logo.png"
                                alt="Pasaraya logo"
                                className="size-11 rounded-2xl border border-border bg-background object-contain p-1.5 shadow-sm"
                            />
                        </div>

                        <form method="post" action="/register" className="space-y-5">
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
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <label htmlFor="first_name" className="text-sm font-medium text-foreground">
                                        Nama depan
                                    </label>
                                    <div className="relative">
                                        <User className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <input
                                            id="first_name"
                                            name="first_name"
                                            type="text"
                                            placeholder="Jane"
                                            className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                            required
                                        />
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <label htmlFor="last_name" className="text-sm font-medium text-foreground">
                                        Nama belakang
                                    </label>
                                    <div className="relative">
                                        <User className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <input
                                            id="last_name"
                                            name="last_name"
                                            type="text"
                                            placeholder="Doe"
                                            className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                            required
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="space-y-2">
                                <label htmlFor="phone" className="text-sm font-medium text-foreground">
                                    Nomor telepon
                                </label>
                                <div className="relative">
                                    <Phone className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <input
                                        id="phone"
                                        name="phone"
                                        type="tel"
                                        placeholder="+62 812 3456 7890"
                                        className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                    />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <label htmlFor="email" className="text-sm font-medium text-foreground">
                                    Alamat email
                                </label>
                                <div className="relative">
                                    <Mail className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <input
                                        id="email"
                                        name="email"
                                        type="email"
                                        placeholder="nama@contoh.com"
                                        autoComplete="email"
                                        className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                        required
                                    />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <label htmlFor="city" className="text-sm font-medium text-foreground">
                                    Kota atau lingkungan
                                </label>
                                <div className="relative">
                                    <MapPin className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <input
                                        id="city"
                                        name="city"
                                        type="text"
                                        placeholder="Bandung, Jawa Barat"
                                        className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                    />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <label htmlFor="password" className="text-sm font-medium text-foreground">
                                    Kata sandi
                                </label>
                                <input
                                    id="password"
                                    name="password"
                                    type="password"
                                    autoComplete="new-password"
                                    placeholder="Buat kata sandi yang aman"
                                    className="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                    required
                                />
                            </div>

                            <div className="space-y-2">
                                <label htmlFor="password_confirmation" className="text-sm font-medium text-foreground">
                                    Konfirmasi kata sandi
                                </label>
                                <input
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    type="password"
                                    autoComplete="new-password"
                                    placeholder="Ulangi kata sandi Anda"
                                    className="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-3 focus:ring-primary/20"
                                    required
                                />
                            </div>

                            <label className="flex items-start gap-2 text-sm text-muted-foreground">
                                <input type="checkbox" className="mt-0.5 size-4 rounded border-border text-primary focus:ring-primary/20" required />
                                <span>
                                    Saya setuju dengan <Link href="/login" className="font-medium text-primary hover:underline">Syarat</Link> dan{' '}
                                    <Link href="/login" className="font-medium text-primary hover:underline">Kebijakan Privasi</Link>.
                                </span>
                            </label>

                            <Button type="submit" className="w-full gap-2 rounded-xl px-4 py-2.5 text-sm font-medium">
                                Buat akun
                                <ArrowRight className="size-4" />
                            </Button>
                        </form>

                        <div className="my-5 flex items-center gap-3 text-xs uppercase tracking-[0.18em] text-muted-foreground">
                            <span className="h-px flex-1 bg-border" />
                            atau daftar dengan
                            <span className="h-px flex-1 bg-border" />
                        </div>

                        <a
                            href="/auth/google/redirect"
                            className="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-border bg-background px-4 py-2.5 text-sm font-medium text-foreground transition hover:border-primary/40 hover:bg-muted"
                        >
                            <svg className="size-4" viewBox="0 0 24 24">
                                <path
                                    fill="#4285F4"
                                    d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
                                />
                                <path
                                    fill="#34A853"
                                    d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
                                />
                                <path
                                    fill="#FBBC05"
                                    d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"
                                />
                                <path
                                    fill="#EA4335"
                                    d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"
                                />
                            </svg>
                            <span>Daftar dengan Google</span>
                        </a>

                        <p className="mt-6 text-center text-sm text-muted-foreground">
                            Sudah punya akun?{' '}
                            <Link href="/login" className="font-semibold text-primary hover:underline">
                                Masuk
                            </Link>
                        </p>

                        <div className="mt-5 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-center">
                            <p className="text-xs text-muted-foreground">Ingin membuka toko dan mulai berjualan?</p>
                            <Link
                                href="/register/seller"
                                className="mt-2 inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                            >
                                <Store className="size-4" />
                                Daftar sebagai pemilik toko
                                <ArrowRight className="size-4" />
                            </Link>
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
                                <p className="text-xs font-semibold uppercase tracking-[0.22em] text-primary">Mengapa bergabung</p>
                                <p className="text-sm text-muted-foreground">Jaringan belanja lokal terpercaya</p>
                            </div>
                        </div>

                        <div className="space-y-6">
                            <div className="space-y-4">
                                <h1 className="max-w-lg text-4xl font-semibold tracking-tight text-foreground sm:text-5xl">
                                    Belanja kebutuhan harian dari UMKM lokal pilihan.
                                </h1>
                                <p className="max-w-lg text-base leading-7 text-muted-foreground">
                                    {message}. Dapatkan kemudahan belanja bahan segar, makanan, dan produk UMKM lokal favorit langsung dari pedagang sekitar Anda.
                                </p>
                            </div>

                            <div className="space-y-4">
                                {buyerBenefits.map((benefit) => (
                                    <div key={benefit} className="flex items-start gap-3 rounded-2xl border border-border bg-background/80 p-3">
                                        <div className="mt-0.5 flex size-8 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                            <Check className="size-4" />
                                        </div>
                                        <p className="text-sm font-medium leading-6 text-foreground">{benefit}</p>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="rounded-2xl border border-border bg-background p-4">
                            <div className="flex items-center justify-between gap-4">
                                <div>
                                    <p className="text-sm font-medium text-foreground">Status marketplace</p>
                                    <p className="text-xs text-muted-foreground">Penjual aktif minggu ini</p>
                                </div>
                                <div className="flex items-center gap-2 text-primary">
                                    <PackageCheck className="size-5" />
                                    <span className="text-lg font-semibold">2.8k+</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    );
}
