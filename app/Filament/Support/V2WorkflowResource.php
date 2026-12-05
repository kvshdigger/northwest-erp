<?php

namespace App\Filament\Support;

use App\Models\HrRecord;
use App\Services\HrWorkflows;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class V2WorkflowResource extends V2ModuleResource
{
    public const AREA = 'people';

    public static function getModel(): string
    {
        return HrRecord::class;
    }

    public static function getModelLabel(): string
    {
        return HrWorkflows::TITLES[static::KIND];
    }

    public static function getPluralModelLabel(): string
    {
        return static::getModelLabel();
    }

    public static function canAccess(): bool
    {
        return auth()->check() && config('project-progress.enabled') && collect(app(HrWorkflows::class)->catalog(auth()->user()))->firstWhere('key', static::KIND)['state'] === 'available';
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess() && app(HrWorkflows::class)->query(auth()->user(), static::KIND)->whereKey($record->id)->exists();
    }

    public static function getEloquentQuery(): Builder
    {
        return app(HrWorkflows::class)->query(auth()->user(), static::KIND)->with('employee');
    }

    public static function v2CanCreate(): bool
    {
        return app(HrWorkflows::class)->form(auth()->user(), static::KIND, false)['can_create'];
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('id')->label('Reference')->formatStateUsing(fn ($state) =>'#'.$state)->sortable(),
            TextColumn::make('employee.name')->label('Employee')->searchable()->sortable(),
            TextColumn::make('title')->state(fn ($record) =>$record->data['title'] ?? $record->data['period_from'] ?? $record->data['starts_at'] ?? '—')->wrap(),
            TextColumn::make('amount')->state(fn ($record) =>isset($record->data['amount_minor']) ? number_format($record->data['amount_minor'] / 10 ** $record->data['precision'], $record->data['precision']).' '.$record->data['currency'] : '—'),
            TextColumn::make('state')->badge()->sortable()->color(fn ($state) => match ($state) {
                'approved','saved','completed'=> 'success','submitted'=>'warning','rejected','withdrawn'=>'danger',default=>'gray'
            }),
        ])->recordUrl(fn ($record) =>static::getUrl('view', ['record'=>$record->id]))->recordActions([Action::make('view')->label('View')->icon('heroicon-o-eye')->url(fn ($record) =>static::getUrl('view', ['record'=>$record->id]))])->groups(['state', 'employee.name']);
    }
}
