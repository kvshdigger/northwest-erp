<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource;
use Webkul\Sale\Filament\Clusters\Orders\Resources\QuotationResource\Pages\ListQuotations;

class V2QuotationsResource extends V2ModuleResource
{
    public const AREA = 'finance';

    public const KIND = 'quotations';

    public const SOURCE = QuotationResource::class;

    public const SOURCE_LIST = ListQuotations::class;

    protected static ?string $slug = 'v2/finance/quotations';

    public static function getPages(): array
    {
        return ['index' => V2QuotationsResource\Pages\ListRecords::route('/'), 'create' => V2QuotationsResource\Pages\Record::route('/create'), 'view' => V2QuotationsResource\Pages\Record::route('/{record}'), 'edit' => V2QuotationsResource\Pages\Record::route('/{record}/edit')];
    }
}
