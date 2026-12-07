import { Link } from '@inertiajs/react';
import { ArrowUpRight, CreditCard, DollarSign, Landmark, Search, ShieldCheck } from 'lucide-react';
import AdminSidebar from '../../components/admin-sidebar';

const formatCurrency = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

export default function AdminRevenue({ totals = {}, payments = [], commissionRules = [], payoutRequests = [], walletTransactions = [], bankAccountsToVerify = [], payoutDemoMode = false }) {
    const statCards = [
        { label: 'Total GMV', value: formatCurrency(totals.gmv ?? 0), icon: DollarSign },
        { label: 'Pendapatan Marketplace', value: formatCurrency(totals.marketplace_revenue ?? 0), icon: Landmark },
        { label: 'Estimasi Komisi', value: formatCurrency(totals.platform_commission ?? 0), icon: CreditCard },
        { label: 'Saldo seller tertunda', value: formatCurrency(totals.pending_balance ?? 0), icon: ShieldCheck },
        { label: 'Saldo seller tersedia', value: formatCurrency(totals.available_balance ?? 0), icon: Landmark },
        { label: 'Total payout tercatat', value: formatCurrency(totals.total_withdrawn ?? 0), icon: CreditCard },
    ];

    return (
        <main className="min-h-screen bg-background text-foreground">
            <AdminSidebar currentPath="/admin/revenue" />

            <div className="lg:pl-72">
                <div className="mx-auto page-container-wide space-y-6 page-gutter py-6">
                    <header className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                        <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p className="text-sm font-medium uppercase tracking-[0.22em] text-primary">Finance</p>
                                <h1 className="mt-2 text-3xl font-semibold tracking-tight">Payment & Revenue Management</h1>
                            </div>
                            <Link href="/admin/dashboard" className="rounded-full border border-border bg-background px-4 py-2 text-sm font-medium text-foreground hover:border-primary/40 hover:text-primary">
                                Dashboard
                            </Link>
                        </div>
                    </header>

                    <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {statCards.map(({ label, value, icon: Icon }) => (
                            <div key={label} className="rounded-[24px] border border-border bg-card p-4 shadow-sm">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-sm text-muted-foreground">{label}</p>
                                        <p className="mt-3 text-2xl font-semibold">{value}</p>
                                    </div>
                                    <div className="flex size-11 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                        <Icon className="size-5" />
                                    </div>
                                </div>
                            </div>
                        ))}
                    </section>

                    <section className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                        <h2 className="text-xl font-semibold">Verifikasi rekening seller</h2>
                        <p className="mt-1 text-sm text-muted-foreground">Verifikasi dilakukan admin setelah pemeriksaan di luar sistem. Data ini belum diverifikasi otomatis oleh bank.</p>
                        <div className="mt-4 grid gap-3 md:grid-cols-2">{bankAccountsToVerify.map((account) => <div key={account.id} className="flex flex-wrap items-center gap-3 rounded-2xl border border-border p-4 text-sm"><div className="min-w-48 flex-1"><p className="font-medium">{account.bank} · {account.masked_number}</p><p className="text-xs text-muted-foreground">{account.holder} · {account.seller}</p></div><Link href={`/admin/bank-accounts/${account.id}`} className="rounded-full border border-border px-3 py-1.5">Tinjau rekening</Link></div>)}</div>
                        {!bankAccountsToVerify.length ? <p className="mt-4 text-sm text-muted-foreground">Tidak ada rekening menunggu verifikasi.</p> : null}
                    </section>

                    <section className="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <h2 className="text-xl font-semibold">Pengajuan payout toko</h2>
                            {payoutDemoMode ? <p className="mt-2 rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-sm text-amber-900 dark:text-amber-200">Mode simulasi aktif: payout yang diproses hanya memperbarui data demo dan tidak mengirim uang sungguhan.</p> : null}
                            <div className="mt-4 space-y-3">
                                {payoutRequests.length ? payoutRequests.map((payout) => (
                                    <div key={payout.id} className="flex flex-wrap items-center gap-3 rounded-2xl border border-border p-4 text-sm">
                                        <div className="min-w-48 flex-1"><p className="font-medium">{payout.store} · {formatCurrency(payout.amount)}</p><p className="text-xs text-muted-foreground">{payout.reference_id} · {payout.bank} · {payout.account}</p></div>
                                        <span className="capitalize text-muted-foreground">{payout.status}{payout.is_simulated ? ' · simulasi' : ''}</span>
                                        <Link href={`/admin/payouts/${payout.id}`} className="rounded-full border border-border px-3 py-1.5">Detail & proses</Link>
                                    </div>
                                )) : <p className="text-sm text-muted-foreground">Belum ada pengajuan payout.</p>}
                            </div>
                        </div>
                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <div className="flex items-center justify-between gap-3">
                                <h2 className="text-xl font-semibold">Riwayat Pembayaran</h2>
                                <div className="relative w-full max-w-xs">
                                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <input type="text" placeholder="Cari pembayaran" className="w-full rounded-xl border border-border bg-background py-2.5 pl-10 pr-3 text-sm" />
                                </div>
                            </div>

                            <div className="mt-6 overflow-x-auto">
                                <table className="min-w-full text-left text-sm">
                                    <thead className="text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-3 font-medium">ID</th>
                                            <th className="px-3 py-3 font-medium">Order</th>
                                            <th className="px-3 py-3 font-medium">Buyer</th>
                                            <th className="px-3 py-3 font-medium">Metode</th>
                                            <th className="px-3 py-3 font-medium">Riwayat status</th>
                                            <th className="px-3 py-3 font-medium">Jumlah</th>
                                            <th className="px-3 py-3 font-medium">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {payments.map((item) => (
                                            <tr key={item.id} className="border-t border-border/80">
                                                <td className="px-3 py-4 font-medium">{item.id}</td>
                                                <td className="px-3 py-4">{item.order}</td>
                                                <td className="px-3 py-4">{item.buyer}</td>
                                                <td className="px-3 py-4">{item.payment_type || item.method}<span className="block text-xs text-muted-foreground">{item.provider}</span></td>
                                                <td className="px-3 py-4">{item.history?.length ? item.history.map((event) => `${event.status} · ${event.created_at}`).join(' → ') : 'Belum ada notifikasi'}</td>
                                                <td className="px-3 py-4 text-primary">{item.amount}</td>
                                                <td className="px-3 py-4">
                                                    <span className={`inline-flex rounded-full px-2 py-1 text-xs font-medium ${item.status === 'Success' ? 'bg-emerald-500/10 text-emerald-700' : item.status === 'Pending' ? 'bg-amber-500/10 text-amber-700' : 'bg-slate-500/10 text-slate-700'}`}>
                                                        {item.status}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <p className="text-sm font-medium uppercase tracking-[0.2em] text-primary">Commission</p>
                            <h2 className="mt-2 text-xl font-semibold">Aturan Komisi</h2>
                            <div className="mt-6 space-y-4">
                                {commissionRules.map((rule) => (
                                    <div key={rule.label} className="rounded-2xl border border-border bg-background p-3">
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="font-medium">{rule.label}</p>
                                            <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-1 text-xs font-medium text-primary">
                                                <ArrowUpRight className="size-3" /> {rule.value}
                                            </span>
                                        </div>
                                        <p className="mt-2 text-sm text-muted-foreground">{rule.note}</p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>

                    <section className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                        <h2 className="text-xl font-semibold">Ledger seller terbaru</h2>
                        <div className="mt-4 overflow-x-auto"><table className="min-w-full text-left text-sm"><thead className="text-xs text-muted-foreground"><tr><th className="px-3 py-2">Waktu</th><th className="px-3 py-2">Seller</th><th className="px-3 py-2">Jenis</th><th className="px-3 py-2">Rincian</th><th className="px-3 py-2">Referensi</th><th className="px-3 py-2 text-right">Nominal</th></tr></thead><tbody>{(walletTransactions.data ?? []).map((row) => <tr key={row.id} className="border-t border-border"><td className="px-3 py-3">{row.created_at}</td><td className="px-3 py-3">{row.seller}</td><td className="px-3 py-3">{row.type} · {row.balance_type}</td><td className="px-3 py-3">{row.description}</td><td className="px-3 py-3 font-mono text-xs">{row.reference_id}</td><td className="px-3 py-3 text-right">{formatCurrency(row.amount)}</td></tr>)}</tbody></table>{!walletTransactions.data?.length ? <p className="py-4 text-sm text-muted-foreground">Belum ada transaksi wallet.</p> : null}</div>
                        <nav aria-label="Halaman ledger seller" className="mt-4 flex flex-wrap gap-2">{(walletTransactions.links ?? []).map((link, index) => link.url ? <Link key={`${link.label}-${index}`} href={link.url} preserveScroll className={`rounded-lg border px-3 py-1.5 text-xs ${link.active ? 'border-primary bg-primary/10 text-primary' : 'border-border text-muted-foreground'}`}>{link.label.replace('&laquo; Previous', 'Sebelumnya').replace('Next &raquo;', 'Berikutnya')}</Link> : null)}</nav>
                    </section>
                </div>
            </div>
        </main>
    );
}
