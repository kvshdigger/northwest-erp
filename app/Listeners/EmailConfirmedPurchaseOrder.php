<?php

namespace App\Listeners;

use App\Services\PurchaseOrderEmails;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Webkul\Purchase\Events\OrderConfirmed;

class EmailConfirmedPurchaseOrder implements ShouldHandleEventsAfterCommit
{
    public function handle(OrderConfirmed $event): void
    {
        app(PurchaseOrderEmails::class)->confirmed($event->order);
    }
}
