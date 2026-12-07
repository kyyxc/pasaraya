# Seller wallet, commission, and payout flow

## Money flow

1. Checkout calculates line totals in whole rupiah and snapshots the applicable commission basis points, discounted commission base, platform fee, and seller net amount on each order item. Product discounts are allocated proportionally across that order's lines; delivery is excluded from seller earnings.
2. Midtrans Snap collects the buyer payment for each store order. Only a signature-verified notification can mark the payment paid. In the same database transaction, the seller net amount is credited to the pending ledger and the order becomes confirmed. Repeated notifications are protected by payment event keys and ledger reference IDs.
3. An admin can complete an order only after payment. Completion moves its net earnings from pending to available with paired ledger entries. The release reference is unique per order.
4. A seller can request a withdrawal only to a verified bank account. The amount plus configured fee is deducted from available balance under a wallet row lock and recorded as a negative ledger entry. A seller can cancel while the payout is pending; an admin can reject it. Both actions return the held amount with a separate ledger entry.
5. In `local` and `testing`, the demo provider can complete a payout simulation and update the ledger without sending money. Real payout completion must come from a configured transfer provider.

## Data model

- `seller_bank_accounts`: encrypted account numbers, primary account, and explicit verification status.
- `seller_wallets`: locked balance projection; `seller_wallet_transactions` is the audit ledger and source for displayed balances.
- `order_items`: immutable commission rate/base/fee/net snapshot per line. `payments` keeps the aggregate snapshot for reconciliation.
- `platform_commissions`: time-effective global, seller, and category rates in basis points. Category overrides take priority over seller overrides, then the global setting. Existing paid payments are backfilled to the ledger from their recorded seller amount.
- The default global commission is 3% of the discounted product subtotal; delivery is excluded. Seller and category overrides remain in effect, and existing transaction snapshots are unchanged.
- `payout_requests` and `payout_logs`: encrypted bank details snapshot, unique payout reference, status history, provider reference, transfer time, and failure details.

Ledger amounts are signed integer rupiah. Positive values credit the named balance; negative values debit it. Payout fees are configurable and default to zero.

## Environment and setup

Set these values in `.env`:

```env
MIDTRANS_SERVER_KEY=SB-Mid-server-...
MIDTRANS_CLIENT_KEY=SB-Mid-client-...
MIDTRANS_SIGNATURE_KEY=...
MIDTRANS_IS_PRODUCTION=false
PAYOUT_PROVIDER_CLASS=
PAYOUT_FEE_RUPIAH=0
```

Use Sandbox keys and keep all secrets private. The Server Key authorizes Snap API requests; the Signature Secret Key verifies notification signatures. For legacy accounts where both keys still match, `MIDTRANS_SIGNATURE_KEY` may fall back to `MIDTRANS_SERVER_KEY`. Ensure Laravel `APP_KEY` is set because bank account values are encrypted at rest. Set the Midtrans Payment Notification URL to `https://<public-app-host>/midtrans/notification`; local development needs a public HTTPS tunnel because Midtrans cannot reach `localhost`. Run `php artisan migrate`, then `php artisan serve` and `npm run dev`. The checkout popup uses Snap.js and the Client Key.

## Payout provider status

`DemoPayoutTransferProvider` is enabled by default in `local` and `testing` (`PAYOUT_DEMO_ENABLED=true`). It marks pending payouts completed with a `DEMO-` reference and updates the wallet ledger, but does not contact a bank or move money. The UI labels these results as simulations. It is unavailable in production, even if the demo flag is enabled. Set `PAYOUT_DEMO_ENABLED=false` to disable it.

No real bank disbursement provider is included. To activate real transfers, implement `App\Services\PayoutTransferProvider` and configure its class in `PAYOUT_PROVIDER_CLASS`; the adapter must use the payout `reference_id` as its idempotency key and report completed only after confirmation from the provider. Until then, admins may reject a pending request (which returns the held balance), or use the local/testing simulation for presentation.

Bank account verification is also a manual admin review. It is not a bank-side ownership check. Older payout requests are encrypted and carried into the new ledger; older `paid`/`completed` statuses are downgraded to `processing` for provider reconciliation rather than trusted as completed. Verify those records against bank statements before enabling a real provider.

## Commission changes

Admins can set a global rate and effective seller/category overrides at `/admin/settings`. Changes apply to orders checked out afterward; the stored item snapshots preserve the rate and fee for older orders.
