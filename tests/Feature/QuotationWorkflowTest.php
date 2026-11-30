<?php

use App\Models\QuotationDocumentLine;
use Illuminate\Support\Str;
use Webkul\Account\Models\Account;
use Webkul\Account\Models\Journal;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Product;
use Webkul\Purchase\Models\PurchaseOrder;
use Webkul\Sale\Models\Quotation;
use Webkul\Support\Models\Company;
use Webkul\Support\Models\Currency;

require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/SecurityHelper.php';
require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php';

beforeEach(function (): void {
    foreach (['projects', 'products', 'accounting', 'purchases', 'sales'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);
    }
    config(['project-progress.enabled' => true]);
    $permissions = ['v2_finance_configure'];
    foreach (['purchase_purchase::order', 'accounting_invoice', 'accounting_bill', 'accounting_payment', 'product_product', 'sale_quotation'] as $resource) {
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

it('reuses legacy quotations in V2 with calculated totals, edit protection and retry safety', function (): void {
    $payload = ['request_id' => (string) Str::uuid(), 'values' => $this->values];
    $quote = $this->postJson($this->base.'quotations', $payload)->assertCreated()->assertJsonPath('state', 'draft')->json();
    expect((float) $quote['total'])->toBe(225.9);
    $this->get($this->base.'quotations/'.$quote['id'].'/print')->assertOk()->assertSee('Site service')->assertSee('Valid until');
    $this->postJson($this->base.'quotations', $payload)->assertCreated()->assertJsonPath('id', $quote['id']);
    expect(Quotation::findOrFail($quote['id'])->lines)->toHaveCount(1);
    $this->getJson($this->base.'quotations/form')->assertOk()->assertJsonPath('can_create', true);
    $this->putJson($this->base.'quotations/'.$quote['id'], ['revision' => $quote['revision'], 'values' => [...$this->values, 'reference' => 'Revised']])->assertOk()->assertJsonPath('values.reference', 'Revised');
    $this->putJson($this->base.'quotations/'.$quote['id'], ['revision' => $quote['revision'], 'values' => $this->values])->assertConflict();
});

it('links quotation items to invoice and PO drafts and preserves the legacy invoice relationships', function (): void {
    $quote = $this->postJson($this->base.'quotations', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $source = $quote['values']['lines'][0]['quotation_line_id'];
    foreach (['invoices', 'purchase-orders'] as $kind) {
        $values = $this->values;
        $values['lines'][0]['quotation_line_id'] = $source;
        if ($kind === 'invoices') {
            $values['journal_id'] = Journal::where('company_id', $this->company->id)->where('type', 'sale')->firstOrFail()->id;
            $values['lines'][0]['account_id'] = Account::whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', Account::incomeTypes())->firstOrFail()->id;
        }
        $payload = ['request_id' => (string) Str::uuid(), 'values' => $values];
        $doc = $this->postJson($this->base.$kind, $payload)->assertCreated()->assertJsonPath('state', 'draft')->assertJsonPath('values.lines.0.quotation_line_id', $source)->json();
        $this->postJson($this->base.$kind, $payload)->assertCreated()->assertJsonPath('id', $doc['id']);
        $this->putJson($this->base.$kind.'/'.$doc['id'], ['revision' => $doc['revision'], 'values' => $values])->assertOk()->assertJsonPath('values.lines.0.quotation_line_id', $source);
    }
    expect(QuotationDocumentLine::count())->toBe(2);
    expect(Quotation::findOrFail($quote['id'])->accountMoves)->toHaveCount(1);
    $this->getJson($this->base.'quotations/'.$quote['id'])->assertOk()->assertJsonPath('can_edit', false)->assertJsonCount(2, 'linked_documents');
    $this->putJson($this->base.'quotations/'.$quote['id'], ['revision' => $quote['revision'], 'values' => $this->values])->assertForbidden();
});

it('rejects mismatched or foreign quotation items and unpermitted access without saving a document', function (): void {
    $quote = $this->postJson($this->base.'quotations', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $other = Product::factory()->create(['company_id' => $this->company->id, 'enable_purchase' => true]);
    $values = $this->values;
    $values['lines'][0]['quotation_line_id'] = $quote['values']['lines'][0]['quotation_line_id'];
    $values['lines'][0]['item_id'] = $other->id;
    $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertUnprocessable();
    expect(PurchaseOrder::count())->toBe(0);
    $values['lines'][0]['item_id'] = $this->item->id;
    $values['currency_id'] = Currency::query()->whereKeyNot($this->company->currency_id)->firstOrFail()->id;
    $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertUnprocessable();
    $values['currency_id'] = $this->company->currency_id;
    $foreign = Company::factory()->create(['partner_id' => Partner::factory()]);
    Quotation::whereKey($quote['id'])->update(['company_id' => $foreign->id]);
    $this->getJson($this->base.'quotations/'.$quote['id'])->assertNotFound();
    $values['lines'][0]['item_id'] = $this->item->id;
    $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertNotFound();
    $this->user->revokePermissionTo('view_any_sale_quotation');
    $this->getJson($this->base.'quotations/form')->assertForbidden();
});
