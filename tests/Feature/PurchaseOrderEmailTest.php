<?php

use App\Mail\ConfirmedPurchaseOrder;
use App\Models\PurchaseOrderEmail;
use App\Services\PurchaseOrderEmails;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\MailFake;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Product;
use Webkul\Purchase\Models\PurchaseOrder;
use Webkul\Support\Models\Company;

require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/SecurityHelper.php';
require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php';

beforeEach(function (): void {
    foreach (['projects', 'products', 'accounting', 'purchases'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);
    }
    config(['project-progress.enabled' => true]);
    $permissions = ['v2_finance_configure'];
    foreach (['purchase_purchase::order', 'accounting_invoice', 'accounting_bill', 'accounting_payment', 'product_product'] as $resource) {
        foreach (['view_any', 'view', 'create', 'update'] as $action) {
            $permissions[] = $action.'_'.$resource;
        }
    }
    $this->user = SecurityHelper::authenticateWithPermissions($permissions)->refresh();
    $this->company = $this->user->defaultCompany;
    $this->partner = Partner::factory()->create(['company_id' => $this->company->id]);
    $this->item = Product::factory()->create(['company_id' => $this->company->id, 'type' => 'service', 'enable_purchase' => true, 'enable_sales' => true]);
    $this->base = '/admin/v2/project-progress/api/finance/';
    $this->values = ['company_id' => $this->company->id, 'partner_id' => $this->partner->id, 'currency_id' => $this->company->currency_id, 'date' => '2026-11-04', 'due_date' => '2026-11-30', 'reference' => 'Vendor quote', 'terms' => 'Test terms', 'lines' => [['item_id' => $this->item->id, 'description' => 'Site service', 'quantity' => '2.00', 'unit_price' => '125.50', 'discount' => '10.00', 'tax_ids' => []]]];
});

it('emails a confirmed PO PDF once after commit and retains its confirmation snapshot', function (): void {
    Mail::fake();
    config(['mail.default' => 'smtp', 'mail.from.address' => 'orders@example.test']);
    $this->partner->update(['email' => 'supplier@example.test']);
    $draft = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    Mail::assertNotSent(ConfirmedPurchaseOrder::class);
    $confirmed = $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/confirm', ['revision' => $draft['revision']])->assertOk()->json();
    Mail::assertSent(ConfirmedPurchaseOrder::class, fn ($mail) => $mail->hasTo('supplier@example.test') && str_starts_with($mail->pdf, '%PDF') && $mail->document['reference'] === $draft['name']);
    $delivery = PurchaseOrderEmail::where('order_id', $draft['id'])->firstOrFail();
    expect($delivery->status)->toBe('sent')->and($delivery->attempts)->toBe(1);
    app(PurchaseOrderEmails::class)->confirmed(PurchaseOrder::findOrFail($draft['id']));
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/email/retry', ['revision' => $confirmed['revision']])->assertOk();
    Mail::assertSent(ConfirmedPurchaseOrder::class, 1);
    expect($delivery->getRawOriginal('pdf'))->not->toContain('%PDF');
});

it('keeps confirmed POs when email setup is missing and permits a controlled retry', function (): void {
    Mail::fake();
    config(['mail.default' => 'log']);
    $this->partner->update(['email' => 'supplier@example.test']);
    $draft = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $confirmed = $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/confirm', ['revision' => $draft['revision']])->assertOk()->assertJsonPath('state', 'purchase')->json();
    $this->getJson($this->base.'purchase-orders/'.$draft['id'])->assertOk()->assertJsonPath('email_delivery.status', 'not_configured');
    Mail::assertNotSent(ConfirmedPurchaseOrder::class);
    config(['mail.default' => 'smtp', 'mail.from.address' => 'orders@example.test']);
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/email/retry', ['revision' => str_repeat('0', 64)])->assertConflict();
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/email/retry', ['revision' => $confirmed['revision']])->assertOk()->assertJsonPath('email_delivery.status', 'sent');
    Mail::assertSent(ConfirmedPurchaseOrder::class, 1);
});

it('does not email draft POs or POs without a supplier email', function (): void {
    Mail::fake();
    config(['mail.default' => 'smtp', 'mail.from.address' => 'orders@example.test']);
    $this->partner->update(['email' => null]);
    $draft = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/email/retry', ['revision' => $draft['revision']])->assertUnprocessable();
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/confirm', ['revision' => $draft['revision']])->assertOk();
    $this->getJson($this->base.'purchase-orders/'.$draft['id'])->assertOk()->assertJsonPath('email_delivery.status', 'missing_recipient');
    Mail::assertNotSent(ConfirmedPurchaseOrder::class);
});

it('retains confirmation when the mail transport fails and hides delivery from other companies', function (): void {
    config(['mail.default' => 'smtp', 'mail.from.address' => 'orders@example.test']);
    Mail::swap(new class(app('mail.manager')) extends MailFake
    {
        public function send($view, array $data = [], $callback = null)
        {
            if ($view instanceof ConfirmedPurchaseOrder) {
                throw new RuntimeException('Transport unavailable');
            }
            parent::send($view, $data, $callback);
        }
    });
    $this->partner->update(['email' => 'supplier@example.test']);
    $draft = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $confirmed = $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/confirm', ['revision' => $draft['revision']])->assertOk()->assertJsonPath('state', 'purchase')->assertJsonPath('email_delivery.status', 'failed')->json();
    $foreign = Company::factory()->create(['partner_id' => Partner::factory()]);
    PurchaseOrder::whereKey($draft['id'])->update(['company_id' => $foreign->id]);
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/email/retry', ['revision' => $confirmed['revision']])->assertNotFound();
});
