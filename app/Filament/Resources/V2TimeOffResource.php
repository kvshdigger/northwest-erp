<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\TimeOff\Filament\Clusters\Management\Resources\TimeOffResource;
use Webkul\TimeOff\Filament\Clusters\Management\Resources\TimeOffResource\Pages\ListTimeOff;

class V2TimeOffResource extends V2ModuleResource
{
    public const AREA = 'people';

    public const KIND = 'leave';

    public const SOURCE = TimeOffResource::class;

    public const SOURCE_LIST = ListTimeOff::class;

    protected static ?string $slug = 'v2/people/leave';

    public static function getPages(): array
    {
        return ['index' => V2TimeOffResource\Pages\ListRecords::route('/'), 'create' => V2TimeOffResource\Pages\Record::route('/create'), 'view' => V2TimeOffResource\Pages\Record::route('/{record}'), 'edit' => V2TimeOffResource\Pages\Record::route('/{record}/edit')];
    }
}
