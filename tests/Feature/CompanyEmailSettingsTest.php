<?php

use App\Models\BusinessEvent;
use App\Models\CompanyEmailSetting;
use App\Services\CompanyEmailSettings;
use App\Services\PurchaseOrderEmails;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\NullTransport;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Product;
use Webkul\Support\Models\Company;

require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/SecurityHelper.php';
require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php';

beforeEach(function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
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

it('stores company SMTP credentials encrypted and never returns the password or writes it to audit events', function (): void {
    $payload = ['company_id' => $this->company->id, 'revision' => 0, 'enabled' => true, 'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'orders@example.test', 'password' => 'preview-only-secret', 'from_address' => 'orders@example.test', 'from_name' => 'Northwest'];
    $this->getJson($this->base.'email-settings?company_id='.$this->company->id)->assertOk()->assertJsonPath('password_saved', false);
    $saved = $this->postJson($this->base.'email-settings', $payload)->assertOk()->assertJsonPath('password_saved', true)->assertJsonPath('revision', 1);
    expect($saved->getContent())->not->toContain('preview-only-secret');
    $record = CompanyEmailSetting::firstOrFail();
    expect($record->getRawOriginal('credentials'))->not->toContain('preview-only-secret')->and($record->credentials['password'])->toBe('preview-only-secret');
    expect(json_encode(BusinessEvent::where('kind', 'finance-email-settings')->firstOrFail()->changes))->not->toContain('preview-only-secret');
    $this->postJson($this->base.'email-settings', [...$payload, 'revision' => 1, 'password' => null])->assertOk()->assertJsonPath('password_saved', true);
    expect($record->fresh()->credentials['password'])->toBe('preview-only-secret');
    $this->postJson($this->base.'email-settings', $payload)->assertConflict();
    $this->postJson($this->base.'email-settings', [...$payload, 'revision' => 2, 'enabled' => false, 'clear_password' => true])->assertOk()->assertJsonPath('password_saved', false);
    expect(app(PurchaseOrderEmails::class)->configured($this->company->id))->toBeFalse();
});

it('uses the company SMTP sender for tests and actual confirmed PO attachments without changing global mail settings', function (): void {
    $payload = ['company_id' => $this->company->id, 'revision' => 0, 'enabled' => true, 'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'orders@example.test', 'password' => 'preview-only-secret', 'from_address' => 'orders@example.test', 'from_name' => 'Northwest'];
    $this->postJson($this->base.'email-settings', $payload)->assertOk();
    $mailer = app(CompanyEmailSettings::class)->mailer($this->company->id);
    expect($mailer->getSymfonyTransport()->isTlsRequired())->toBeTrue()->and($mailer->getSymfonyTransport()->getStream()->getHost())->toBe('smtp.example.test');
    $global = config('mail');
    Mail::extend('smtp', fn () => new NullTransport);
    $messages = [];
    Event::listen(MessageSent::class, function ($event) use (&$messages): void {
        $messages[] = $event->message;
    });
    $this->postJson($this->base.'email-settings/test', ['company_id' => $this->company->id, 'revision' => 1])->assertOk()->assertJsonPath('password_saved', true);
    $test = collect($messages)->first(fn ($message) => $message->getSubject() === 'Northwest ERP — Email connection test');
    expect($test->getFrom()[0]->getAddress())->toBe('orders@example.test')->and($test->getTo()[0]->getAddress())->toBe($this->user->email);
    $this->partner->update(['email' => 'supplier@example.test']);
    $draft = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/confirm', ['revision' => $draft['revision']])->assertOk()->assertJsonPath('email_delivery.status', 'sent');
    $po = collect($messages)->first(fn ($message) => str_starts_with($message->getSubject(), 'Purchase order '));
    expect($po->getFrom()[0]->getAddress())->toBe('orders@example.test')->and($po->getTo()[0]->getAddress())->toBe('supplier@example.test')->and($po->getAttachments())->toHaveCount(1)->and(config('mail'))->toBe($global);
});

it('requires configuration access, isolates companies and validates secure SMTP settings', function (): void {
    $foreign = Company::factory()->create(['partner_id' => Partner::factory()]);
    $payload = ['company_id' => $this->company->id, 'revision' => 0, 'enabled' => true, 'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'orders@example.test', 'password' => 'preview-only-secret', 'from_address' => 'orders@example.test', 'from_name' => 'Northwest'];
    $this->getJson($this->base.'email-settings?company_id='.$foreign->id)->assertForbidden();
    $this->postJson($this->base.'email-settings', [...$payload, 'company_id' => $foreign->id])->assertForbidden();
    $this->postJson($this->base.'email-settings', [...$payload, 'password' => null])->assertUnprocessable();
    $this->postJson($this->base.'email-settings', [...$payload, 'encryption' => 'ssl'])->assertUnprocessable();
    $this->postJson($this->base.'email-settings', [...$payload, 'host' => 'https://smtp.example.test/path'])->assertUnprocessable();
    $this->user->revokePermissionTo('v2_finance_configure');
    $this->getJson($this->base.'email-settings?company_id='.$this->company->id)->assertForbidden();
    $this->postJson($this->base.'email-settings', $payload)->assertForbidden();
});

it('reports disabled automatic delivery and sanitizes SMTP test failures', function (): void {
    $payload = ['company_id' => $this->company->id, 'revision' => 0, 'enabled' => false, 'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'orders@example.test', 'password' => 'preview-only-secret', 'from_address' => 'orders@example.test', 'from_name' => 'Northwest'];
    $this->postJson($this->base.'email-settings', $payload)->assertOk();
    Mail::extend('smtp', function () {
        throw new RuntimeException('preview-only-secret');
    });
    $response = $this->postJson($this->base.'email-settings/test', ['company_id' => $this->company->id, 'revision' => 1])->assertUnprocessable();
    expect($response->getContent())->not->toContain('preview-only-secret');
    $this->postJson($this->base.'email-settings/test', ['company_id' => $this->company->id, 'revision' => 0])->assertConflict();
    $this->partner->update(['email' => 'supplier@example.test']);
    $draft = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $this->postJson($this->base.'purchase-orders/'.$draft['id'].'/confirm', ['revision' => $draft['revision']])->assertOk()->assertJsonPath('email_delivery.status', 'disabled');
});
