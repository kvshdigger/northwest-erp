<?php

namespace App\Filament\Resources\V2PayrollResource\Pages;

use App\Filament\Resources\V2PayrollResource;
use App\Filament\Support\ListV2WorkflowRecords;

class ListRecords extends ListV2WorkflowRecords
{
    protected static string $resource = V2PayrollResource::class;
}
