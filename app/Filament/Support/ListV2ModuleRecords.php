<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Webkul\TableViews\Filament\Concerns\HasTableViews;

class ListV2ModuleRecords extends ListRecords
{
    use HasTableViews;

    protected static string $layout = 'finance.invoice-workspace';

    public function getPresetTableViews(): array
    {
        $page = static::getResource()::SOURCE_LIST;

        return class_exists($page) && method_exists($page, 'getPresetTableViews') ? (new $page)->getPresetTableViews() : [];
    }

    protected function getHeaderActions(): array
    {
        $resource = static::getResource();

        return [Action::make('create-v2')->label('New '.$resource::getModelLabel())->icon('heroicon-o-plus-circle')->visible(fn () =>method_exists($resource, 'v2CanCreate') ? $resource::v2CanCreate() : auth()->user()->can('create', $resource::getModel()))->url($resource::KIND === 'expenses' ? $resource::getUrl('create') : $resource::editorUrl())];
    }
}
