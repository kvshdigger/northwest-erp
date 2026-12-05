<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Account\Filament\Resources\BillResource\Pages\ListBills;
use Webkul\Accounting\Filament\Clusters\Vendors\Resources\BillResource;

class V2BillsResource extends V2ModuleResource
{
    public const AREA = 'finance';

    public const KIND = 'bills';

    public const SOURCE = BillResource::class;

    public const SOURCE_LIST = ListBills::class;

    protected static ?string $slug = 'v2/finance/bills';

    public static function getPages(): array
    {
        return ['index' => V2BillsResource\Pages\ListRecords::route('/'), 'create' => V2BillsResource\Pages\Record::route('/create'), 'view' => V2BillsResource\Pages\Record::route('/{record}'), 'edit' => V2BillsResource\Pages\Record::route('/{record}/edit')];
    }
}
