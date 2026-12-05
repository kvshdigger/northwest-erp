<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2WorkflowResource;

class V2PayrollResource extends V2WorkflowResource
{
    public const KIND = 'payroll';

    protected static ?string $slug = 'v2/people/payroll';

    public static function getModelLabel(): string
    {
        return 'Payroll Runs';
    }

    public static function getPages(): array
    {
        return ['index'=>V2PayrollResource\Pages\ListRecords::route('/'), 'create'=>V2PayrollResource\Pages\Record::route('/create'), 'view'=>V2PayrollResource\Pages\Record::route('/{record}')];
    }
}
