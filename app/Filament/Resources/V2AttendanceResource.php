<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2WorkflowResource;

class V2AttendanceResource extends V2WorkflowResource
{
    public const KIND = 'attendance';

    protected static ?string $slug = 'v2/people/attendance';

    public static function getModelLabel(): string
    {
        return 'Attendance';
    }

    public static function getPages(): array
    {
        return ['index'=>V2AttendanceResource\Pages\ListRecords::route('/'), 'create'=>V2AttendanceResource\Pages\Record::route('/create'), 'view'=>V2AttendanceResource\Pages\Record::route('/{record}')];
    }
}
