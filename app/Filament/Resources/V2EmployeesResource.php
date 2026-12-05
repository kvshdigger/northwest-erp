<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2ModuleResource;
use Webkul\Employee\Filament\Resources\EmployeeResource;
use Webkul\Employee\Filament\Resources\EmployeeResource\Pages\ListEmployees;

class V2EmployeesResource extends V2ModuleResource
{
    public const AREA = 'people';

    public const KIND = 'employees';

    public const SOURCE = EmployeeResource::class;

    public const SOURCE_LIST = ListEmployees::class;

    protected static ?string $slug = 'v2/people/employees';

    public static function getPages(): array
    {
        return ['index' => V2EmployeesResource\Pages\ListRecords::route('/'), 'create' => V2EmployeesResource\Pages\Record::route('/create'), 'view' => V2EmployeesResource\Pages\Record::route('/{record}'), 'edit' => V2EmployeesResource\Pages\Record::route('/{record}/edit')];
    }
}
