<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2WorkflowResource;

class V2ChecklistsResource extends V2WorkflowResource
{
    public const KIND = 'checklists';

    protected static ?string $slug = 'v2/people/checklists';

    public static function getModelLabel(): string
    {
        return 'Joining & Leaving';
    }

    public static function getPages(): array
    {
        return ['index'=>V2ChecklistsResource\Pages\ListRecords::route('/'), 'create'=>V2ChecklistsResource\Pages\Record::route('/create'), 'view'=>V2ChecklistsResource\Pages\Record::route('/{record}')];
    }
}
