<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Account\Filament\Resources\PaymentResource\Pages\ListPayments;
use Webkul\Accounting\Filament\Clusters\Customers\Resources\PaymentResource;

class V2ReceiptsResource extends V2ModuleResource
{
    public const KIND = 'payments';

    public const SOURCE = PaymentResource::class;

    public const SOURCE_LIST = ListPayments::class;

    protected static ?string $slug = 'v2/finance/payments';

    public static function getPages(): array
    {
        return ['index'=>V2ReceiptsResource\Pages\ListRecords::route('/'), 'create'=>V2ReceiptsResource\Pages\Record::route('/create'), 'view'=>V2ReceiptsResource\Pages\Record::route('/{record}'), 'edit'=>V2ReceiptsResource\Pages\Record::route('/{record}/edit')];
    }
}
