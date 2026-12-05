<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Account\Filament\Resources\PaymentResource\Pages\ListPayments;
use Webkul\Accounting\Filament\Clusters\Vendors\Resources\PaymentResource;

class V2SupplierPaymentsResource extends V2ModuleResource
{
    public const KIND = 'vendor-payments';

    public const SOURCE = PaymentResource::class;

    public const SOURCE_LIST = ListPayments::class;

    protected static ?string $slug = 'v2/finance/vendor-payments';

    public static function getPages(): array
    {
        return ['index'=>V2SupplierPaymentsResource\Pages\ListRecords::route('/'), 'create'=>V2SupplierPaymentsResource\Pages\Record::route('/create'), 'view'=>V2SupplierPaymentsResource\Pages\Record::route('/{record}'), 'edit'=>V2SupplierPaymentsResource\Pages\Record::route('/{record}/edit')];
    }
}
