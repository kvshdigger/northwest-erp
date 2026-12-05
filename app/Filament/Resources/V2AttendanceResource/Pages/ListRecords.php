<?php

namespace App\Filament\Resources\V2AttendanceResource\Pages;

use App\Filament\Resources\V2AttendanceResource;
use App\Filament\Support\ListV2WorkflowRecords;

class ListRecords extends ListV2WorkflowRecords
{
    protected static string $resource = V2AttendanceResource::class;
}
