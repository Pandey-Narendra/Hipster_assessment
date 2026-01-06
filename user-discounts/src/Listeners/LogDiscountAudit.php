<?php

namespace Acme\UserDiscounts\Listeners;

use Acme\UserDiscounts\Events\DiscountAssigned;
use Acme\UserDiscounts\Events\DiscountRevoked;
use Acme\UserDiscounts\Events\DiscountApplied;
use Acme\UserDiscounts\Models\DiscountAudit;

class LogDiscountAudit
{
    public function handle($event)
    {
        $action = match (true) {
            $event instanceof DiscountAssigned => 'assigned',
            $event instanceof DiscountRevoked => 'revoked',
            $event instanceof DiscountApplied => 'applied',
            default => 'unknown',
        };

        $data = [
            'user_id' => $event->user->id,
            'action' => $action,
        ];

        if ($event instanceof DiscountAssigned) {
            $data['discount_id'] = $event->discount->id;
            $data['uses_granted'] = $event->uses;
        } elseif ($event instanceof DiscountRevoked) {
            $data['discount_id'] = $event->discount->id;
        } elseif ($event instanceof DiscountApplied) {
            $data['original_amount'] = $event->originalAmount;
            $data['final_amount'] = $event->finalAmount;
            $data['discount_details'] = json_encode($event->appliedDiscounts);
        }

        DiscountAudit::create($data);
    }
}