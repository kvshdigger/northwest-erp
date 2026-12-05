<?php

namespace App\Filament\Exports;

use App\Models\CashbookMovement;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

class CashbookExporter extends Exporter
{
    protected static ?string $model = CashbookMovement::class;

    public static function getColumns(): array
    {
        return [ExportColumn::make('date'), ExportColumn::make('move.name')->label('Number'), ExportColumn::make('move.reference')->label('Reference'), ExportColumn::make('name')->label('Description'), ExportColumn::make('classification.category')->label('Category'), ExportColumn::make('classification.project.name')->label('Project'), ExportColumn::make('account.name')->label('Bank / Cash'), ExportColumn::make('debit')->label('Money In'), ExportColumn::make('credit')->label('Money Out'), ExportColumn::make('company.currency.name')->label('Currency')];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return number_format($export->successful_rows).' cashbook records exported.';
    }
}
