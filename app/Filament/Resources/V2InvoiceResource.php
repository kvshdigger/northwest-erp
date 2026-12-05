<?php

namespace App\Filament\Resources;

use App\Filament\Resources\V2InvoiceResource\Pages;
use App\Services\NativeFinance;
use App\Services\NativeHr;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Webkul\Accounting\Filament\Clusters\Customers\Resources\InvoiceResource;

class V2InvoiceResource extends InvoiceResource
{
    public const AREA = 'finance';

    public const KIND = 'invoices';

    protected static ?string $slug = 'v2/invoices';

    protected static ?string $cluster = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    public static function canAccess(): bool
    {
        return auth()->check() && config('project-progress.enabled') && app(NativeFinance::class)->available(auth()->user(), 'invoices');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('company_id', app(NativeHr::class)->companyIds(auth()->user()));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListInvoices::route('/'), 'create' => Pages\CreateInvoice::route('/create'), 'view' => Pages\ViewInvoice::route('/{record}'), 'edit' => Pages\EditInvoice::route('/{record}/edit')];
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([Pages\ViewInvoice::class, Pages\EditInvoice::class]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $schema = parent::infolist($schema);

        return $schema->components([...$schema->getComponents(), Section::make('Deposit Request')->visible(fn ($record) => $record->v2_deposit_percent !== null)->schema([
            TextEntry::make('v2_deposit_percent')->label('Deposit (%)'),
            TextEntry::make('deposit_requested')->state(fn ($record) => app(NativeFinance::class)->detail(auth()->user(), 'invoices', $record)['deposit']['amount'] ?? null)->money(fn ($record) => $record->currency->name),
            TextEntry::make('balance_after_deposit')->state(fn ($record) => app(NativeFinance::class)->detail(auth()->user(), 'invoices', $record)['deposit']['remaining'] ?? null)->money(fn ($record) => $record->currency->name),
        ])->columns(3)]);
    }
}
