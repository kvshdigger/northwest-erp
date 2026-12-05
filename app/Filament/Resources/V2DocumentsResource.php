<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2WorkflowResource;

class V2DocumentsResource extends V2WorkflowResource
{
    public const KIND = 'documents';

    protected static ?string $slug = 'v2/people/documents';

    public static function getModelLabel(): string
    {
        return 'Employment Documents';
    }

    public static function getPages(): array
    {
        return ['index'=>V2DocumentsResource\Pages\ListRecords::route('/'), 'create'=>V2DocumentsResource\Pages\Record::route('/create'), 'view'=>V2DocumentsResource\Pages\Record::route('/{record}')];
    }
}
