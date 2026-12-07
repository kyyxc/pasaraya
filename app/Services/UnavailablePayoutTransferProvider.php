<?php

namespace App\Services;

use App\Models\PayoutRequest;
use LogicException;

class UnavailablePayoutTransferProvider implements PayoutTransferProvider
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function initiate(PayoutRequest $payout): PayoutTransferResult
    {
        throw new LogicException('Payout provider is not configured.');
    }
}
