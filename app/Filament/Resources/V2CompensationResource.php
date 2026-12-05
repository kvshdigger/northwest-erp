<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2WorkflowResource;

class V2CompensationResource extends V2WorkflowResource
{
    public const KIND = 'compensation';

    protected static ?string $slug = 'v2/people/compensation';

    public static function getModelLabel(): string
    {
        return 'Salary Setup';
    }

    public static function getPages(): array
    {
        return ['index'=>V2CompensationResource\Pages\ListRecords::route('/'), 'create'=>V2CompensationResource\Pages\Record::route('/create'), 'view'=>V2CompensationResource\Pages\Record::route('/{record}')];
    }
}
