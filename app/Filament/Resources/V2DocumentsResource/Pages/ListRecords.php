<?php

namespace App\Filament\Resources\V2DocumentsResource\Pages;

use App\Filament\Resources\V2DocumentsResource;
use App\Filament\Support\ListV2WorkflowRecords;

class ListRecords extends ListV2WorkflowRecords
{
    protected static string $resource = V2DocumentsResource::class;
}
