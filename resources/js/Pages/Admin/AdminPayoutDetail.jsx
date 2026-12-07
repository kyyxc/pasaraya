import { router } from '@inertiajs/react';
import PageBreadcrumbs from '../../components/page-breadcrumbs';
import { ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import AdminSidebar from '../../components/admin-sidebar';

const rupiah = (value) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));

export default function AdminPayoutDetail({ payout = {}, payoutProviderConfigured = false, payoutDemoMode = false, flash = {}, errors = {} }) {
    const [reason, setReason] = useState('');
    const process = () => router.post(`/admin/payouts/${payout.id}/process`);
    const reject = () => router.post(`/admin/payouts/${payout.id}/reject`, { reason });
    const payoutNotice = payout.is_simulated
        ? 'Payout ini diselesaikan sebagai simulasi; tidak ada uang yang dikirim ke rekening.'
        : payout.status === 'completed'
            ? 'Payout ini tercatat selesai oleh provider. Pastikan hasilnya sesuai dengan konfirmasi provider.'
            : payout.status !== 'pending'
                ? `Status payout saat ini: ${payout.status}. Lihat riwayat proses untuk detail.`
                : payoutDemoMode
                    ? 'Mode simulasi aktif. Memproses payout akan mencatat status selesai dan memperbarui ledger demo, tetapi tidak mengirim uang ke rekening. Mode ini hanya tersedia di local/testing.'
                    : payoutProviderConfigured
                        ? 'Provider aktif. Memproses payout akan mengirim instruksi transfer dan hasil provider yang menentukan status akhir.'
                        : 'Provider disbursement belum aktif. Sistem tidak dapat mengirim transfer atau menandai payout berhasil. Saldo tetap ditahan sampai provider dikonfigurasi atau pengajuan ditolak.';

    return (
        <main className="min-h-screen bg-background text-foreground">
            <AdminSidebar currentPath="/admin/revenue" />
            <div className="lg:pl-72">
                <div className="mx-auto page-container-wide page-gutter space-y-6 py-6">
                <PageBreadcrumbs items={[{ label: 'Keuangan', href: '/admin/revenue' }, { label: 'Detail payout' }]} />
                <header><p className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Detail payout</p><h1 className="mt-1 text-3xl font-semibold">{payout.reference_id}</h1></header>
                {flash.success ? <p className="rounded-xl bg-primary/10 p-3 text-sm text-primary">{flash.success}</p> : null}
                {errors.payout ? <p className="rounded-xl bg-destructive/10 p-3 text-sm text-destructive">{errors.payout}</p> : null}
                <section className="grid gap-6 lg:grid-cols-[1fr_0.7fr]">
                    <div className="rounded-3xl border border-border bg-card p-6">
                        <h2 className="text-xl font-semibold">Seller & rekening tujuan</h2>
                        <dl className="mt-5 grid gap-4 sm:grid-cols-2">
                            <div><dt className="text-xs text-muted-foreground">Toko / seller</dt><dd className="mt-1 font-medium">{payout.store} · {payout.seller}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Status</dt><dd className="mt-1 font-medium capitalize">{payout.status}{payout.is_simulated ? ' (Simulasi)' : ''}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Nominal payout</dt><dd className="mt-1 font-medium">{rupiah(payout.amount)}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Biaya</dt><dd className="mt-1 font-medium">{rupiah(payout.fee)}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Bank</dt><dd className="mt-1 font-medium">{payout.bank_name}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Nama rekening</dt><dd className="mt-1 font-medium">{payout.account_name}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">Nomor rekening (akses admin)</dt><dd className="mt-1 font-mono font-medium">{payout.account_number}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">{payout.is_simulated ? 'Referensi simulasi' : 'Reference provider'}</dt><dd className="mt-1 font-mono font-medium">{payout.provider_reference || 'Belum tersedia'}</dd></div>
                            <div><dt className="text-xs text-muted-foreground">{payout.is_simulated ? 'Waktu simulasi' : 'Waktu transfer'}</dt><dd className="mt-1 font-medium">{payout.transferred_at ? new Date(payout.transferred_at).toLocaleString('id-ID') : payout.is_simulated ? 'Belum disimulasikan' : 'Belum ditransfer'}</dd></div>
                        </dl>
                    </div>
                    <div className="space-y-4">
                        <div className="rounded-3xl border border-amber-500/30 bg-amber-500/5 p-5 text-sm"><div className="flex gap-3"><ShieldAlert className="size-5 shrink-0 text-amber-600" /><p>{payoutNotice}</p></div></div>
                        {payout.status === 'pending' ? <div className="rounded-3xl border border-border bg-card p-5"><button type="button" disabled={!payoutProviderConfigured} onClick={process} className="w-full rounded-full bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-50">{payoutDemoMode ? 'Simulasikan payout' : 'Proses melalui provider'}</button><label className="mt-4 grid gap-2 text-sm">Alasan penolakan<input value={reason} onChange={(event) => setReason(event.target.value)} maxLength={1000} className="rounded-xl border border-border bg-background px-3 py-2.5" /></label>{errors.reason ? <p className="mt-1 text-xs text-destructive">{errors.reason}</p> : null}<button type="button" disabled={!reason.trim()} onClick={reject} className="mt-3 w-full rounded-full border border-destructive/40 px-4 py-2.5 text-sm text-destructive disabled:opacity-50">Tolak dan kembalikan saldo</button></div> : null}
                    </div>
                </section>
                <section className="rounded-3xl border border-border bg-card p-6"><h2 className="text-xl font-semibold">Riwayat proses</h2><div className="mt-4 space-y-3">{(payout.logs ?? []).map((log, index) => <div key={`${log.at}-${index}`} className="flex flex-wrap justify-between gap-3 border-l-2 border-primary/30 pl-4 text-sm"><div><p className="font-medium"><span className="capitalize">{log.from || 'baru'}</span> → <span className="capitalize">{log.to}</span></p><p className="text-muted-foreground">{log.message || '—'} {log.actor ? `· ${log.actor}` : ''}</p>{log.reference_id ? <p className="font-mono text-xs text-muted-foreground">{log.reference_id}</p> : null}</div><time className="text-xs text-muted-foreground">{new Date(log.at).toLocaleString('id-ID')}</time></div>)}{!payout.logs?.length ? <p className="text-sm text-muted-foreground">Belum ada histori.</p> : null}</div></section>
                </div>
            </div>
        </main>
    );
}
