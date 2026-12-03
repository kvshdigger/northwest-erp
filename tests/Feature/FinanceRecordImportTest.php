<?php

use App\Models\PurchaseOrderEmail;
use App\Models\WorkOrder;
use App\Services\FinanceDocuments;
use App\Services\FinanceRecordImport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Product;
use Webkul\Project\Models\Project;
use Webkul\Purchase\Events\OrderConfirmed;
use Webkul\Purchase\Models\PurchaseOrder;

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
    $this->partner = Partner::factory()->create(['company_id' => $this->company->id, 'supplier_rank' => 1]);
    $this->project = Project::factory()->create(['company_id' => $this->company->id, 'user_id' => $this->user->id]);
    $this->item = Product::factory()->create(['company_id' => $this->company->id, 'type' => 'service', 'enable_purchase' => true, 'enable_sales' => true]);
    $this->base = '/admin/v2/project-progress/api/finance/';
    $this->values = ['company_id' => $this->company->id, 'partner_id' => $this->partner->id, 'currency_id' => $this->company->currency_id, 'date' => '2026-11-04', 'due_date' => '2026-11-30', 'reference' => 'Vendor quote', 'terms' => 'Test terms', 'lines' => [['item_id' => $this->item->id, 'description' => 'Site service', 'quantity' => '2.00', 'unit_price' => '125.50', 'discount' => '10.00', 'tax_ids' => []]]];
});

function financeImportFixture($test): array
{
    $route = (string) Str::uuid();
    $key = (string) Str::uuid();

    return ['batch_id' => (string) Str::uuid(), 'work_order' => ['reference' => 'WO-IMPORT', 'state' => 'active'], 'version' => ['number' => 1, 'revision' => 2, 'data' => ['title' => 'Imported services', 'reason' => 'Original award', 'routes' => [['key' => $route, 'name' => 'Imported road', 'chainage_from' => '0', 'chainage_to' => '100']], 'lines' => [['key' => $key, 'route_key' => $route, 'item_id' => 900, 'uom_id' => 999, 'item_name' => $test->item->name, 'unit' => $test->item->uom->name, 'description' => 'Imported service', 'quantity' => '10', 'maincon_rate' => '20', 'subcon_rate' => '10']]]], 'currency' => $test->company->currency->name, 'supplier' => ['name' => $test->partner->name], 'po' => ['name' => 'PO/'.now()->year.'/00005', 'state' => 'purchase', 'ordered_at' => now()->toDateString(), 'currency_rate' => '1', 'tax_amount' => '0', 'untaxed_amount' => '20', 'total_amount' => '20'], 'items' => [['source_id' => 900, 'attributes' => ['name' => $test->item->name, 'type' => 'service', 'price' => '20', 'cost' => '10'], 'unit' => ['name' => $test->item->uom->name, 'factor' => $test->item->uom->factor], 'category' => $test->item->category->name]], 'lines' => [['source_key' => $key, 'item_id' => 900, 'attributes' => ['name' => 'Imported service', 'state' => 'purchase', 'product_qty' => '2', 'product_uom_qty' => '2', 'price_unit' => '10', 'discount' => '0', 'price_tax' => '0', 'price_subtotal' => '20', 'price_total' => '20', 'qty_received' => '0', 'qty_invoiced' => '0']]]];
}

it('rehearses without retaining records and imports exactly once with correct links and no outgoing actions', function (): void {
    $payload = financeImportFixture($this);
    Mail::fake();
    Event::fake([OrderConfirmed::class]);
    $service = app(FinanceRecordImport::class);
    $partners = Partner::count();
    $result = $service->run($payload, $this->user, $this->company->name, $this->project->name);
    expect($result['dry_run'])->toBeTrue()->and(WorkOrder::count())->toBe(0)->and(PurchaseOrder::count())->toBe(0)->and(Partner::count())->toBe($partners);
    $result = $service->run($payload, $this->user, $this->company->name, $this->project->name, false);
    $again = $service->run($payload, $this->user, $this->company->name, $this->project->name, false);
    expect($again['already_imported'])->toBeTrue()->and($again['po_id'])->toBe($result['po_id'])->and(PurchaseOrder::count())->toBe(1)->and(WorkOrder::count())->toBe(1);
    $wo = WorkOrder::firstOrFail();
    expect($wo->currentVersion->state)->toBe('approved')->and($wo->currentVersion->data['lines'][0]['item_id'])->toBe($this->item->id)->and(Partner::findOrFail($wo->partner_id)->name)->toBe($this->company->name);
    expect($result['items'])->toBe(1)->and($result['allocations'])->toBe(1)->and($result['state'])->toBe('purchase')->and((float) $result['total'])->toBe(20.0);
    expect(app(FinanceDocuments::class)->sequence($this->company->id, 'po')->next_number)->toBe(6);
    expect(PurchaseOrderEmail::count())->toBe(0);
    Mail::assertNothingSent();
    Event::assertNotDispatched(OrderConfirmed::class);
});

it('rolls back all inserted records when totals or allocation limits do not match', function (): void {
    $payload = financeImportFixture($this);
    $payload['lines'][0]['attributes']['price_subtotal'] = '21';
    $partners = Partner::count();
    expect(fn () => app(FinanceRecordImport::class)->run($payload, $this->user, $this->company->name, $this->project->name, false))->toThrow(HttpException::class);
    expect(PurchaseOrder::count())->toBe(0)->and(WorkOrder::count())->toBe(0)->and(Partner::count())->toBe($partners);
    $payload = financeImportFixture($this);
    $payload['version']['data']['lines'][0]['quantity'] = '1';
    expect(fn () => app(FinanceRecordImport::class)->run($payload, $this->user, $this->company->name, $this->project->name, false))->toThrow(HttpException::class);
    expect(PurchaseOrder::count())->toBe(0)->and(WorkOrder::count())->toBe(0);
});

it('refuses duplicate references and changed import payloads without overwriting records', function (): void {
    $payload = financeImportFixture($this);
    $service = app(FinanceRecordImport::class);
    $service->run($payload, $this->user, $this->company->name, $this->project->name, false);
    $conflict = $payload;
    $conflict['batch_id'] = (string) Str::uuid();
    expect(fn () => $service->run($conflict, $this->user, $this->company->name, $this->project->name, false))->toThrow(HttpException::class);
    $payload['po']['total_amount'] = '99';
    expect(fn () => $service->run($payload, $this->user, $this->company->name, $this->project->name, false))->toThrow(HttpException::class);
    expect(PurchaseOrder::count())->toBe(1)->and((float) PurchaseOrder::firstOrFail()->total_amount)->toBe(20.0);
});

it('creates missing service items with destination units and validates the command payload hash', function (): void {
    $payload = financeImportFixture($this);
    $payload['items'][0]['attributes']['name'] = 'Imported new service item';
    $payload['version']['data']['lines'][0]['item_name'] = 'Imported new service item';
    $file = tempnam(sys_get_temp_dir(), 'finance-import-');
    $json = json_encode($payload, JSON_THROW_ON_ERROR);
    file_put_contents($file, $json);
    try {
        $options = ['--actor' => $this->user->email, '--company' => $this->company->name, '--project' => $this->project->name, '--sha256' => hash('sha256', $json), '--payload-file' => $file];
        $this->artisan('v2:import-finance-records', $options)->assertSuccessful();
        expect(WorkOrder::count())->toBe(0)->and(Product::where('name', 'Imported new service item')->count())->toBe(0);
        $this->artisan('v2:import-finance-records', [...$options, '--sha256' => str_repeat('0', 64), '--apply' => true])->assertFailed();
        expect(WorkOrder::count())->toBe(0);
        $this->artisan('v2:import-finance-records', [...$options, '--apply' => true])->assertSuccessful();
        $item = Product::where('name', 'Imported new service item')->sole();
        expect($item->uom_id)->toBe($this->item->uom_id)->and((int) $item->company_id)->toBe($this->company->id)->and(PurchaseOrder::count())->toBe(1);
    } finally {
        unlink($file);
    }
});

it('can allocate a new PO number on conflict while preserving both records and the source reference', function (): void {
    $service = app(FinanceRecordImport::class);
    $first = financeImportFixture($this);
    $one = $service->run($first, $this->user, $this->company->name, $this->project->name, false);
    $second = financeImportFixture($this);
    $second['work_order']['reference'] = 'WO-SECOND-IMPORT';
    $two = $service->run($second, $this->user, $this->company->name, $this->project->name, false, true);
    expect($two['purchase_order'])->not->toBe($one['purchase_order'])->and(PurchaseOrder::count())->toBe(2);
    expect((float) PurchaseOrder::findOrFail($one['po_id'])->total_amount)->toBe(20.0);
    expect(PurchaseOrder::findOrFail($two['po_id'])->partner_reference)->toContain($first['po']['name']);
});
