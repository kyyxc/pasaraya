import { Link, router, useForm, usePage } from '@inertiajs/react';
import { MapPin, Pencil, Plus, Star, Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import MarketplaceNavigation from '../../components/marketplace-navigation';
import ProfileMenu from '../../components/profile-menu';

const emptyAddress = { label: '', recipient_name: '', phone: '', address_line: '', district: '', city: '', province: '', postal_code: '', is_default: false };

export default function Addresses({ auth, addresses = [] }) {
    const [editingAddress, setEditingAddress] = useState(null);
    const { props } = usePage();
    const form = useForm(emptyAddress);

    useEffect(() => {
        if (editingAddress) {
            form.setData(Object.fromEntries(Object.keys(emptyAddress).map((key) => [key, key === 'is_default' ? Boolean(editingAddress[key]) : editingAddress[key] ?? ''])));
        } else {
            form.setData(emptyAddress);
        }
    }, [editingAddress]);

    const submit = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => { setEditingAddress(null); form.reset(); } };
        if (editingAddress) form.put(`/addresses/${editingAddress.id}`, options);
        else form.post('/addresses', options);
    };

    const cancelEdit = () => { setEditingAddress(null); form.reset(); form.clearErrors(); };

    return (
        <main className="min-h-screen bg-background text-foreground">
            <header className="border-b border-border bg-background/80 backdrop-blur-sm"><div className="mx-auto flex page-container items-center justify-between gap-4 page-gutter py-3"><Link href="/" className="flex items-center gap-3"><img src="/images/logo.png" alt="Pasaraya" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" /><span className="text-sm font-semibold">Alamat saya</span></Link><MarketplaceNavigation /><ProfileMenu user={auth?.user} /></div></header>
            <section className="mx-auto page-container page-gutter py-8 sm:py-10">
                <header className="flex flex-col gap-4 rounded-[28px] border border-border bg-card p-5 shadow-sm sm:flex-row sm:items-end sm:justify-between sm:p-7"><div><p className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Pengiriman</p><h1 className="mt-2 text-3xl font-semibold tracking-tight">Buku alamat</h1><p className="mt-2 text-sm text-muted-foreground">Simpan alamat pengiriman dan pilih alamat utama untuk checkout.</p></div><button type="button" onClick={() => { setEditingAddress(null); form.reset(); }} className="inline-flex items-center justify-center gap-2 rounded-full bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground"><Plus className="size-4" />Tambah alamat</button></header>
                {props.flash?.success ? <p role="status" className="mt-5 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-primary">{props.flash.success}</p> : null}
                <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(320px,0.8fr)]">
                    <div className="space-y-4">
                        {addresses.length ? addresses.map((address) => <article key={address.id} className={`rounded-[26px] border bg-card p-5 shadow-sm ${address.is_default ? 'border-primary/40' : 'border-border'}`}><div className="flex flex-wrap items-start justify-between gap-3"><div className="flex items-start gap-3"><span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary"><MapPin className="size-5" /></span><div><div className="flex flex-wrap items-center gap-2"><h2 className="font-semibold">{address.label || 'Alamat pengiriman'}</h2>{address.is_default ? <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">Utama</span> : null}</div><p className="mt-1 text-sm font-medium">{address.recipient_name} · {address.phone}</p><p className="mt-2 text-sm leading-6 text-muted-foreground">{[address.address_line, address.district, address.city, address.province, address.postal_code].filter(Boolean).join(', ')}</p></div></div><div className="flex gap-2"><button type="button" aria-label="Ubah alamat" onClick={() => setEditingAddress(address)} className="inline-flex size-9 items-center justify-center rounded-full border border-border hover:text-primary"><Pencil className="size-4" /></button><button type="button" aria-label="Hapus alamat" onClick={() => { if (window.confirm('Hapus alamat ini?')) router.delete(`/addresses/${address.id}`); }} className="inline-flex size-9 items-center justify-center rounded-full border border-border hover:text-destructive"><Trash2 className="size-4" /></button></div></div>{!address.is_default ? <button type="button" onClick={() => router.post(`/addresses/${address.id}/default`)} className="mt-4 inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline"><Star className="size-4" />Jadikan alamat utama</button> : null}</article>) : <div className="rounded-[26px] border border-dashed border-border bg-card px-6 py-12 text-center"><MapPin className="mx-auto size-9 text-muted-foreground/60" /><p className="mt-4 font-semibold">Belum ada alamat tersimpan</p><p className="mt-1 text-sm text-muted-foreground">Tambahkan alamat agar checkout berikutnya lebih cepat.</p></div>}
                    </div>
                    <form onSubmit={submit} className="h-fit rounded-[26px] border border-border bg-card p-5 shadow-sm sm:p-6">
                        <div className="flex items-center justify-between gap-3"><h2 className="text-lg font-semibold">{editingAddress ? 'Ubah alamat' : 'Alamat baru'}</h2>{editingAddress ? <button type="button" onClick={cancelEdit} aria-label="Batal mengubah alamat" className="rounded-full p-2 text-muted-foreground hover:bg-muted"><X className="size-4" /></button> : null}</div>
                        <div className="mt-5 grid gap-4 sm:grid-cols-2">
                            {[
                                ['label', 'Label', false], ['recipient_name', 'Nama penerima', true], ['phone', 'Nomor telepon', true], ['address_line', 'Alamat lengkap', true], ['district', 'Kecamatan / distrik', false], ['city', 'Kota / kabupaten', true], ['province', 'Provinsi', true], ['postal_code', 'Kode pos', false],
                            ].map(([name, label, required]) => <label key={name} className={`text-sm font-medium ${name === 'address_line' ? 'sm:col-span-2' : ''}`}>{label}<input name={name} required={required} value={form.data[name] ?? ''} onChange={(event) => form.setData(name, event.target.value)} className="mt-1.5 w-full rounded-xl border border-border bg-background px-3 py-2.5 font-normal" />{form.errors[name] ? <span className="mt-1 block text-xs text-destructive">{form.errors[name]}</span> : null}</label>)}
                        </div>
                        <label className="mt-4 flex items-center gap-2 text-sm"><input type="checkbox" checked={Boolean(form.data.is_default)} onChange={(event) => form.setData('is_default', event.target.checked)} className="size-4 accent-primary" />Jadikan alamat utama</label>
                        <button type="submit" disabled={form.processing} className="mt-5 w-full rounded-full bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60">{form.processing ? 'Menyimpan…' : editingAddress ? 'Simpan perubahan' : 'Simpan alamat'}</button>
                    </form>
                </div>
            </section>
        </main>
    );
}
