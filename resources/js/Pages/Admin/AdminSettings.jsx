import { router } from '@inertiajs/react';
import { useState } from 'react';
import { LogOut, ShieldCheck, Store, Wrench } from 'lucide-react';
import AdminSidebar from '../../components/admin-sidebar';

export default function AdminSettings({ marketplace = {}, sections = [], security = [], errors = {}, flash = {}, commissionOverrides = [], commissionSellers = [], commissionCategories = [] }) {
    const [commissionRate, setCommissionRate] = useState(marketplace.commission_rate ?? 3);
    const [scopeType, setScopeType] = useState('seller');
    const handleLogout = () => {
        router.post('/logout');
    };

    return (
        <main className="min-h-screen bg-background text-foreground">
            <AdminSidebar currentPath="/admin/settings" />

            <div className="lg:pl-72">
                <div className="mx-auto page-container-compact space-y-6 page-gutter py-6">
                    <header className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                        <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p className="text-sm font-medium uppercase tracking-[0.22em] text-primary">System</p>
                                <h1 className="mt-2 text-3xl font-semibold tracking-tight">Pengaturan Sistem</h1>
                            </div>
                            <div className="flex items-center gap-3">
                                <button
                                    type="button"
                                    onClick={handleLogout}
                                    className="inline-flex items-center gap-2 rounded-full border border-red-200 bg-red-50 px-4 py-2 text-sm font-medium text-red-600 transition hover:bg-red-100"
                                >
                                    <LogOut className="size-4" />
                                    Keluar
                                </button>
                            </div>
                        </div>
                    </header>

                    <section className="grid gap-4 md:grid-cols-3">
                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <div className="flex items-center justify-between">
                                <p className="text-sm text-muted-foreground">Marketplace</p>
                                <Store className="size-5 text-primary" />
                            </div>
                            <p className="mt-4 text-2xl font-semibold">{marketplace.name ?? '-'}</p>
                            <p className="mt-2 text-sm text-muted-foreground">{marketplace.email ?? '-'}</p>
                        </div>

                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <div className="flex items-center justify-between">
                                <p className="text-sm text-muted-foreground">Komisi</p>
                                <Wrench className="size-5 text-primary" />
                            </div>
                            <p className="mt-4 text-2xl font-semibold">{marketplace.commission ?? '-'}</p>
                            <p className="mt-2 text-sm text-muted-foreground">Persentase marketplace fee</p>
                        </div>

                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <div className="flex items-center justify-between">
                                <p className="text-sm text-muted-foreground">Keamanan</p>
                                <ShieldCheck className="size-5 text-primary" />
                            </div>
                            <p className="mt-4 text-2xl font-semibold">{security.length}</p>
                            <p className="mt-2 text-sm text-muted-foreground">Rule keamanan aktif</p>
                        </div>
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[1.4fr_0.6fr]">
                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <h2 className="text-xl font-semibold">Konfigurasi umum</h2>
                            <div className="mt-5 space-y-3">
                                {sections.map((item) => (
                                    <div key={item.title} className="flex items-center justify-between gap-3 rounded-2xl border border-border bg-background/70 p-3">
                                        <div>
                                            <p className="text-sm font-medium text-foreground">{item.title}</p>
                                            <p className="mt-1 text-sm text-muted-foreground">{item.value}</p>
                                        </div>
                                        <span className="rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                            {item.status}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                            <h2 className="text-xl font-semibold">Keamanan akun</h2>
                            <div className="mt-5 space-y-3">
                                {security.map((item) => (
                                    <div key={item.label} className="rounded-2xl border border-border bg-background/70 p-3">
                                        <p className="text-sm text-muted-foreground">{item.label}</p>
                                        <p className="mt-2 text-base font-medium text-foreground">{item.value}</p>
                                    </div>
                                ))}
                            </div>
                            <button
                                type="button"
                                onClick={handleLogout}
                                className="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-full border border-red-200 bg-red-50 px-4 py-2.5 text-sm font-medium text-red-600 transition hover:bg-red-100"
                            >
                                <LogOut className="size-4" />
                                Keluar dari admin
                            </button>
                        </div>
                    </section>

                    <section className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                        <h2 className="text-xl font-semibold">Komisi marketplace</h2>
                        <p className="mt-1 text-sm text-muted-foreground">Tarif berlaku untuk checkout baru. Setiap item menyimpan snapshot tarif dan nominal komisi, jadi transaksi lama tidak berubah.</p>
                        {flash.success ? <p className="mt-3 text-sm text-primary">{flash.success}</p> : null}
                        <form onSubmit={(event) => { event.preventDefault(); router.put('/admin/commission-rate', { commission_rate: commissionRate }); }} className="mt-4 flex flex-wrap items-end gap-3">
                            <label className="grid gap-1 text-sm">Persentase komisi global
                                <input type="number" min="0" max="100" step="0.01" value={commissionRate} onChange={(event) => setCommissionRate(event.target.value)} className="w-48 rounded-xl border border-border bg-background px-3 py-2.5" />
                            </label>
                            <button className="rounded-full bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground">Simpan tarif</button>
                        </form>
                        {errors.commission_rate ? <p className="mt-2 text-xs text-destructive">{errors.commission_rate}</p> : null}
                        <h3 className="mt-7 text-base font-semibold">Komisi khusus seller atau kategori</h3>
                        <p className="mt-1 text-sm text-muted-foreground">Aturan kategori mengungguli seller, lalu tarif global menjadi fallback.</p>
                        <form onSubmit={(event) => { event.preventDefault(); const data = new FormData(event.currentTarget); router.put('/admin/commission-rules', { scope_type: scopeType, scope_id: data.get('scope_id'), commission_rate: data.get('commission_rate') }); }} className="mt-4 flex flex-wrap items-end gap-3">
                            <label className="grid gap-1 text-sm">Lingkup<select value={scopeType} onChange={(event) => setScopeType(event.target.value)} className="rounded-xl border border-border bg-background px-3 py-2.5"><option value="seller">Seller</option><option value="category">Kategori</option></select></label>
                            <label className="grid min-w-56 gap-1 text-sm">{scopeType === 'seller' ? 'Seller' : 'Kategori'}<select name="scope_id" required defaultValue="" className="rounded-xl border border-border bg-background px-3 py-2.5"><option value="" disabled>Pilih {scopeType === 'seller' ? 'seller' : 'kategori'}</option>{(scopeType === 'seller' ? commissionSellers : commissionCategories).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                            <label className="grid gap-1 text-sm">Tarif (%)<input name="commission_rate" type="number" min="0" max="100" step="0.01" required className="w-32 rounded-xl border border-border bg-background px-3 py-2.5" /></label>
                            <button className="rounded-full border border-border px-4 py-2.5 text-sm">Simpan override</button>
                        </form>
                        {errors.scope_id ? <p className="mt-2 text-xs text-destructive">{errors.scope_id}</p> : null}
                        <div className="mt-5 overflow-x-auto"><table className="w-full min-w-[500px] text-left text-sm"><thead className="text-xs text-muted-foreground"><tr><th className="py-2">Lingkup</th><th>Seller/kategori</th><th>Tarif</th><th>Berlaku sejak</th></tr></thead><tbody>{commissionOverrides.map((rule) => <tr key={rule.id} className="border-t border-border"><td className="py-2 capitalize">{rule.scope_type}</td><td>{rule.name}</td><td>{rule.rate}%</td><td>{rule.effective_from}</td></tr>)}</tbody></table>{!commissionOverrides.length ? <p className="py-3 text-sm text-muted-foreground">Belum ada override khusus.</p> : null}</div>
                    </section>

                    <section className="rounded-[28px] border border-border bg-card p-5 shadow-sm">
                        <h2 className="text-xl font-semibold">Ringkasan pengaturan</h2>
                        <div className="mt-5 grid gap-4 md:grid-cols-4">
                            <div className="rounded-2xl border border-border bg-background/70 p-4">
                                <p className="text-sm text-muted-foreground">Nama marketplace</p>
                                <p className="mt-2 text-lg font-semibold">{marketplace.name ?? '-'}</p>
                            </div>
                            <div className="rounded-2xl border border-border bg-background/70 p-4">
                                <p className="text-sm text-muted-foreground">Komisi</p>
                                <p className="mt-2 text-lg font-semibold">{marketplace.commission ?? '-'}</p>
                            </div>
                            <div className="rounded-2xl border border-border bg-background/70 p-4">
                                <p className="text-sm text-muted-foreground">Pajak</p>
                                <p className="mt-2 text-lg font-semibold">{marketplace.tax ?? '-'}</p>
                            </div>
                            <div className="rounded-2xl border border-border bg-background/70 p-4">
                                <p className="text-sm text-muted-foreground">Currency</p>
                                <p className="mt-2 text-lg font-semibold">{marketplace.currency ?? '-'}</p>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </main>
    );
}
