<?php

use App\Filament\Resources\V2InvoiceResource;
use App\Filament\Resources\V2InvoiceResource\Pages\ViewInvoice;
use App\Models\BusinessEvent;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Webkul\Account\Mail\Invoice\Actions\InvoiceEmail;
use Webkul\Account\Models\Account;
use Webkul\Account\Models\Journal;
use Webkul\Accounting\Models\Invoice;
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
    $permissions = ['view_any_accounting_invoice', 'view_accounting_invoice', 'create_accounting_invoice', 'update_accounting_invoice', 'create_accounting_payment'];
    $this->user = SecurityHelper::authenticateWithPermissions($permissions)->refresh();
    $this->actingAs($this->user, 'web');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $company = $this->user->defaultCompany;
    $partner = Partner::factory()->create(['company_id' => $company->id, 'email' => 'customer@example.test']);
    $item = Product::factory()->create(['company_id' => $company->id, 'type' => 'service', 'enable_sales' => true]);
    $journal = Journal::where('company_id', $company->id)->where('type', 'sale')->firstOrFail();
    $account = Account::whereHas('companies', fn ($query) => $query->whereKey($company->id))->whereIn('account_type', Account::incomeTypes())->firstOrFail();
    $base = '/admin/v2/project-progress/api/finance/invoices';
    $created = $this->postJson($base, ['request_id' => (string) Str::uuid(), 'values' => ['company_id' => $company->id, 'partner_id' => $partner->id, 'currency_id' => $company->currency_id, 'journal_id' => $journal->id, 'date' => '2026-12-04', 'due_date' => '2027-01-03', 'terms' => 'Saved invoice terms', 'deposit_percent' => '50.00', 'lines' => [['item_id' => $item->id, 'description' => 'Synthetic invoice service', 'quantity' => '1', 'unit_price' => '19525.00', 'discount' => '0', 'account_id' => $account->id, 'tax_ids' => []]]]])->assertCreated()->json();
    $this->postJson($base.'/'.$created['id'].'/confirm', ['revision' => $created['revision']])->assertOk();
    $this->invoice = Invoice::findOrFail($created['id']);
});

it('renders the V2 invoice list and full page with original accounting actions and deposit', function (): void {
    $this->get(V2InvoiceResource::getUrl('index'))->assertOk()->assertSee('ERP workspace')->assertSee('Invoices');
    $this->get(V2InvoiceResource::getUrl('view', ['record' => $this->invoice]))->assertOk()->assertSee('Print &amp; Send', false)->assertSee('Preview')->assertSee('Pay')->assertSee('Reset To Draft')->assertSee('Deposit Request')->assertSee('9,762.50');
});

it('uses the existing reset workflow and preserves invoice identity', function (): void {
    Livewire::test(ViewInvoice::class, ['record' => $this->invoice->id])->callAction('reset-to-draft')->assertHasNoActionErrors();
    expect($this->invoice->fresh()->getRawOriginal('state'))->toBe('draft')->and($this->invoice->fresh()->name)->toBe($this->invoice->name);
});

it('emails the V2 PDF through the existing mail service without public attachment files', function (): void {
    Mail::fake();
    Livewire::test(ViewInvoice::class, ['record' => $this->invoice->id])->callAction('print-and-send', data: ['subject' => 'Invoice QA', 'message' => 'Synthetic invoice message'])->assertHasNoActionErrors();
    Mail::assertSent(InvoiceEmail::class, fn ($mail) => $mail->hasTo('customer@example.test') && $mail->attachments()[0]->attachWith(fn () => false, fn ($data) => str_starts_with($data(), '%PDF-')));
    expect(BusinessEvent::where('record_id', $this->invoice->id)->where('kind', 'finance-invoices')->where('action', 'emailed')->count())->toBe(1);
});

it('keeps invoices within permitted companies and denies inactive users', function (): void {
    $foreign = Company::factory()->create(['partner_id' => Partner::factory()]);
    $this->invoice->company_id = $foreign->id;
    $this->invoice->saveQuietly();
    $this->get(V2InvoiceResource::getUrl('view', ['record' => $this->invoice]))->assertNotFound();
    $this->user->update(['is_active' => false]);
    $this->get(V2InvoiceResource::getUrl('index'))->assertForbidden();
});

it('cancels an eligible posted invoice with an audit reason', function (): void {
    Livewire::test(ViewInvoice::class, ['record' => $this->invoice->id])->callAction('cancel-invoice', data: ['revision' => app(\App\Services\NativeFinance::class)->revision($this->invoice), 'reason' => 'Synthetic duplicate'])->assertHasNoActionErrors();
    expect($this->invoice->fresh()->getRawOriginal('state'))->toBe('cancel');
    expect(BusinessEvent::where('record_id', $this->invoice->id)->where('kind', 'finance-invoices')->where('action', 'cancelled')->latest('id')->first()->changes['reason'])->toBe('Synthetic duplicate');
});
