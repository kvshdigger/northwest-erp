<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use App\Models\WorkOrder;
use App\Services\WorkOrders;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class V2WorkOrdersResource extends V2ModuleResource
{
    public const AREA = 'finance';

    public const KIND = 'work-orders';

    protected static ?string $slug = 'v2/finance/work-orders';

    public static function getModel(): string
    {
        return WorkOrder::class;
    }

    public static function getModelLabel(): string
    {
        return 'Work Order';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Work Orders & Margins';
    }

    public static function canAccess(): bool
    {
        return auth()->check() && config('project-progress.enabled') && app(WorkOrders::class)->financialAccess(auth()->user());
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess() && static::getEloquentQuery()->whereKey($record->id)->exists();
    }

    public static function v2CanCreate(): bool
    {
        return collect(app(WorkOrders::class)->form(auth()->user())['projects'])->contains('can_manage', true);
    }

    public static function getEloquentQuery(): Builder
    {
        return app(WorkOrders::class)->query(auth()->user())->with('project');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([TextColumn::make('reference')->searchable()->sortable(), TextColumn::make('project.name')->label('Project')->searchable(), TextColumn::make('currentVersion.number')->label('Approved Version'), TextColumn::make('state')->badge()->color(fn ($state) =>$state === 'approved' ? 'success' : 'gray')])->groups(['project.name', 'state'])->recordUrl(fn ($record) =>static::getUrl('view', ['record'=>$record->id]))->recordActions([Action::make('view')->label('View')->icon('heroicon-o-eye')->url(fn ($record) =>static::getUrl('view', ['record'=>$record->id]))]);
    }

    public static function getPages(): array
    {
        return ['index'=>V2WorkOrdersResource\Pages\ListRecords::route('/'), 'create'=>V2WorkOrdersResource\Pages\Record::route('/create'), 'view'=>V2WorkOrdersResource\Pages\Record::route('/{record}')];
    }
}
