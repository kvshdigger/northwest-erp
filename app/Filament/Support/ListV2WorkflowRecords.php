<?php

namespace App\Filament\Support;

use Webkul\TableViews\Filament\Components\PresetView;

class ListV2WorkflowRecords extends ListV2ModuleRecords
{
    public function getPresetTableViews(): array
    {
        $kind = static::getResource()::KIND;
        $states = $kind === 'compensation' ? ['saved'=>'Saved'] : ($kind === 'checklists' ? ['open'=>'In Progress', 'completed'=>'Completed'] : ['submitted'=>'Awaiting Review', 'approved'=>'Approved', 'rejected'=>'Rejected', 'withdrawn'=>'Withdrawn']);
        if ($kind === 'payroll') {
            $states = ['draft'=>'Draft', ...$states];
        }
        $tabs = [];
        foreach ($states as $state=>$label) {
            $tabs[$state] = PresetView::make($label)->favorite()->icon(match ($state) {
                'approved','completed'=> 'heroicon-o-check-circle','rejected','withdrawn'=>'heroicon-o-x-circle',default=>'heroicon-o-clock'
            })->modifyQueryUsing(fn ($q) =>$q->where('state', $state));
        }

        return $tabs;
    }
}
