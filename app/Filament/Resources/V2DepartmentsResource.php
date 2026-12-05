<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Employee\Filament\Resources\DepartmentResource;
use Webkul\Employee\Filament\Resources\DepartmentResource\Pages\ListDepartments;

class V2DepartmentsResource extends V2ModuleResource
{
    public const AREA = 'people';

    public const KIND = 'departments';

    public const SOURCE = DepartmentResource::class;

    public const SOURCE_LIST = ListDepartments::class;

    protected static ?string $slug = 'v2/people/departments';

    public static function getPages(): array
    {
        return ['index' => V2DepartmentsResource\Pages\ListRecords::route('/'), 'create' => V2DepartmentsResource\Pages\Record::route('/create'), 'view' => V2DepartmentsResource\Pages\Record::route('/{record}'), 'edit' => V2DepartmentsResource\Pages\Record::route('/{record}/edit')];
    }
}
