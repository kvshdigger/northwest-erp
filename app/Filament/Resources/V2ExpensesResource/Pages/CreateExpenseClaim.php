<?php

namespace App\Filament\Resources\V2ExpensesResource\Pages;

use App\Filament\Resources\V2ExpensesResource;
use App\Services\HrWorkflows;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CreateExpenseClaim extends CreateRecord
{
    protected static string $resource = V2ExpensesResource::class;

    protected static string $layout = 'finance.invoice-workspace';

    protected static bool $canCreateAnother = false;

    public function form(Schema $schema): Schema
    {
        $form = app(HrWorkflows::class)->form(auth()->user(), 'expenses', false);

        return $schema->components([
            Section::make('General')->icon('heroicon-o-document-text')->columns(2)->schema([
                Hidden::make('request_id')->default(fn () =>(string) Str::uuid()),
                Select::make('company_id')->label('Company')->options(collect($form['lookups']['company_id'])->pluck('name', 'id'))->default($form['defaults']['company_id'])->live()->required(),
                Select::make('employee_id')->label('Employee')->options(fn (Get $get) =>collect($form['lookups']['employee_id'])->where('company_id', $get('company_id'))->pluck('name', 'id'))->default($form['defaults']['employee_id'])->searchable()->required(),
                TextInput::make('title')->label('Expense Description')->maxLength(255)->required(),
                DatePicker::make('date')->label('Expense Date')->default(fn () =>now('Asia/Kuala_Lumpur')->toDateString())->required(),
                TextInput::make('amount')->label('Amount (Company Currency)')->numeric()->gt(0)->maxValue(1000000)->required(),
                Select::make('project_id')->label('Project')->placeholder('Company / Overhead')->options(fn (Get $get) =>collect($form['lookups']['project_id'])->where('company_id', $get('company_id'))->pluck('name', 'id'))->searchable(),
                Textarea::make('notes')->label('Business Purpose')->maxLength(2000)->required()->columnSpanFull(),
            ]),
            Section::make('Receipt')->icon('heroicon-o-paper-clip')->schema([FileUpload::make('attachment')->label('Receipt')->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240)->required()]),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $attachment = $data['attachment'];
        $requestId = $data['request_id'];
        unset($data['attachment'],$data['request_id']);

        return app(HrWorkflows::class)->create(auth()->user(), 'expenses', $data, $requestId, $attachment);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record'=>$this->record]);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Submit Claim');
    }
}
