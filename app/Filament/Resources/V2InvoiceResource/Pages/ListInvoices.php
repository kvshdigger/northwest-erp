<?php

namespace App\Filament\Resources\V2InvoiceResource\Pages;

use App\Filament\Resources\V2InvoiceResource;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\ListInvoices as BaseListInvoices;

class ListInvoices extends BaseListInvoices
{
    protected static string $resource = V2InvoiceResource::class;

    protected static string $layout = 'finance.invoice-workspace';
}
