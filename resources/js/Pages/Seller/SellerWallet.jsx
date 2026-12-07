import { Link } from '@inertiajs/react';
import { ArrowDownToLine, Banknote, Clock3, Wallet } from 'lucide-react';
import ProfileMenu from '../../components/profile-menu';
import SellerSidebar from '../../components/seller-sidebar';

const rupiah = (value) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));
const token = () => typeof document === 'undefined' ? '' : document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export default function SellerWallet({ auth, balances = {}, transactions = {}, commissionDetails = [], payouts = [], bankAccounts = [], filters = {}, errors = {}, flash = {}, payoutDemoMode = false }) {
    const rows = transactions.data ?? [];
    const cards = [
        ['Saldo tersedia', balances.available, Wallet],
        ['Saldo tertunda', balances.pending, Clock3],
        ['Total pendapatan bersih', balances.earnings, Banknote],
        ['Total payout tercatat', balances.withdrawn, ArrowDownToLine],
    ];

    return (
        <main className="min-h-screen bg-background text-foreground">
            <SellerSidebar currentPath="/seller/wallet" store={auth?.user?.store} />
            <div className="lg:pl-72">
                <header className="sticky top-0 z-20 border-b border-border bg-background/90">
                    <div className="mx-auto flex page-container page-gutter items-center justify-between py-4">
                        <div><p className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Keuangan seller</p><h1 className="mt-1 text-2xl font-semibold">Saldo & pencairan</h1></div>
                        <ProfileMenu user={auth?.user} />
                    </div>
                </header>
                <div className="mx-auto page-container space-y-6 page-gutter py-6">
                    {flash.success ? <div className="rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">{flash.success}</div> : null}
                    {payoutDemoMode ? <div className="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm text-amber-900 dark:text-amber-200">Mode simulasi aktif: payout yang diproses hanya memperbarui data demo dan tidak mengirim uang sungguhan.</div> : null}
                    <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {cards.map(([label, amount, Icon]) => <article key={label} className="rounded-3xl border border-border bg-card p-5"><div className="flex items-center justify-between text-muted-foreground"><span className="text-sm">{label}</span><Icon className="size-5 text-primary" /></div><p className="mt-4 text-2xl font-semibold">{rupiah(amount)}</p></article>)}
                    </section>

                    <section className="grid gap-6 xl:grid-cols-[0.8fr_1.2fr]">
                        <div className="space-y-6">
                            <div className="rounded-3xl border border-border bg-card p-5">
                                <h2 className="text-lg font-semibold">Ajukan pencairan</h2>
                                <p className="mt-1 text-sm text-muted-foreground">Minimum Rp10.000. Saldo langsung ditahan saat pengajuan dibuat.</p>
                                <form method="post" action="/seller/wallet/payouts" className="mt-4 grid gap-3">
                                    <input type="hidden" name="_token" value={token()} />
                                    <label className="grid gap-1 text-sm">Rekening terverifikasi
                                        <select name="bank_account_id" required defaultValue="" className="rounded-xl border border-border bg-background px-3 py-2.5">
                                            <option value="" disabled>Pilih rekening</option>
                                            {bankAccounts.filter((account) => account.verification_status === 'verified').map((account) => <option key={account.id} value={account.id}>{account.bank_name} · {account.masked_account_number} · {account.account_holder_name}</option>)}
                                        </select>
                                    </label>
                                    {errors.bank_account_id ? <p className="text-xs text-destructive">{errors.bank_account_id}</p> : null}
                                    <label className="grid gap-1 text-sm">Nominal (rupiah)
                                        <input name="amount" type="number" min="10000" step="1" required className="rounded-xl border border-border bg-background px-3 py-2.5" />
                                    </label>
                                    {errors.amount ? <p className="text-xs text-destructive">{errors.amount}</p> : null}
                                    {errors.payout ? <p className="text-xs text-destructive">{errors.payout}</p> : null}
                                    <button disabled={!bankAccounts.some((account) => account.verification_status === 'verified')} className="rounded-full bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50">Buat pengajuan payout</button>
                                </form>
                                <p className="mt-3 text-xs text-muted-foreground">{payoutDemoMode ? 'Pengajuan dapat diproses admin sebagai simulasi demo; tidak ada transfer uang sungguhan.' : 'Payout provider belum aktif. Pengajuan tidak akan dianggap berhasil sampai provider transfer terkonfigurasi dan mengonfirmasi hasil.'}</p>
                            </div>

                            <div className="rounded-3xl border border-border bg-card p-5">
                                <h2 className="text-lg font-semibold">Rekening bank</h2>
                                {errors.bank_account ? <p className="mt-2 text-xs text-destructive">{errors.bank_account}</p> : null}
                                <form method="post" action="/seller/bank-accounts" className="mt-4 grid gap-3 rounded-2xl border border-dashed border-border p-4">
                                    <input type="hidden" name="_token" value={token()} />
                                    <input name="bank_name" required maxLength="100" placeholder="Nama bank" className="rounded-xl border border-border bg-background px-3 py-2.5 text-sm" />
                                    <input name="account_number" required inputMode="numeric" pattern="[0-9]{5,30}" placeholder="Nomor rekening" className="rounded-xl border border-border bg-background px-3 py-2.5 text-sm" />
                                    <input name="account_holder_name" required maxLength="150" placeholder="Nama pemilik rekening" className="rounded-xl border border-border bg-background px-3 py-2.5 text-sm" />
                                    <label className="flex items-center gap-2 text-sm"><input type="checkbox" name="is_primary" value="1" /> Jadikan rekening utama</label>
                                    <button className="rounded-full border border-border px-4 py-2 text-sm font-medium">Tambah rekening</button>
                                </form>
                                {errors.account_number ? <p className="mt-2 text-xs text-destructive">{errors.account_number}</p> : null}
                                <div className="mt-4 space-y-3">
                                    {bankAccounts.map((account) => <article key={account.id} className="rounded-2xl border border-border p-4">
                                        <div className="flex flex-wrap items-start justify-between gap-2"><div><p className="font-medium">{account.bank_name} {account.is_primary ? <span className="text-xs text-primary">· Utama</span> : null}</p><p className="mt-1 text-sm text-muted-foreground">{account.masked_account_number} · {account.account_holder_name}</p></div><span className="rounded-full bg-muted px-2.5 py-1 text-xs capitalize">{account.verification_status}</span></div>
                                        <form method="post" action={`/seller/bank-accounts/${account.id}`} className="mt-4 grid gap-2 sm:grid-cols-3">
                                            <input type="hidden" name="_token" value={token()} /><input type="hidden" name="_method" value="PUT" />
                                            <input name="bank_name" required maxLength="100" defaultValue={account.bank_name} aria-label="Nama bank" className="rounded-lg border border-border bg-background px-2 py-2 text-xs" />
                                            <input name="account_number" required inputMode="numeric" pattern="[0-9]{5,30}" placeholder="Masukkan nomor baru" aria-label="Nomor rekening baru" className="rounded-lg border border-border bg-background px-2 py-2 text-xs" />
                                            <input name="account_holder_name" required maxLength="150" defaultValue={account.account_holder_name} aria-label="Nama pemilik" className="rounded-lg border border-border bg-background px-2 py-2 text-xs" />
                                            <label className="flex items-center gap-2 text-xs sm:col-span-2"><input type="checkbox" name="is_primary" value="1" defaultChecked={account.is_primary} /> Rekening utama</label>
                                            <button className="rounded-full border border-border px-3 py-1.5 text-xs">Simpan perubahan</button>
                                        </form>
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {!account.is_primary ? <form method="post" action={`/seller/bank-accounts/${account.id}/primary`}><input type="hidden" name="_token" value={token()} /><button className="rounded-full border border-border px-3 py-1.5 text-xs">Jadikan utama</button></form> : null}
                                            <form method="post" action={`/seller/bank-accounts/${account.id}`}><input type="hidden" name="_token" value={token()} /><input type="hidden" name="_method" value="DELETE" /><button className="rounded-full border border-border px-3 py-1.5 text-xs">Hapus</button></form>
                                        </div>
                                    </article>)}
                                    {!bankAccounts.length ? <p className="text-sm text-muted-foreground">Belum ada rekening.</p> : null}
                                </div>
                            </div>
                        </div>

                        <div className="space-y-6">
                            <div className="rounded-3xl border border-border bg-card p-5">
                                <h2 className="text-lg font-semibold">Riwayat payout</h2>
                                <form method="get" className="mt-4"><label className="text-xs text-muted-foreground">Status payout <select name="payout_status" defaultValue={filters.payout_status ?? ''} className="ml-2 rounded-lg border border-border bg-background px-2 py-1.5"><option value="">Semua status</option>{['pending', 'processing', 'completed', 'failed', 'rejected', 'cancelled'].map((status) => <option key={status} value={status}>{status}</option>)}</select></label><button className="ml-2 rounded-lg border border-border px-3 py-1.5 text-xs">Filter</button></form>
                                <div className="mt-4 divide-y divide-border">
                                    {payouts.map((payout) => <div key={payout.id} className="flex flex-wrap items-center gap-3 py-3 text-sm"><div className="min-w-48 flex-1"><p className="font-medium">{payout.reference_id}</p><p className="text-xs text-muted-foreground">{new Date(payout.created_at).toLocaleString('id-ID')}</p></div><span className="capitalize">{payout.status}{payout.is_simulated ? ' · simulasi' : ''}</span><span>{rupiah(payout.amount)}</span>{payout.status === 'pending' ? <form method="post" action={`/seller/wallet/payouts/${payout.id}/cancel`}><input type="hidden" name="_token" value={token()} /><button className="text-xs text-destructive">Batalkan</button></form> : null}</div>)}
                                    {!payouts.length ? <p className="py-4 text-sm text-muted-foreground">Belum ada pengajuan.</p> : null}
                                </div>
                            </div>

                            <div className="rounded-3xl border border-border bg-card p-5">
                                <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold">Ledger dompet</h2><form method="get" className="flex flex-wrap gap-2">
                                    <select name="type" defaultValue={filters.type ?? ''} className="rounded-lg border border-border bg-background px-2 py-1.5 text-xs"><option value="">Semua jenis</option><option value="earning_pending">Pendapatan</option><option value="order_released">Saldo tersedia</option><option value="payout_reserved">Payout ditahan</option><option value="payout_return">Pengembalian</option><option value="payout_completed">Payout berhasil</option></select>
                                    <input type="date" name="start_date" defaultValue={filters.start_date ?? ''} className="rounded-lg border border-border bg-background px-2 py-1.5 text-xs" />
                                    <input type="date" name="end_date" defaultValue={filters.end_date ?? ''} className="rounded-lg border border-border bg-background px-2 py-1.5 text-xs" />
                                    <button className="rounded-lg border border-border px-3 py-1.5 text-xs">Filter</button>
                                </form></div>
                                <div className="mt-4 overflow-x-auto"><table className="w-full min-w-[680px] text-left text-sm"><thead className="text-xs text-muted-foreground"><tr><th className="py-2">Tanggal</th><th>Rincian</th><th>Referensi</th><th>Jenis saldo</th><th className="text-right">Perubahan</th></tr></thead><tbody>{rows.map((row) => <tr key={row.id} className="border-t border-border"><td className="py-3">{new Date(row.created_at).toLocaleDateString('id-ID')}</td><td>{row.description}{row.order_number ? <span className="block text-xs text-muted-foreground">Order {row.order_number}</span> : null}</td><td className="font-mono text-xs">{row.reference_id}</td><td className="capitalize">{row.balance_type}</td><td className={`text-right font-medium ${row.amount < 0 ? 'text-destructive' : 'text-primary'}`}>{rupiah(row.amount)}</td></tr>)}</tbody></table>{!rows.length ? <p className="py-5 text-sm text-muted-foreground">Belum ada transaksi wallet.</p> : null}</div>
                                <nav aria-label="Halaman ledger" className="mt-4 flex flex-wrap gap-2">{(transactions.links ?? []).map((link, index) => link.url ? <Link key={`${link.label}-${index}`} href={link.url} preserveScroll className={`rounded-lg border px-3 py-1.5 text-xs ${link.active ? 'border-primary bg-primary/10 text-primary' : 'border-border text-muted-foreground'}`}>{link.label.replace('&laquo; Previous', 'Sebelumnya').replace('Next &raquo;', 'Berikutnya')}</Link> : null)}</nav>
                            </div>

                            <div className="rounded-3xl border border-border bg-card p-5"><h2 className="text-lg font-semibold">Komisi per pesanan</h2><div className="mt-4 space-y-3">{commissionDetails.map((item) => <div key={item.id} className="rounded-xl border border-border p-3 text-sm"><div className="flex justify-between gap-3"><span>{item.order_number}</span><span>{item.product_name}</span></div><div className="mt-2 grid grid-cols-2 gap-2 text-xs text-muted-foreground sm:grid-cols-4"><span>Dasar {rupiah(item.base)}</span><span>Tarif {item.rate}%</span><span>Komisi {rupiah(item.fee)}</span><span>Bersih {rupiah(item.net)}</span></div></div>)}</div></div>
                        </div>
                    </section>
                    <Link href="/seller/dashboard" className="inline-flex text-sm text-primary">Kembali ke dashboard</Link>
                </div>
            </div>
        </main>
    );
}
