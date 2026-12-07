<?php

namespace App\Services;

use App\Models\PayoutRequest;

interface PayoutTransferProvider
{
    public function isConfigured(): bool;

    public function initiate(PayoutRequest $payout): PayoutTransferResult;
}
