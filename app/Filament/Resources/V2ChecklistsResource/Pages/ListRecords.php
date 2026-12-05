<?php

namespace App\Filament\Resources\V2ChecklistsResource\Pages;

use App\Filament\Resources\V2ChecklistsResource;
use App\Filament\Support\ListV2WorkflowRecords;

class ListRecords extends ListV2WorkflowRecords
{
    protected static string $resource = V2ChecklistsResource::class;
}
