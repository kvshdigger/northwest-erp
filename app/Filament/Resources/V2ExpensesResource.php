<?php

namespace App\Filament\Resources;

use App\Filament\Support\V2WorkflowResource;

class V2ExpensesResource extends V2WorkflowResource
{
    public const KIND = 'expenses';

    protected static ?string $slug = 'v2/people/expenses';

    public static function canCreate(): bool
    {
        return static::canAccess() && static::v2CanCreate();
    }

    public static function getModelLabel(): string
    {
        return 'Expense Claims';
    }

    public static function getPages(): array
    {
        return ['index'=>V2ExpensesResource\Pages\ListRecords::route('/'), 'create'=>V2ExpensesResource\Pages\CreateExpenseClaim::route('/create'), 'view'=>V2ExpensesResource\Pages\ViewExpenseClaim::route('/{record}')];
    }
}
