<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2WorkflowResource;

class V2PayrollSettingsResource extends V2WorkflowResource
{
    public const KIND = 'payroll-rules';

    protected static ?string $slug = 'v2/people/payroll-rules';

    public static function getModelLabel(): string
    {
        return 'Payroll Settings';
    }

    public static function getPages(): array
    {
        return ['index'=>V2PayrollSettingsResource\Pages\ListRecords::route('/'), 'create'=>V2PayrollSettingsResource\Pages\Record::route('/create'), 'view'=>V2PayrollSettingsResource\Pages\Record::route('/{record}')];
    }
}
