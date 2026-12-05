<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use App\Services\NativeHr;
use App\Services\VendorRegistrationAccess;
use Illuminate\Database\Eloquent\Builder;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\VendorResource;
use Webkul\Purchase\Filament\Admin\Clusters\Orders\Resources\VendorResource\Pages\ListVendors;
use Webkul\Purchase\Models\Partner;

class V2VendorsResource extends V2ModuleResource
{
    public const KIND = 'vendors';

    public const SOURCE = VendorResource::class;

    public const SOURCE_LIST = ListVendors::class;

    protected static ?string $slug = 'v2/finance/vendors';

    public static function canAccess(): bool
    {
        return auth()->check() && config('project-progress.enabled') && app(VendorRegistrationAccess::class)->view(auth()->user());
    }

    public static function getEloquentQuery(): Builder
    {
        return Partner::where(fn ($q) =>$q->whereIn('company_id', app(NativeHr::class)->companyIds(auth()->user()))->orWhereNull('company_id'))->where('supplier_rank', '>', 0);
    }

    public static function getPages(): array
    {
        return ['index'=>V2VendorsResource\Pages\ListRecords::route('/'), 'create'=>V2VendorsResource\Pages\Record::route('/create'), 'view'=>V2VendorsResource\Pages\Record::route('/{record}')];
    }
}
