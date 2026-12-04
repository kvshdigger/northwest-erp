<?php

use Illuminate\Support\Str;
use Webkul\Accounting\Models\Payment;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Product;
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

it('posts outgoing payments into balanced accounting entries and keeps incoming records separate', function (): void {
    $form = $this->getJson($this->base.'vendor-payments/form')->assertOk()->json();
    $method = collect($form['lookups']['methods'])->first();
    expect($method)->not->toBeNull();
    $values = ['company_id' => $this->company->id, 'partner_id' => $this->partner->id, 'currency_id' => $this->company->currency_id, 'date' => '2026-12-05', 'reference' => 'Synthetic supplier payment', 'amount' => '125.51', 'journal_id' => $method['journal_id'], 'payment_method_line_id' => $method['id']];
    $doc = $this->postJson($this->base.'vendor-payments', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->assertJsonPath('state', 'draft')->json();
    $payment = Payment::findOrFail($doc['id']);
    expect($payment->getRawOriginal('partner_type'))->toBe('supplier')->and($payment->getRawOriginal('payment_type'))->toBe('outbound');
    $this->getJson($this->base.'payments/'.$payment->id)->assertNotFound();
    $this->getJson('/admin/v2/project-progress/api/modules/finance/vendor-payments?state=draft')->assertOk()->assertJsonFragment(['id' => $payment->id]);
    $this->postJson($this->base.'vendor-payments/'.$doc['id'].'/confirm', ['revision' => $doc['revision']])->assertOk();
    $payment->refresh();
    expect($payment->move->state->value)->toBe('posted');
    expect(round($payment->move->lines->sum('debit') - $payment->move->lines->sum('credit'), 2))->toBe(0.0);
    expect((float) $payment->amount)->toBe(125.51);
    $this->getJson('/admin/v2/project-progress/api/modules/finance/vendor-payments?state=draft')->assertOk()->assertJsonMissing(['id' => $payment->id]);
});

it('rejects incoming payment methods for money out and cannot cross company boundaries', function (): void {
    $incoming = $this->getJson($this->base.'payments/form')->assertOk()->json('lookups.methods.0');
    $values = ['company_id' => $this->company->id, 'partner_id' => $this->partner->id, 'currency_id' => $this->company->currency_id, 'date' => '2026-12-05', 'amount' => '20.00', 'journal_id' => $incoming['journal_id'], 'payment_method_line_id' => $incoming['id']];
    $this->postJson($this->base.'vendor-payments', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertUnprocessable();
    $foreign = Company::factory()->create(['partner_id' => Partner::factory()]);
    $this->getJson($this->base.'vendor-payments/form?company_id='.$foreign->id)->assertForbidden();
});
