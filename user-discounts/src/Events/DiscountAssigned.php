<?php

namespace Acme\UserDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use App\Models\User; // Will be replaced by interface or generic in real app
use Acme\UserDiscounts\Models\Discount;

class DiscountAssigned
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public $user,
        public Discount $discount,
        public ?int $uses = null
    ) {}
}