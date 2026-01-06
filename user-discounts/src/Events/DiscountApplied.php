<?php

namespace Acme\UserDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DiscountApplied
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public $user,
        public array $appliedDiscounts, // [{discount, amount_reduced}]
        public float $originalAmount,
        public float $finalAmount
    ) {}
}