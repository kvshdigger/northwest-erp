<?php

namespace App\Filament\Resources\V2WorkOrdersResource\Pages;

use App\Filament\Resources\V2WorkOrdersResource;
use App\Filament\Support\ListV2ModuleRecords;
use Webkul\TableViews\Filament\Components\PresetView;

class ListRecords extends ListV2ModuleRecords
{
    protected static string $resource = V2WorkOrdersResource::class;

    public function getPresetTableViews(): array
    {
        return ['approved'=>PresetView::make('Approved')->favorite()->icon('heroicon-o-check-circle')->modifyQueryUsing(fn ($q) =>$q->where('state', 'approved'))];
    }
}
