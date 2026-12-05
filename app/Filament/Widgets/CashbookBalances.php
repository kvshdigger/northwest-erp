<?php

namespace App\Filament\Widgets;

use App\Services\ProjectCashbook;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CashbookBalances extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->check() && app(ProjectCashbook::class)->available(auth()->user());
    }

    protected function getStats(): array
    {
        $service = app(ProjectCashbook::class);

        return $service->journals(auth()->user())->with('company.currency')->get()->unique('default_account_id')->map(function ($journal) use ($service) {
            $balance = $service->query(auth()->user())->where('company_id', $journal->company_id)->where('account_id', $journal->default_account_id)->sum('balance');

            return Stat::make($journal->name, $journal->company->currency->name.' '.number_format((float) $balance, $journal->company->currency->decimal_places))->description($journal->company->name.' · All posted movements');
        })->all();
    }
}
