<?php

namespace App\Filament\Resources\ProjectCashbookResource\Pages;

use App\Filament\Resources\ProjectCashbookResource;
use App\Filament\Widgets\CashbookBalances;
use App\Models\CashbookClassification;
use App\Services\HrWorkflows;
use App\Services\ProjectCashbook;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Account\Models\Account;
use Webkul\TableViews\Filament\Components\PresetView;
use Webkul\TableViews\Filament\Concerns\HasTableViews;

class ListCashbookEntries extends ListRecords
{
    use HasTableViews;

    protected static string $resource = ProjectCashbookResource::class;

    protected static string $layout = 'finance.invoice-workspace';

    public function getSubheading(): ?string
    {
        return 'Posted bank and cash movements in company currency. Invoice balances and approved claims are not cash until payment reaches the bank/cash ledger. Account Balance includes earlier posted movements.';
    }

    public function getPresetTableViews(): array
    {
        return ['money_in'=>PresetView::make('Money In')->favorite()->icon('heroicon-o-arrow-down-left')->modifyQueryUsing(fn ($q) =>$q->where('debit', '>', 0)), 'money_out'=>PresetView::make('Money Out')->favorite()->icon('heroicon-o-arrow-up-right')->modifyQueryUsing(fn ($q) =>$q->where('credit', '>', 0))];
    }

    protected function getHeaderWidgets(): array
    {
        return [CashbookBalances::class];
    }

    protected function getHeaderActions(): array
    {
        $service = app(ProjectCashbook::class);

        return [ActionGroup::make([Action::make('receipts')->label('Customer Payments')->url(url('/admin/v2/finance/payments')), Action::make('supplier-payments')->label('Supplier Payments')->url(url('/admin/v2/finance/vendor-payments'))])->label('Payments')->button(), Action::make('new-expense')->label('Record Expense')->icon('heroicon-o-plus-circle')->visible(fn () => $service->canWrite(auth()->user()))->fillForm(function (array $arguments) {
            $defaults = ['request_id'=>(string) Str::uuid(), 'date'=>now('Asia/Kuala_Lumpur')->toDateString()];
            if (! empty($arguments['claim'])) {
                $claim = app(HrWorkflows::class)->record(auth()->user(), 'expenses', (int) $arguments['claim']);
                abort_unless($claim->state === 'approved', 422);
                $defaults += ['claim_id'=>$claim->id, 'amount'=>$claim->data['amount'], 'project_id'=>$claim->data['project_id'] ?? null, 'description'=>$claim->data['title'], 'reference'=>'CLAIM-'.$claim->id, 'category'=>'Other'];
            }

            return $defaults;
        })->modalHeading('Record Project Expense')->modalDescription('Record an expense already paid from your bank or cash account. Posting creates a balanced accounting entry.')->modalSubmitActionLabel('Post Expense')->schema([
            Section::make('General')->columns(2)->schema([
                Hidden::make('request_id')->default(fn () =>(string) Str::uuid()),
                DatePicker::make('date')->label('Payment Date')->default(fn () =>now('Asia/Kuala_Lumpur')->toDateString())->maxDate(fn () =>now('Asia/Kuala_Lumpur')->toDateString())->required(),
                Select::make('journal_id')->label('Bank / Cash')->options(fn () =>$service->journals(auth()->user())->with('company')->get()->mapWithKeys(fn ($j) =>[$j->id=>$j->company->name.' · '.$j->name]))->live()->required(),
                TextInput::make('reference')->label('Reference No.')->required()->maxLength(100),
                TextInput::make('amount')->label('Amount (Company Currency)')->numeric()->gt(0)->maxValue(99999999)->required(),
                Select::make('project_id')->label('Project')->placeholder('Company / Overhead')->options(fn (Get $get) =>$service->projects(auth()->user())->where('company_id', $service->journals(auth()->user())->find($get('journal_id'))?->company_id ?? 0)->pluck('name', 'id'))->searchable(),
                Select::make('category')->options(array_combine(ProjectCashbook::CATEGORIES, ProjectCashbook::CATEGORIES))->required(),
                Select::make('expense_account_id')->label('Expense Account')->options(fn (Get $get) =>Account::whereHas('companies', fn ($q) =>$q->whereKey($service->journals(auth()->user())->find($get('journal_id'))?->company_id ?? 0))->whereIn('account_type', Account::expenseTypes())->where('deprecated', false)->pluck('name', 'id'))->searchable()->required(),
                Select::make('claim_id')->label('Approved Expense Claim (optional)')->options(function () {
                    try {
                        return app(HrWorkflows::class)->query(auth()->user(), 'expenses')->where('state', 'approved')->whereNotIn('id', CashbookClassification::whereNotNull('claim_id')->select('claim_id'))->with('employee')->get()->mapWithKeys(fn ($c) =>[$c->id=>'#'.$c->id.' · '.$c->employee?->name.' · '.$c->data['title']]);
                    } catch (HttpException) {
                        return [];
                    }
                })->searchable(),
                Textarea::make('description')->label('Business Purpose / Description')->required()->maxLength(1000)->columnSpanFull(),
                FileUpload::make('receipt_path')->label('Receipt')->disk('local')->directory(fn (Get $get) =>'cashbook-receipts/'.($service->journals(auth()->user())->find($get('journal_id'))?->company_id ?? 0))->visibility('private')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)->columnSpanFull(),
            ]),
        ])->action(function (array $data) use ($service) {
            $service->postExpense(auth()->user(), $data);
            Notification::make()->success()->title('Expense posted')->send();
        })];
    }
}
