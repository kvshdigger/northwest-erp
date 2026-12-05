<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;

class V2PurchaseOrdersResource extends V2ModuleResource
{
    public const AREA = 'finance';

    public const KIND = 'purchase-orders';

    public const SOURCE = PurchaseOrderResource::class;

    public const SOURCE_LIST = ListPurchaseOrders::class;

    protected static ?string $slug = 'v2/finance/purchase-orders';

    public static function getPages(): array
    {
        return ['index' => V2PurchaseOrdersResource\Pages\ListRecords::route('/'), 'create' => V2PurchaseOrdersResource\Pages\Record::route('/create'), 'view' => V2PurchaseOrdersResource\Pages\Record::route('/{record}'), 'edit' => V2PurchaseOrdersResource\Pages\Record::route('/{record}/edit')];
    }
}
