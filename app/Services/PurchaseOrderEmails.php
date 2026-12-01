<?php

namespace App\Services;

use App\Mail\ConfirmedPurchaseOrder;
use App\Models\BusinessEvent;
use App\Models\CompanyEmailSetting;
use App\Models\PurchaseOrderEmail;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Webkul\Purchase\Models\Order;

class PurchaseOrderEmails
{
    public function configured(?int $companyId = null): bool
    {
        if ($companyId && ($configured = app(CompanyEmailSettings::class)->configured($companyId)) !== null) {
            return $configured;
        }

        return ! in_array(config('mail.default'), ['log', 'array'], true)
            && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)
            && ! str_ends_with(config('mail.from.address'), '@example.com');
    }

    public function confirmed(Order $order): void
    {
        if (! in_array($order->state->value, ['purchase', 'done'], true)) {
            return;
        }
        $delivery = PurchaseOrderEmail::firstOrCreate(['order_id' => $order->id]);
        if (! $delivery->wasRecentlyCreated) {
            return;
        }
        try {
            $user = Auth::user() ?? $order->creator;
            $document = app(NativeFinance::class)->detail($user, 'purchase-orders', $order);
            $event = BusinessEvent::where('kind', 'finance-purchase-orders')->where('record_id', $order->id)->where('company_id', $order->company_id)->latest('id')->first();
            $branding = $event?->changes['document'] ?? app(FinanceDocuments::class)->snapshot($order->company);
            $order->loadMissing('lines.product');
            $pdf = Pdf::loadView('finance.document', ['document' => $document, 'branding' => $branding, 'partner' => $order->partner, 'row' => $order, 'pdf' => true])->setPaper('a4')->setOption('isRemoteEnabled', false)->output();
            $delivery->update(['recipient' => $order->partner?->email, 'snapshot' => ['reference' => $order->name, 'company' => $branding['display_name'], 'supplier' => $order->partner?->name], 'pdf' => base64_encode($pdf)]);
            $this->send($delivery);
        } catch (Throwable $error) {
            $delivery->update(['status' => 'failed']);
            Log::warning('Confirmed PO email could not be prepared', ['order_id' => $order->id, 'exception' => $error::class]);
        }
    }

    public function send(PurchaseOrderEmail $delivery): void
    {
        if (in_array($delivery->status, ['sent', 'sending'], true)) {
            return;
        }
        if (! filter_var($delivery->recipient, FILTER_VALIDATE_EMAIL)) {
            $delivery->update(['status' => 'missing_recipient']);

            return;
        }
        if (! $this->configured((int) Order::findOrFail($delivery->order_id)->company_id)) {
            $companySetting = CompanyEmailSetting::where('company_id', Order::findOrFail($delivery->order_id)->company_id)->first();
            $delivery->update(['status' => $companySetting && ! $companySetting->enabled ? 'disabled' : 'not_configured']);

            return;
        }
        if (! $delivery->pdf || ! $delivery->snapshot) {
            $delivery->update(['status' => 'failed']);

            return;
        }
        $claimed = PurchaseOrderEmail::whereKey($delivery->id)->whereNotIn('status', ['sent', 'sending'])->update(['status' => 'sending']);
        if (! $claimed) {
            return;
        }
        try {
            $delivery->increment('attempts');
            $mailer = app(CompanyEmailSettings::class)->mailer((int) Order::findOrFail($delivery->order_id)->company_id);
            ($mailer ? $mailer->to($delivery->recipient) : Mail::to($delivery->recipient))->send(new ConfirmedPurchaseOrder($delivery->snapshot, base64_decode($delivery->pdf, true)));
            $delivery->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $error) {
            $delivery->update(['status' => 'failed']);
            Log::warning('Confirmed PO email delivery not acknowledged', ['order_id' => $delivery->order_id, 'exception' => $error::class]);
        }
    }

    public function status(int $orderId): ?array
    {
        $delivery = PurchaseOrderEmail::where('order_id', $orderId)->first();

        return $delivery ? ['status' => $delivery->status, 'recipient' => $delivery->recipient, 'sent_at' => $delivery->sent_at?->toIso8601String()] : null;
    }
}
