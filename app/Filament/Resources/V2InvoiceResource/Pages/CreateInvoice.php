<?php

namespace App\Filament\Resources\V2InvoiceResource\Pages;

use App\Filament\Resources\V2InvoiceResource;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\CreateInvoice as BasePage;

class CreateInvoice extends BasePage
{
    protected static string $resource = V2InvoiceResource::class;

    public function mount(): void
    {
        parent::mount();
        $this->redirect(url('/admin/v2/project-progress').'?invoice=new');
    }
}
