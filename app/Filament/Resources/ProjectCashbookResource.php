<?php

namespace App\Filament\Resources;

use App\Filament\Exports\CashbookExporter;
use App\Filament\Resources\ProjectCashbookResource\Pages\ListCashbookEntries;
use App\Filament\Widgets\CashbookBalances;
use App\Models\CashbookMovement;
use App\Services\NativeHr;
use App\Services\ProjectCashbook;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ProjectCashbookResource extends Resource
{
    public const AREA = 'finance';

    public const KIND = 'cashbook';

    protected static ?string $model = CashbookMovement::class;

    protected static ?string $slug = 'v2/finance/cashbook';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    public static function getModelLabel(): string
    {
        return 'Project Cashbook';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Project Cashbook';
    }

    public static function canAccess(): bool
    {
        return auth()->check() && config('project-progress.enabled') && app(ProjectCashbook::class)->available(auth()->user());
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess() && in_array($record->company_id, app(NativeHr::class)->companyIds(auth()->user()));
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ProjectCashbook::class)->query(auth()->user());
    }

    public static function getWidgets(): array
    {
        return [CashbookBalances::class];
    }

    public static function getPages(): array
    {
        return ['index'=>ListCashbookEntries::route('/')];
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('date', 'desc')->columns([
            TextColumn::make('date')->date()->sortable(),
            TextColumn::make('move.name')->label('Number')->searchable(),
            TextColumn::make('move.reference')->label('Reference')->searchable(),
            TextColumn::make('invoice_refs')->label('Invoices')->state(fn ($record) =>$record->move?->originPayment?->invoices?->pluck('name')->join(', ') ?: '—')->toggleable(),
            TextColumn::make('name')->label('Description')->searchable()->wrap(),
            TextColumn::make('classification.category')->label('Category')->placeholder('Uncategorised'),
            TextColumn::make('project_label')->label('Project')->state(fn ($record) =>app(ProjectCashbook::class)->projectLabel($record)),
            TextColumn::make('account.name')->label('Bank / Cash')->searchable(),
            TextColumn::make('debit')->label('Money In')->numeric(decimalPlaces: 2)->sortable()->summarize(Sum::make()->label('Money In')->numeric(decimalPlaces: 2)),
            TextColumn::make('credit')->label('Money Out')->numeric(decimalPlaces: 2)->sortable()->summarize(Sum::make()->label('Money Out')->numeric(decimalPlaces: 2)),
            TextColumn::make('running_balance')->label('Account Balance')->state(fn ($record) =>app(ProjectCashbook::class)->runningBalance(auth()->user(), $record))->numeric(decimalPlaces: 2),
            TextColumn::make('company.currency.name')->label('Currency'),
        ])->filters([
            SelectFilter::make('company')->label('Company')->options(fn () =>auth()->user()->allowedCompanies()->pluck('companies.name', 'companies.id'))->default(fn () =>auth()->user()->default_company_id)->query(fn ($query, $data) =>$query->where('company_id', $data['value'] ?? auth()->user()->default_company_id)),
            SelectFilter::make('account_id')->label('Bank / Cash')->options(fn () =>app(ProjectCashbook::class)->journals(auth()->user())->with('defaultAccount')->get()->mapWithKeys(fn ($j) =>[$j->default_account_id=>$j->name])),
            SelectFilter::make('category')->options(array_combine(ProjectCashbook::CATEGORIES, ProjectCashbook::CATEGORIES))->query(fn ($query, $data) =>$query->when($data['value'] ?? null, fn ($q, $category) =>$q->whereHas('classification', fn ($c) =>$c->where('category', $category)))),
            SelectFilter::make('project')->options(fn () =>app(ProjectCashbook::class)->projects(auth()->user())->pluck('name', 'id'))->query(fn ($query, $data) =>$query->when($data['value'] ?? null, fn ($q, $project) =>$q->where(fn ($q) =>$q->whereHas('classification', fn ($c) =>$c->where('project_id', $project))->orWhere(fn ($q) =>$q->whereDoesntHave('classification')->whereHas('move.originPayment.invoices', fn ($i) =>$i->where('v2_project_id', $project))->whereDoesntHave('move.originPayment.invoices', fn ($i) =>$i->whereNull('v2_project_id')->orWhere('v2_project_id', '!=', $project)))))),
            Filter::make('dates')->schema([DatePicker::make('from'), DatePicker::make('until')])->query(fn ($query, $data) =>$query->when($data['from'] ?? null, fn ($q, $date) =>$q->whereDate('date', '>=', $date))->when($data['until'] ?? null, fn ($q, $date) =>$q->whereDate('date', '<=', $date))),
        ])->toolbarActions([ExportAction::make()->label('Export')->icon('heroicon-o-arrow-up-tray')->exporter(CashbookExporter::class)])
            ->groups(['classification.category', 'classification.project.name', 'account.name'])
            ->recordActions([Action::make('receipt')->label('Receipt')->icon('heroicon-o-paper-clip')->visible(fn ($record) =>filled($record->classification?->receipt_path))->action(function ($record) {
                return Storage::disk('local')->download($record->classification->receipt_path);
            }), Action::make('classify')->label('Project & Category')->icon('heroicon-o-pencil-square')->visible(fn () => app(ProjectCashbook::class)->canWrite(auth()->user()))->fillForm(fn ($record) =>['project_id'=>$record->classification?->project_id, 'category'=>$record->classification?->category ?? 'Other'])->schema([
                Select::make('project_id')->label('Project')->placeholder('Company / Overhead')->options(fn ($record) =>app(ProjectCashbook::class)->projects(auth()->user())->where('company_id', $record->company_id)->pluck('name', 'id'))->searchable(),
                Select::make('category')->options(array_combine(ProjectCashbook::CATEGORIES, ProjectCashbook::CATEGORIES))->required(),
            ])->action(fn ($record, $data) =>app(ProjectCashbook::class)->classify(auth()->user(), $record->id, $data))]);
    }
}
