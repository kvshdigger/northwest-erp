<?php

use App\Models\BusinessEvent;
use App\Models\FinanceConfiguration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Account\Models\Account;
use Webkul\Account\Models\Journal;
use Webkul\Account\Models\Move;
use Webkul\Accounting\Models\Payment;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Product;
use Webkul\Purchase\Models\PurchaseOrder;
use Webkul\Support\Models\Company;

require_once __DIR__.'/../../../../support/tests/Helpers/SecurityHelper.php';
require_once __DIR__.'/../../../../support/tests/Helpers/TestBootstrapHelper.php';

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

it('uses native finance actions and item terminology', function (): void {
    $catalog = $this->getJson('/admin/v2/project-progress/api/modules/finance')->assertOk()->json();
    foreach ($catalog['sections'] as $section) {
        expect($section['native'])->toBeTrue()->and($section['url'])->toBeNull()->and($section['create_url'])->toBeNull();
    }
    expect(collect($catalog['sections'])->pluck('title')->all())->toContain('Items', 'Document settings');
    $this->getJson($this->base.'purchase-orders/form')->assertOk()->assertJsonPath('can_create', true);
});

it('creates and edits an existing-model PO draft with server-calculated totals and safe retries', function (): void {
    $payload = ['request_id' => (string) Str::uuid(), 'values' => $this->values];
    $created = $this->postJson($this->base.'purchase-orders', $payload)->assertCreated()->assertJsonPath('state', 'draft')->json();
    expect((float) $created['total'])->toBe(225.9);
    $this->postJson($this->base.'purchase-orders', $payload)->assertCreated()->assertJsonPath('id', $created['id']);
    $this->postJson($this->base.'purchase-orders', [...$payload, 'values' => [...$this->values, 'reference' => 'Changed']])->assertConflict();
    $edit = ['revision' => $created['revision'], 'values' => [...$this->values, 'reference' => 'Updated reference']];
    $this->putJson($this->base.'purchase-orders/'.$created['id'], $edit)->assertOk()->assertJsonPath('values.reference', 'Updated reference');
    $this->putJson($this->base.'purchase-orders/'.$created['id'], $edit)->assertConflict();
    expect(PurchaseOrder::query()->count())->toBe(1)->and(BusinessEvent::where('kind', 'finance-purchase-orders')->count())->toBe(2);
});

it('isolates company partners, items, records and settings', function (): void {
    $foreign = Company::factory()->create(['partner_id' => Partner::factory()]);
    $partner = Partner::factory()->create(['company_id' => $foreign->id]);
    $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => [...$this->values, 'partner_id' => $partner->id]])->assertUnprocessable();
    $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => [...$this->values, 'company_id' => $foreign->id]])->assertForbidden();
    $this->getJson($this->base.'configuration?company_id='.$foreign->id)->assertForbidden();
    $this->getJson($this->base.'invoices/form?company_id='.$foreign->id)->assertForbidden();
    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('requires explicit configuration permission and validates logos', function (): void {
    $data = $this->getJson($this->base.'configuration')->assertOk()->json();
    $settings = collect($data['settings'])->except(['logo_data', 'po_preview', 'invoice_preview'])->all();
    $payload = ['company_id' => $this->company->id, 'revision' => 0, 'settings' => $settings];
    $this->post($this->base.'configuration', [...$payload, 'logo' => UploadedFile::fake()->create('bad.svg', 5, 'image/svg+xml')], ['Accept' => 'application/json'])->assertUnprocessable();
    $this->user->revokePermissionTo('v2_finance_configure');
    $this->getJson($this->base.'configuration')->assertForbidden();
    $this->postJson($this->base.'configuration', $payload)->assertForbidden();
});

it('saves versioned branding and sequences without consuming preview numbers or renumbering documents', function (): void {
    $config = $this->getJson($this->base.'configuration')->assertOk()->json();
    $settings = collect($config['settings'])->except(['logo_data', 'po_preview', 'invoice_preview'])->all();
    $settings = [...$settings, 'display_name' => 'Northwest Test', 'po_prefix' => 'NW/PO/%(year)/', 'po_padding' => 4, 'po_next' => 42, 'invoice_prefix' => 'NW/INV/', 'invoice_padding' => 4, 'invoice_next' => 7];
    $saved = $this->post($this->base.'configuration', ['company_id' => $this->company->id, 'revision' => 0, 'settings' => $settings, 'logo' => UploadedFile::fake()->image('logo.png', 40, 40)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('settings.po_preview', 'NW/PO/2026/0042')->json();
    $this->getJson($this->base.'configuration')->assertOk()->assertJsonPath('settings.po_next', 42);
    $doc = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->assertJsonPath('name', 'NW/PO/2026/0042')->json();
    $this->get($this->base.'purchase-orders/'.$doc['id'].'/print')->assertOk()->assertSee('Northwest Test')->assertSee('data:image/png;base64', false)->assertSee('225.90');
    $settings['display_name'] = 'New branding';
    $settings['po_next'] = 43;
    $this->postJson($this->base.'configuration', ['company_id' => $this->company->id, 'revision' => 1, 'settings' => $settings])->assertOk()->assertJsonPath('revision', 2);
    $this->get($this->base.'purchase-orders/'.$doc['id'].'/print')->assertOk()->assertSee('Northwest Test')->assertDontSee('New branding');
    $this->postJson($this->base.'configuration', ['company_id' => $this->company->id, 'revision' => 1, 'settings' => $settings])->assertConflict();
    $this->postJson($this->base.'configuration', ['company_id' => $this->company->id, 'revision' => 2, 'settings' => [...$settings, 'po_next' => 1]])->assertUnprocessable();
    expect(FinanceConfiguration::first()->getRawOriginal('settings'))->not->toContain('Northwest Test', 'New branding');
});

it('creates customer invoices and vendor bills with existing accounting calculations and separate document types', function (): void {
    foreach (['invoices' => 'sale', 'bills' => 'purchase'] as $kind => $type) {
        $journal = Journal::query()->where('company_id', $this->company->id)->where('type', $type)->firstOrFail();
        $account = Account::query()->whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', $kind === 'bills' ? Account::expenseTypes() : Account::incomeTypes())->firstOrFail();
        $values = [...$this->values, 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'account_id' => $account->id]]];
        $doc = $this->postJson($this->base.$kind, ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->json();
        expect((float) $doc['total'])->toBe(225.9);
        $this->getJson($this->base.($kind === 'invoices' ? 'bills' : 'invoices').'/'.$doc['id'])->assertNotFound();
        $this->get($this->base.$kind.'/'.$doc['id'].'/print')->assertOk()->assertSee('225.90');
    }
});

it('creates an item using V2 names while retaining the existing item model', function (): void {
    $values = ['company_id' => $this->company->id, 'name' => 'Site Item', 'reference' => 'SITE-01', 'type' => 'service', 'price' => '100.00', 'cost' => '90.00', 'description' => 'Native V2 item', 'category_id' => $this->item->category_id, 'uom_id' => $this->item->uom_id, 'uom_po_id' => $this->item->uom_id, 'enable_sales' => true, 'enable_purchase' => true];
    $item = $this->postJson($this->base.'items', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->assertJsonPath('values.name', 'Site Item')->json();
    expect(Product::findOrFail($item['id'])->reference)->toBe('SITE-01');
});

it('rejects client totals and unauthorized writes or print access', function (): void {
    $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => [...$this->values, 'total_amount' => 1]])->assertUnprocessable();
    $doc = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $this->user->syncPermissions([]);
    $this->getJson($this->base.'purchase-orders/'.$doc['id'])->assertForbidden();
    $this->get($this->base.'purchase-orders/'.$doc['id'].'/print')->assertForbidden();
    $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertForbidden();
});

it('posts invoice and bill drafts through the accounting engine and prevents later edits', function (): void {
    foreach (['invoices' => 'sale', 'bills' => 'purchase'] as $kind => $type) {
        $journal = Journal::where('company_id', $this->company->id)->where('type', $type)->firstOrFail();
        $account = Account::whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', $kind === 'bills' ? Account::expenseTypes() : Account::incomeTypes())->firstOrFail();
        $values = [...$this->values, 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'account_id' => $account->id]]];
        $doc = $this->postJson($this->base.$kind, ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->json();
        $posted = $this->postJson($this->base.$kind.'/'.$doc['id'].'/confirm', ['revision' => $doc['revision']])->assertOk()->assertJsonPath('state', 'posted')->assertJsonPath('can_edit', false)->json();
        $move = Move::findOrFail($doc['id']);
        expect(abs($move->lines->sum('debit') - $move->lines->sum('credit')))->toBeLessThan(0.001);
        $this->putJson($this->base.$kind.'/'.$doc['id'], ['revision' => $posted['revision'], 'values' => $values])->assertForbidden();
        $this->postJson($this->base.$kind.'/'.$doc['id'].'/confirm', ['revision' => $posted['revision']])->assertForbidden();
    }
});

it('records a customer payment with the existing payment and journal models', function (): void {
    $form = $this->getJson($this->base.'payments/form')->assertOk()->json();
    $method = collect($form['lookups']['methods'])->first();
    expect($method)->not->toBeNull();
    $values = ['company_id' => $this->company->id, 'partner_id' => $this->partner->id, 'currency_id' => $this->company->currency_id, 'date' => '2026-11-04', 'reference' => 'Synthetic receipt', 'amount' => '125.50', 'journal_id' => $method['journal_id'], 'payment_method_line_id' => $method['id']];
    $doc = $this->postJson($this->base.'payments', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->assertJsonPath('state', 'draft')->json();
    $this->postJson($this->base.'payments/'.$doc['id'].'/confirm', ['revision' => $doc['revision']])->assertOk()->assertJsonPath('can_edit', false);
    $payment = Payment::findOrFail($doc['id']);
    expect($payment->move_id)->not->toBeNull()->and($payment->move->state->value)->toBe('posted');
});

it('confirms PO drafts through purchasing without allowing stale confirmation', function (): void {
    $doc = $this->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values])->assertCreated()->json();
    $this->postJson($this->base.'purchase-orders/'.$doc['id'].'/confirm', ['revision' => str_repeat('0', 64)])->assertConflict();
    $this->postJson($this->base.'purchase-orders/'.$doc['id'].'/confirm', ['revision' => $doc['revision']])->assertOk();
    expect(PurchaseOrder::findOrFail($doc['id'])->state->value)->toBeIn(['purchase', 'done', 'to approve']);
});

it('rolls back document and sequence changes when the audit record fails', function (): void {
    BusinessEvent::creating(fn () => throw new RuntimeException('Audit unavailable'));
    try {
        $this->withoutExceptionHandling()->postJson($this->base.'purchase-orders', ['request_id' => (string) Str::uuid(), 'values' => $this->values]);
    } catch (RuntimeException $error) {
        expect($error->getMessage())->toBe('Audit unavailable');
    } finally {
        BusinessEvent::flushEventListeners();
        (new ReflectionMethod(BusinessEvent::class, 'booted'))->invoke(null);
    }
    expect(PurchaseOrder::count())->toBe(0);
    $this->getJson($this->base.'configuration')->assertOk()->assertJsonPath('settings.po_next', 1);
});

it('reports missing settlement accounts without saving a partial draft and allows retry after setup', function (string $kind, string $journalType, string $settlementType, string $property, string $label): void {
    Account::query()->where('account_type', $settlementType)->update(['deprecated' => true]);
    DB::table('partners_partner_company_properties')->update([$property => null]);
    DB::table('partners_partners')->update([$property => null]);
    $journal = Journal::query()->where('company_id', $this->company->id)->where('type', $journalType)->firstOrFail();
    $income = Account::query()->whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', $kind === 'bills' ? Account::expenseTypes() : Account::incomeTypes())->firstOrFail();
    $payload = ['request_id' => (string) Str::uuid(), 'values' => [...$this->values, 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'quantity' => '1', 'unit_price' => '19525.00', 'discount' => '0', 'account_id' => $income->id]]]];
    $before = Move::count();
    $this->postJson($this->base.$kind, $payload)->assertUnprocessable()->assertJsonValidationErrors('account_id')->assertSee($label);
    expect(Move::count())->toBe($before)->and(BusinessEvent::where('kind', 'finance-'.$kind)->count())->toBe(0);
    Account::query()->where('account_type', $settlementType)->update(['deprecated' => false]);
    $this->postJson($this->base.$kind, $payload)->assertCreated()->assertJsonPath('state', 'draft')->assertJsonPath('total', '19525.0000');
})->with([
    ['invoices', 'sale', 'asset_receivable', 'property_account_receivable_id', 'Accounts Receivable'],
    ['bills', 'purchase', 'liability_payable', 'property_account_payable_id', 'Accounts Payable'],
]);

it('provides invoice PDF download and a nonce-protected print button', function (): void {
    $journal = Journal::query()->where('company_id', $this->company->id)->where('type', 'sale')->firstOrFail();
    $account = Account::query()->whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', Account::incomeTypes())->firstOrFail();
    $values = [...$this->values, 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'account_id' => $account->id]]];
    $doc = $this->postJson($this->base.'invoices', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->json();
    $print = $this->get($this->base.'invoices/'.$doc['id'].'/print')->assertOk()->assertSee('Download PDF')->assertSee('id="print-document"', false);
    preg_match('/<script nonce="([A-Za-z0-9]+)">/', $print->getContent(), $matches);
    expect($matches[1] ?? null)->not->toBeNull();
    expect($print->headers->get('Content-Security-Policy'))->toContain("script-src 'nonce-".$matches[1]."'");
    $pdf = $this->get($this->base.'invoices/'.$doc['id'].'/print?download=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->headers->get('Content-Disposition'))->toContain('attachment;')->and($pdf->getContent())->toStartWith('%PDF-');
});

it('fits a standard invoice with deposit, bank details and seven terms on one A4 page', function (): void {
    $journal = Journal::where('company_id', $this->company->id)->where('type', 'sale')->firstOrFail();
    $account = Account::whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', Account::incomeTypes())->firstOrFail();
    $this->partner->update(['name' => 'JAXER SDN BHD', 'street1' => 'NO 2-2, JALAN PEGAGA F U12/F,', 'city' => 'SHAH ALAM, SELANGOR', 'zip' => '40170']);
    $terms = implode("\n", [
        '1. Payment shall be based on actual work completed and verified progress claims.',
        '2. Payment shall be made within ten (10) days from the invoice issuance date.',
        '3. All invoices shall be supported by relevant progress reports and photographic evidence of completed works.',
        '4. Any invoice discrepancies shall be notified in writing within seven (7) days from the invoice date.',
        '5. Any additional works outside the agreed scope shall be invoiced separately upon mutual agreement.',
        "6. All payments shall be made via bank transfer to the company's designated bank account.",
        '7. All amounts are in Malaysian Ringgit (MYR). Applicable taxes, if any, shall be charged accordingly.',
    ]);
    $config = $this->getJson($this->base.'configuration')->assertOk()->json();
    $settings = [...collect($config['settings'])->except(['logo_data', 'po_preview', 'invoice_preview'])->all(), 'display_name' => 'NORTHWEST SIGNALWORKS', 'address' => "N27, BLOK N,\nFLAT TAMAN DATO AHMAD RAZALI\n68000 AMPANG, SELANGOR", 'registration_number' => 'AS0516372-K', 'bank_details' => "Northwest Signalworks\n5640 7077 7612\nMaybank"];
    $this->post($this->base.'configuration', ['company_id' => $this->company->id, 'revision' => 0, 'settings' => $settings, 'logo' => new UploadedFile(public_path('images/northwest-logo.png'), 'northwest-logo.png', 'image/png', null, true)], ['Accept' => 'application/json'])->assertOk();
    $values = [...$this->values, 'deposit_percent' => '50.00', 'terms' => $terms, 'reference' => 'PO-00011/MAKMAL IT, KOMPLEKS LOGISTIK, ALOR AKAR, KUANTAN, PAHANG', 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'description' => 'TO SUPPLY AND INSTALL FIBER INFRASTRUCTURE, INCLUDING FIBRE OPTIC CABLES AND ALL RELATED ACCESSORIES', 'quantity' => '1', 'unit_price' => '25816.00', 'discount' => '0', 'account_id' => $account->id]]];
    $doc = $this->postJson($this->base.'invoices', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->json();
    $this->get($this->base.'invoices/'.$doc['id'].'/print')->assertOk()->assertSee('Bank Details')->assertSee('Balance after deposit')->assertSee('7. All amounts');
    $pdf = $this->get($this->base.'invoices/'.$doc['id'].'/print?download=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(preg_match_all('~/Type\s*/Page\b~', $pdf->getContent()))->toBe(1);
    if ($output = getenv('INVOICE_LAYOUT_QA_PDF')) {
        file_put_contents($output, $pdf->getContent());
    }
    $longValues = [...$values, 'lines' => array_fill(0, 35, $values['lines'][0])];
    $longDoc = $this->postJson($this->base.'invoices', ['request_id' => (string) Str::uuid(), 'values' => $longValues])->assertCreated()->json();
    $longPdf = $this->get($this->base.'invoices/'.$longDoc['id'].'/print?download=1')->assertOk();
    expect(preg_match_all('~/Type\s*/Page\b~', $longPdf->getContent()))->toBeGreaterThan(1);
    if ($output) {
        file_put_contents(str_replace('.pdf', '-long.pdf', $output), $longPdf->getContent());
    }
});

it('stores an optional deposit request without changing the invoice total or payment state', function (): void {
    $journal = Journal::query()->where('company_id', $this->company->id)->where('type', 'sale')->firstOrFail();
    $account = Account::query()->whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', Account::incomeTypes())->firstOrFail();
    $values = [...$this->values, 'deposit_percent' => '30.00', 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'quantity' => '1', 'unit_price' => '18792.00', 'discount' => '0', 'account_id' => $account->id]]];
    foreach (['0', '-1', '100.01', '12.345'] as $invalid) {
        $this->postJson($this->base.'invoices', ['request_id' => (string) Str::uuid(), 'values' => [...$values, 'deposit_percent' => $invalid]])->assertUnprocessable()->assertJsonValidationErrors('values.deposit_percent');
    }
    $payload = ['request_id' => (string) Str::uuid(), 'values' => $values];
    $doc = $this->postJson($this->base.'invoices', $payload)->assertCreated()->assertJsonPath('values.deposit_percent', '30.00')->assertJsonPath('deposit.amount', 5637.6)->assertJsonPath('deposit.remaining', 13154.4)->assertJsonPath('total', '18792.0000')->assertJsonPath('state', 'draft')->json();
    $this->postJson($this->base.'invoices', $payload)->assertCreated()->assertJsonPath('id', $doc['id']);
    $this->get($this->base.'invoices/'.$doc['id'].'/print')->assertOk()->assertSee('Deposit requested (30.00%)')->assertSee('5,637.60')->assertSee('13,154.40');
    $this->putJson($this->base.'invoices/'.$doc['id'], ['revision' => $doc['revision'], 'values' => [...$values, 'deposit_percent' => null]])->assertOk()->assertJsonPath('deposit', null)->assertJsonPath('total', '18792.0000');
});

it('cancels an unpaid posted invoice with a reason while preserving its original data', function (): void {
    $journal = Journal::where('company_id', $this->company->id)->where('type', 'sale')->firstOrFail();
    $account = Account::whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', Account::incomeTypes())->firstOrFail();
    $values = [...$this->values, 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'account_id' => $account->id]]];
    $doc = $this->postJson($this->base.'invoices', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->json();
    $posted = $this->postJson($this->base.'invoices/'.$doc['id'].'/confirm', ['revision' => $doc['revision']])->assertOk()->assertJsonPath('can_cancel', true)->json();
    $url = $this->base.'invoices/'.$doc['id'].'/cancel';
    $this->postJson($url, ['revision' => $posted['revision']])->assertUnprocessable();
    $this->postJson($url, ['revision' => $doc['revision'], 'reason' => 'Duplicate invoice'])->assertConflict();
    $cancelled = $this->postJson($url, ['revision' => $posted['revision'], 'reason' => 'Duplicate invoice'])->assertOk()->assertJsonPath('state', 'cancel')->assertJsonPath('can_cancel', false)->assertJsonPath('can_edit', false)->assertJsonPath('name', $doc['name'])->assertJsonPath('total', $doc['total'])->assertJsonPath('cancellation.reason', 'Duplicate invoice')->json();
    expect(Move::findOrFail($doc['id'])->lines()->where('parent_state', 'posted')->count())->toBe(0);
    $this->postJson($url, ['revision' => $cancelled['revision'], 'reason' => 'Repeated cancellation'])->assertUnprocessable();
    expect(BusinessEvent::where('kind', 'finance-invoices')->where('record_id', $doc['id'])->where('action', 'cancelled')->count())->toBe(1);
});

it('blocks direct cancellation of partially paid or locked invoices', function (): void {
    $journal = Journal::where('company_id', $this->company->id)->where('type', 'sale')->firstOrFail();
    $account = Account::whereHas('companies', fn ($q) => $q->whereKey($this->company->id))->whereIn('account_type', Account::incomeTypes())->firstOrFail();
    $values = [...$this->values, 'journal_id' => $journal->id, 'lines' => [[...$this->values['lines'][0], 'account_id' => $account->id]]];
    $doc = $this->postJson($this->base.'invoices', ['request_id' => (string) Str::uuid(), 'values' => $values])->assertCreated()->json();
    $this->postJson($this->base.'invoices/'.$doc['id'].'/confirm', ['revision' => $doc['revision']])->assertOk();
    foreach ([['payment_state' => 'partial', 'amount_residual' => '100'], ['payment_state' => 'not_paid', 'amount_residual' => $doc['total'], 'inalterable_hash' => 'locked']] as $attributes) {
        Move::whereKey($doc['id'])->update($attributes);
        $detail = $this->getJson($this->base.'invoices/'.$doc['id'])->assertOk()->assertJsonPath('can_cancel', false)->json();
        $this->postJson($this->base.'invoices/'.$doc['id'].'/cancel', ['revision' => $detail['revision'], 'reason' => 'Must be blocked'])->assertUnprocessable();
    }
    expect(Move::findOrFail($doc['id'])->getRawOriginal('state'))->toBe('posted');
});
