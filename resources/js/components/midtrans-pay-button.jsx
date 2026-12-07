import { useState } from 'react';

export default function MidtransPayButton({ orderId }) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const pay = async () => {
        if (loading) return;
        setLoading(true);
        setError('');

        try {
            const response = await fetch(`/orders/${orderId}/payment/token`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
            });
            const config = await response.json();
            if (!response.ok) throw new Error(config.message ?? config.errors?.payment?.[0] ?? 'Pembayaran belum dapat dimulai.');

            if (!window.snap) {
                await new Promise((resolve, reject) => {
                    const script = document.createElement('script');
                    script.src = config.snap_url;
                    script.setAttribute('data-client-key', config.client_key);
                    script.onload = resolve;
                    script.onerror = () => reject(new Error('Gagal memuat halaman pembayaran Midtrans.'));
                    document.body.appendChild(script);
                });
            }

            window.snap.pay(config.token, {
                onSuccess: () => window.location.reload(),
                onPending: () => window.location.reload(),
                onError: () => setError('Pembayaran gagal. Silakan coba lagi atau pilih metode lain.'),
            });
        } catch (exception) {
            setError(exception.message || 'Terjadi kesalahan saat memulai pembayaran.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div>
            <button type="button" onClick={pay} disabled={loading} className="inline-flex items-center justify-center rounded-full bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:bg-primary/90 disabled:opacity-60">
                {loading ? 'Menyiapkan pembayaran…' : 'Bayar dengan Midtrans'}
            </button>
            {error ? <p role="alert" className="mt-2 text-xs text-destructive">{error}</p> : null}
        </div>
    );
}
