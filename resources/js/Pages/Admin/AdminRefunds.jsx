import { Link, router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';
import AdminSidebar from '../../components/admin-sidebar';
import ProfileMenu from '../../components/profile-menu';

const rupiah = (value) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value ?? 0));

export default function AdminRefunds({ auth, refundRequests = {} }) {
    const [busyId, setBusyId] = useState(null);
    const [references, setReferences] = useState({});
    const rows = refundRequests.data ?? [];
    const action = (id, endpoint, data = {}) => {
        setBusyId(id);
        router.post(`/admin/refunds/${id}/${endpoint}`, data, { preserveScroll: true, onFinish: () => setBusyId(null) });
    };

    return <main className="min-h-screen bg-background text-foreground"><AdminSidebar currentPath="/admin/refunds" /><div className="lg:pl-72">
        <header className="sticky top-0 z-20 border-b border-border bg-background/80 backdrop-blur-sm"><div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-4"><div><p className="text-[11px] font-semibold uppercase tracking-[0.18em] text-primary">Keuangan</p><h1 className="mt-1 text-2xl font-semibold">Permintaan Refund</h1></div><ProfileMenu user={auth?.user} /></div></header>
        <div className="mx-auto page-container page-gutter py-6"><div className="mb-5 rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm text-muted-foreground">Refund Midtrans baru selesai setelah notifikasi provider diterima. Untuk metode lain, pilih proses manual dan masukkan reference provider setelah refund benar-benar dikonfirmasi. Bagian pendapatan seller ditahan selama proses refund.</div>
            <section className="space-y-4">{rows.length ? rows.map((item) => <article key={item.id} className="rounded-3xl border border-border bg-card p-5 shadow-sm"><div className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="font-semibold">Order {item.order_number} · {item.seller_name}</h2><p className="mt-1 text-sm text-muted-foreground">Pembeli: {item.buyer_name} ({item.buyer_email}) · diminta oleh {item.requested_by}</p></div><span className="rounded-full border border-border px-3 py-1 text-xs font-medium">{item.status}</span></div>
                <div className="mt-4 grid gap-3 text-sm sm:grid-cols-3"><p>Nominal refund <strong className="block">{rupiah(item.amount)}</strong></p><p>Penahanan seller <strong className="block">{rupiah(item.seller_amount)}</strong></p><p>Pembayaran <strong className="block">{item.payment_provider} / {item.payment_type || '—'}</strong></p></div>
                <p className="mt-4 whitespace-pre-wrap rounded-xl bg-muted/40 p-3 text-sm">{item.reason}</p><p className="mt-2 text-xs text-muted-foreground">Reference internal: {item.reference_id}{item.provider_reference ? ` · Provider: ${item.provider_reference}` : ''}</p>
                {item.status === 'requested' ? <div className="mt-4 flex flex-wrap gap-2"><button disabled={busyId === item.id} onClick={() => action(item.id, 'approve', { mode: 'midtrans' })} className="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50">Kirim refund ke Midtrans</button><button disabled={busyId === item.id} onClick={() => action(item.id, 'approve', { mode: 'manual' })} className="rounded-full border border-border px-4 py-2 text-sm font-semibold disabled:opacity-50">Proses manual via provider</button><button disabled={busyId === item.id} onClick={() => { const failure_reason = window.prompt('Alasan penolakan:'); if (failure_reason) action(item.id, 'reject', { failure_reason }); }} className="rounded-full border border-destructive/30 px-4 py-2 text-sm text-destructive disabled:opacity-50">Tolak</button></div> : null}
                {item.status === 'processing' && item.processing_mode === 'manual' ? <div className="mt-4 flex flex-wrap items-center gap-2"><input value={references[item.id] ?? ''} onChange={(event) => setReferences((state) => ({ ...state, [item.id]: event.target.value }))} placeholder="Reference refund provider" className="min-w-60 flex-1 rounded-xl border border-border bg-background px-3 py-2 text-sm" /><button disabled={busyId === item.id || !(references[item.id] ?? '').trim()} onClick={() => action(item.id, 'complete', { provider_reference: references[item.id] })} className="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground disabled:opacity-50">Konfirmasi refund selesai</button></div> : null}
                {item.failure_reason ? <p className="mt-3 text-sm text-destructive">{item.failure_reason}</p> : null}
            </article>) : <div className="rounded-3xl border border-dashed border-border p-12 text-center text-muted-foreground"><RotateCcw className="mx-auto size-8" /><p className="mt-3">Belum ada permintaan refund.</p></div>}</section>
            <nav className="mt-5 flex flex-wrap gap-2">{(refundRequests.links ?? []).map((link, index) => link.url ? <Link key={`${link.label}-${index}`} href={link.url} className={`rounded-lg border px-3 py-1.5 text-xs ${link.active ? 'border-primary bg-primary/10 text-primary' : 'border-border text-muted-foreground'}`}>{link.label}</Link> : null)}</nav>
        </div></div></main>;
}
