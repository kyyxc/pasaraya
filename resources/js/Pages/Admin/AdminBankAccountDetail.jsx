import { router } from '@inertiajs/react';
import PageBreadcrumbs from '../../components/page-breadcrumbs';
import { ShieldCheck } from 'lucide-react';
import AdminSidebar from '../../components/admin-sidebar';

export default function AdminBankAccountDetail({ account = {}, flash = {}, errors = {} }) {
    const updateStatus = (verification_status) => router.patch(`/admin/bank-accounts/${account.id}/verification`, { verification_status });

    return (
        <main className="min-h-screen bg-background text-foreground">
            <AdminSidebar currentPath="/admin/revenue" />
            <div className="lg:pl-72">
                <div className="mx-auto page-container-wide page-gutter space-y-6 py-6">
                <PageBreadcrumbs items={[{ label: 'Keuangan', href: '/admin/revenue' }, { label: 'Verifikasi rekening' }]} />
                <header><p className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Verifikasi rekening · akses admin</p><h1 className="mt-1 text-3xl font-semibold">{account.bank_name}</h1></header>
                {flash.success ? <p className="rounded-xl bg-primary/10 p-3 text-sm text-primary">{flash.success}</p> : null}
                <section className="grid gap-6 lg:grid-cols-[1fr_0.7fr]">
                    <div className="rounded-3xl border border-border bg-card p-6">
                        <h2 className="text-xl font-semibold">Informasi rekening</h2>
                        <dl className="mt-5 grid gap-4 sm:grid-cols-2">
                            <div><dt className="text-xs text-muted-foreground">Seller</dt><dd className="mt-1 font-medium">{account.seller}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Nama pemilik</dt><dd className="mt-1 font-medium">{account.account_holder_name}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Nomor rekening · informasi terbatas</dt><dd className="mt-1 font-mono font-semibold">{account.account_number}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Status</dt><dd className="mt-1 capitalize">{account.verification_status}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Rekening utama</dt><dd className="mt-1">{account.is_primary ? 'Ya' : 'Tidak'}</dd></div>
                        </dl>
                    </div>
                    <aside className="rounded-3xl border border-border bg-card p-6">
                        <div className="flex gap-3"><ShieldCheck className="size-5 shrink-0 text-primary" /><p className="text-sm text-muted-foreground">Verifikasi ini dilakukan manual oleh admin. Aplikasi belum terhubung ke provider verifikasi rekening bank.</p></div>
                        {errors.verification_status ? <p className="mt-3 text-xs text-destructive">{errors.verification_status}</p> : null}
                        {['unverified', 'pending'].includes(account.verification_status) ? <div className="mt-5 grid gap-3"><button onClick={() => updateStatus('verified')} className="rounded-full bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground">Tandai sudah diperiksa dan verifikasi</button><button onClick={() => updateStatus('rejected')} className="rounded-full border border-border px-4 py-2.5 text-sm">Tolak rekening</button></div> : null}
                    </aside>
                </section>
                </div>
            </div>
        </main>
    );
}
