<?php

namespace App\Filament\Resources\V2InvoiceResource\Pages;

use App\Filament\Resources\V2InvoiceResource;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\EditInvoice as BasePage;

class EditInvoice extends BasePage
{
    protected static string $resource = V2InvoiceResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->redirect(url('/admin/v2/project-progress').'?invoice='.$this->getRecord()->id);
    }
}
