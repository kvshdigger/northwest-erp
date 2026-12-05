<?php

use App\Filament\Resources\ProjectCashbookResource;
use App\Filament\Resources\ProjectCashbookResource\Pages\ListCashbookEntries;
use App\Filament\Resources\V2AttendanceResource;
use App\Filament\Resources\V2BillsResource;
use App\Filament\Resources\V2CompensationResource;
use App\Filament\Resources\V2DepartmentsResource;
use App\Filament\Resources\V2EmployeesResource;
use App\Filament\Resources\V2ExpensesResource;
use App\Filament\Resources\V2ItemsResource;
use App\Filament\Resources\V2PurchaseOrdersResource;
use App\Filament\Resources\V2WorkOrdersResource;
use App\Filament\Widgets\CashbookBalances;
use App\Models\CashbookClassification;
use App\Models\CashbookMovement;
use App\Models\HrRecord;
use App\Services\ProjectCashbook;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Livewire\Finder\Finder as ComponentRegistry;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Account\Models\Account;
use Webkul\Account\Models\Journal;
use Webkul\Account\Models\Move;
use Webkul\Account\Models\Payment;
use Webkul\Employee\Models\Employee;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Product;
use Webkul\Project\Models\Project;
use Webkul\Support\Models\Company;

require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/SecurityHelper.php';
require_once __DIR__.'/../../plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php';
beforeEach(function () {
    foreach (['projects', 'products', 'accounting', 'purchases', 'employees', 'sales', 'time-off'] as $plugin) {
        TestBootstrapHelper::ensurePluginInstalled($plugin);
    }
    config(['project-progress.enabled'=>true]);
    $this->user = SecurityHelper::authenticateWithPermissions(['view_any_accounting_payment', 'view_accounting_payment', 'create_accounting_journal::entry', 'view_any_accounting_bill', 'view_accounting_bill'])->refresh();
    foreach (['accounting_invoice', 'accounting_bill', 'purchase_purchase::order', 'sale_quotation', 'product_product', 'employee_employee', 'employee_department', 'time_off_leave'] as $resource) {
        foreach (['view_any', 'view', 'create', 'update'] as $action) {
            $permission = Permission::findOrCreate($action.'_'.$resource, 'web');
            $this->user->givePermissionTo($permission);
        }
    }
    foreach (['expenses', 'attendance', 'payroll', 'documents'] as $group) {
        $this->user->givePermissionTo(Permission::findOrCreate('v2_hr_manage_'.$group, 'web'));
    }
    $this->user->unsetRelation('permissions');
    $this->actingAs($this->user, 'web');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->company = $this->user->defaultCompany;
    $this->cashbook = app(ProjectCashbook::class);
    $this->journal = Journal::where('company_id', $this->company->id)->where('type', 'cash')->whereNotNull('default_account_id')->firstOrFail();
    $expense = Account::whereHas('companies', fn ($q) =>$q->whereKey($this->company->id))->whereIn('account_type', Account::expenseTypes())->firstOrFail();
    $this->data = ['request_id'=>(string) Str::uuid(), 'journal_id'=>$this->journal->id, 'expense_account_id'=>$expense->id, 'project_id'=>null, 'category'=>'Client Entertainment', 'reference'=>'QA-MEAL', 'date'=>'2026-12-05', 'amount'=>'123.45', 'description'=>'Synthetic client meeting'];
});
it('posts exact project expenses once and balances the accounting journal', function () {
    $before = (string) $this->cashbook->query($this->user)->where('account_id', $this->journal->default_account_id)->sum('balance');
    $line = $this->cashbook->postExpense($this->user, $this->data);
    expect($line->move->state->value)->toBe('posted')->and((float) $line->credit)->toBe(123.45);
    expect((float) $line->move->lines->sum('balance'))->toBe(0.0);
    expect($this->cashbook->postExpense($this->user, $this->data)->id)->toBe($line->id);
    $this->get(ProjectCashbookResource::getUrl())->assertOk()->assertSee('QA-MEAL')->assertSee('123.45');
    expect(fn () => $this->cashbook->postExpense($this->user, [...$this->data, 'amount'=>'999.00']))->toThrow(HttpException::class);
    expect(CashbookClassification::where('request_id', $this->data['request_id'])->count())->toBe(1);
    expect(round((float) $this->cashbook->query($this->user)->where('account_id', $this->journal->default_account_id)->sum('balance') - (float) $before, 2))->toBe(-123.45);
});
it('rejects fractional cents and foreign company bank accounts', function () {
    expect(fn () =>$this->cashbook->postExpense($this->user, [...$this->data, 'amount'=>'1.001']))->toThrow(ValidationException::class);
    $foreign = Company::factory()->create(['partner_id'=>Partner::factory()]);
    $journal = Journal::factory()->create(['company_id'=>$foreign->id, 'type'=>'cash', 'default_account_id'=>$this->journal->default_account_id]);
    expect(fn () =>$this->cashbook->postExpense($this->user, [...$this->data, 'journal_id'=>$journal->id]))->toThrow(ModelNotFoundException::class);
});
it('renders actual V1 table views for cashbook and vendor bills', function () {
    $this->get(ProjectCashbookResource::getUrl())->assertOk()->assertSee('Project Cashbook')->assertSee('Money In')->assertSee('Money Out');
    $this->get(V2BillsResource::getUrl())->assertOk()->assertSee('Bills')->assertSee('Draft')->assertSee('Posted')->assertSee('Export');
});

it('renders V1 components for each V2 module without losing create or view routes', function () {
    foreach ([V2PurchaseOrdersResource::class, V2ItemsResource::class, V2EmployeesResource::class, V2DepartmentsResource::class, V2ExpensesResource::class, V2AttendanceResource::class, V2CompensationResource::class, V2WorkOrdersResource::class] as $resource) {
        $this->get($resource::getUrl())->assertOk();
    }
    $this->get(V2ExpensesResource::getUrl('create'))->assertOk()->assertSee('General')->assertSee('Receipt')->assertSee('Submit Claim');
});

it('pays an approved claim exactly once and preserves the approved allocation', function () {
    $employee = Employee::factory()->create(['company_id'=>$this->company->id, 'is_active'=>true]);
    $claim = HrRecord::create(['kind'=>'expenses', 'company_id'=>$this->company->id, 'employee_id'=>$employee->id, 'creator_id'=>$this->user->id, 'state'=>'approved', 'revision'=>1, 'data'=>['title'=>'Client meal', 'amount'=>'123.45', 'amount_minor'=>12345, 'currency'=>$this->company->currency->name, 'precision'=>2, 'project_id'=>null, 'date'=>'2026-12-05', 'notes'=>'Meeting']]);
    $data = [...$this->data, 'claim_id'=>$claim->id];
    $line = $this->cashbook->postExpense($this->user, $data);
    expect($line->classification->claim_id)->toBe($claim->id);
    expect(fn () => $this->cashbook->postExpense($this->user, [...$data, 'request_id'=>(string) Str::uuid()]))->toThrow(HttpException::class);
    $this->get(V2ExpensesResource::getUrl('view', ['record'=>$claim->id]))->assertOk()->assertSee('Paid / posted to cashbook');
});

it('posts the native V1 expense action with validated form fields', function () {
    Livewire::test(ListCashbookEntries::class)->callAction('new-expense', data: $this->data)->assertHasNoActionErrors();
    expect(CashbookClassification::where('request_id', $this->data['request_id'])->exists())->toBeTrue();
});

it('persists invoice projects and derives receipt allocation without counting unpaid invoices', function () {
    $project = Project::factory()->create(['company_id'=>$this->company->id, 'user_id'=>$this->user->id, 'is_active'=>true]);
    $partner = Partner::factory()->create(['company_id'=>$this->company->id]);
    $item = Product::factory()->create(['company_id'=>$this->company->id, 'type'=>'service', 'enable_sales'=>true]);
    $form = $this->getJson('/admin/v2/project-progress/api/finance/invoices/form')->assertOk()->json();
    $values = ['company_id'=>$this->company->id, 'partner_id'=>$partner->id, 'currency_id'=>$this->company->currency_id, 'date'=>'2026-12-05', 'due_date'=>'2026-12-31', 'reference'=>'QA-PROJECT', 'journal_id'=>$form['lookups']['journals'][0]['id'], 'project_id'=>$project->id, 'lines'=>[['item_id'=>$item->id, 'account_id'=>$form['lookups']['accounts'][0]['id'], 'description'=>'Site work', 'quantity'=>'1', 'unit_price'=>'123.45', 'discount'=>'0', 'tax_ids'=>[]]]];
    $doc = $this->postJson('/admin/v2/project-progress/api/finance/invoices', ['request_id'=>(string) Str::uuid(), 'values'=>$values])->assertCreated()->assertJsonPath('values.project_id', $project->id)->json();
    expect($this->cashbook->query($this->user)->where('move_id', $doc['id'])->exists())->toBeFalse();
    $invoice = Move::findOrFail($doc['id']);
    $payment = (new Payment)->setRelation('invoices', collect([$invoice]));
    $move = (new Move)->setRelation('originPayment', $payment);
    $line = (new CashbookMovement(['company_id'=>$this->company->id]))->setRelation('move', $move)->setRelation('classification', null);
    expect($this->cashbook->projectLabel($line))->toBe($project->name);
    $invoice->v2_project_id = null;
    expect($this->cashbook->projectLabel($line))->toBe('Unallocated');
});

it('registers cashbook balance widgets for subsequent Livewire requests', function () {
    expect(ProjectCashbookResource::getWidgets())->toContain(CashbookBalances::class);
    $alias = app(ComponentRegistry::class)->normalizeName(CashbookBalances::class);
    expect(app(ComponentRegistry::class)->resolveClassComponentClassName($alias))->toBe(CashbookBalances::class);
    Livewire::test(CashbookBalances::class)->call('$refresh')->assertOk();
});
