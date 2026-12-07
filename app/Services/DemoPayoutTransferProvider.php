<?php

namespace App\Services;

use App\Models\PayoutRequest;
use LogicException;

class DemoPayoutTransferProvider implements PayoutTransferProvider
{
    public function isConfigured(): bool
    {
        return (bool) config('services.payout.demo_enabled', false)
            && app()->environment(['local', 'testing']);
    }

    public function initiate(PayoutRequest $payout): PayoutTransferResult
    {
        if (! $this->isConfigured()) {
            throw new LogicException('Demo payout is only available when enabled in local or testing environments.');
        }

        return new PayoutTransferResult(
            status: 'completed',
            providerReference: 'DEMO-'.$payout->reference_id,
            message: 'Simulasi payout berhasil; tidak ada dana yang ditransfer.',
        );
    }
}
