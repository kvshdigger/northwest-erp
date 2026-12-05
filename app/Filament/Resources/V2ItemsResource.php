<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Product\Filament\Resources\ProductResource;
use Webkul\Product\Filament\Resources\ProductResource\Pages\ListProducts;

class V2ItemsResource extends V2ModuleResource
{
    public const AREA = 'finance';

    public const KIND = 'items';

    public const SOURCE = ProductResource::class;

    public const SOURCE_LIST = ListProducts::class;

    protected static ?string $slug = 'v2/finance/items';

    public static function getPages(): array
    {
        return ['index' => V2ItemsResource\Pages\ListRecords::route('/'), 'create' => V2ItemsResource\Pages\Record::route('/create'), 'view' => V2ItemsResource\Pages\Record::route('/{record}'), 'edit' => V2ItemsResource\Pages\Record::route('/{record}/edit')];
    }
}
