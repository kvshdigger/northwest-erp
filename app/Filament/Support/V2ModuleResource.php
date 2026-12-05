<?php

namespace App\Filament\Support;

use App\Services\BusinessWorkspace;
use App\Services\NativeFinance;
use App\Services\NativeHr;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class V2ModuleResource extends Resource
{
    public const AREA = 'finance';

    public const KIND = '';

    public const SOURCE = '';

    public const SOURCE_LIST = '';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    public static function getModel(): string
    {
        return static::SOURCE::getModel();
    }

    public static function getModelLabel(): string
    {
        return static::SOURCE::getModelLabel();
    }

    public static function getPluralModelLabel(): string
    {
        return static::SOURCE::getPluralModelLabel();
    }

    public static function canAccess(): bool
    {
        return auth()->check() && config('project-progress.enabled') && app(BusinessWorkspace::class)->section(auth()->user(), static::AREA, static::KIND)['state'] === 'available';
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess() && auth()->user()->can('view', $record);
    }

    public static function getEloquentQuery(): Builder
    {
        return static::AREA === 'finance' ? app(NativeFinance::class)->query(auth()->user(), static::KIND) : app(NativeHr::class)->query(auth()->user(), static::KIND);
    }

    public static function editorUrl(?int $id = null, bool $edit = false): string
    {
        return url('/admin/v2/project-progress').'?module='.static::AREA.'&section='.static::KIND.'&record='.($id ?? 'new').($edit ? '&edit=1' : '');
    }

    public static function table(Table $table): Table
    {
        return static::SOURCE::table($table)
            ->recordUrl(fn ($record) =>static::getUrl('view', ['record'=>$record->id]))
            ->recordActions([Action::make('view-v2')->label('View')->icon('heroicon-o-eye')->url(fn ($record) =>static::getUrl('view', ['record'=>$record->id]))])
            ->toolbarActions(array_values(array_filter($table->getToolbarActions(), fn ($action) =>$action instanceof ExportAction)));
    }
}
