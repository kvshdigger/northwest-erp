<?php

namespace App\Filament\Resources\V2VendorsResource\Pages;

use App\Filament\Resources\V2VendorsResource;
use App\Filament\Support\ListV2ModuleRecords;
use Filament\Actions\Action;

class ListRecords extends ListV2ModuleRecords
{
    protected static string $resource = V2VendorsResource::class;

    protected function getHeaderActions(): array
    {
        return [...parent::getHeaderActions(), Action::make('registrations')->label('Registration & Invitations')->url(url('/admin/v2/project-progress').'?module=finance&section=vendors&record=directory')];
    }
}
