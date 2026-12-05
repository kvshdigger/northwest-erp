<?php

namespace App\Filament\Resources\V2ExpensesResource\Pages;

use App\Filament\Resources\V2ExpensesResource;
use App\Filament\Support\ListV2WorkflowRecords;

class ListRecords extends ListV2WorkflowRecords
{
    protected static string $resource = V2ExpensesResource::class;
}
