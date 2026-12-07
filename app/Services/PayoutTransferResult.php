<?php

namespace App\Services;

final readonly class PayoutTransferResult
{
    public function __construct(
        public string $status,
        public ?string $providerReference = null,
        public ?string $failureReason = null,
        public ?string $message = null,
    ) {}
}
