<?php

namespace App\Filament\Support;

use Filament\Resources\Pages\Page;

class V2ModuleRecord extends Page
{
    protected string $view = 'filament.v2-redirect';

    public function mount(?string $record = null): void
    {
        $resource = static::getResource();
        abort_unless($resource::canAccess(), 403);
        if ($record) {
            abort_unless($resource::canView($resource::getEloquentQuery()->findOrFail($record)), 403);
        }
        $this->redirect($resource::editorUrl($record ? (int) $record : null, str_ends_with(request()->route()->getName(), '.edit')));
    }
}
