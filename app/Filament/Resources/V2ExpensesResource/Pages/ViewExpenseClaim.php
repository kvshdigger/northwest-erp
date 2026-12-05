<?php

namespace App\Filament\Resources\V2ExpensesResource\Pages;

use App\Filament\Resources\V2ExpensesResource;
use App\Models\CashbookClassification;
use App\Models\CashbookMovement;
use App\Services\HrWorkflows;
use App\Services\ProjectCashbook;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Webkul\Project\Models\Project;

class ViewExpenseClaim extends ViewRecord
{
    protected static string $resource = V2ExpensesResource::class;

    protected static string $layout = 'finance.invoice-workspace';

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([Section::make('General')->icon('heroicon-o-document-text')->columns(2)->schema([
            TextEntry::make('id')->label('Reference')->formatStateUsing(fn ($state) =>'Claim #'.$state), TextEntry::make('state')->badge(),
            TextEntry::make('employee.name')->label('Employee'), TextEntry::make('data.date')->label('Expense Date')->date(),
            TextEntry::make('data.title')->label('Expense Description'), TextEntry::make('data.amount')->label('Amount')->money(fn ($record) => $record->data['currency']),
            TextEntry::make('project')->state(fn ($record) =>Project::where('company_id', $record->company_id)->find(($record->data['project_id'] ?? null))?->name ?? 'Company / Overhead'), TextEntry::make('data.notes')->label('Business Purpose'),
            TextEntry::make('payment')->label('Cashbook Payment')->state(fn ($record) =>CashbookClassification::where('claim_id', $record->id)->exists() ? (CashbookMovement::whereIn('id', CashbookClassification::where('claim_id', $record->id)->select('move_line_id'))->whereHas('move', fn ($q) => $q->where('state', 'posted'))->exists() ? 'Paid / posted to cashbook' : 'Payment reversed / cancelled') : 'Not recorded'),
        ])]);
    }

    protected function getHeaderActions(): array
    {
        $actions = [];
        $detail = app(HrWorkflows::class)->detail(auth()->user(), $this->record);
        foreach ($detail['actions'] as $action) {
            $actions[] = Action::make($action)->label(ucfirst($action))->color($action === 'reject' ? 'danger' : 'primary')->schema([Hidden::make('revision')->default($detail['revision']), Textarea::make('reason')->required()->maxLength(1000)])->action(function ($data) use ($action) {
                app(HrWorkflows::class)->act(auth()->user(), 'expenses', $this->record->id, ['action'=>$action, ...$data]);
                $this->redirect(static::getResource()::getUrl('view', ['record'=>$this->record]));
            });
        }
        if ($detail['has_file']) {
            $actions[] = Action::make('receipt')->label('View Receipt')->icon('heroicon-o-paper-clip')->url(url('/admin/v2/project-progress/api/hr-workflows/expenses/'.$this->record->id.'/download'))->openUrlInNewTab();
        }
        if ($this->record->state === 'approved' && app(ProjectCashbook::class)->canWrite(auth()->user()) && ! CashbookClassification::where('claim_id', $this->record->id)->exists()) {
            $actions[] = Action::make('record-payment')->label('Record Payment')->url(url('/admin/v2/finance/cashbook').'?'.http_build_query(['action'=>'new-expense', 'actionArguments'=>['claim'=>$this->record->id]]));
        }

        return $actions;
    }
}
