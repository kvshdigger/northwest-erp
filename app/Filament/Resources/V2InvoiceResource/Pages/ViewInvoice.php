<?php

namespace App\Filament\Resources\V2InvoiceResource\Pages;

use App\Filament\Resources\V2InvoiceResource;
use App\Http\Controllers\NativeFinanceController;
use App\Models\BusinessEvent;
use App\Services\NativeFinance;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Webkul\Account\Filament\Resources\InvoiceResource\Actions as InvoiceActions;
use Webkul\Account\Filament\Resources\InvoiceResource\Pages\ViewInvoice as BaseViewInvoice;
use Webkul\Account\Mail\Invoice\Actions\InvoiceEmail;
use Webkul\Accounting\Filament\Clusters\Customers\Resources\CreditNoteResource;
use Webkul\Accounting\Models\Payment;
use Webkul\Support\Services\EmailService;

class ViewInvoice extends BaseViewInvoice
{
    protected static string $resource = V2InvoiceResource::class;

    protected static string $reverseResource = CreditNoteResource::class;

    protected static string $layout = 'finance.invoice-workspace';

    protected function getHeaderActions(): array
    {
        $actions = [];
        foreach (parent::getHeaderActions() as $action) {
            if ($action instanceof DeleteAction) {
                continue;
            }
            if ($action instanceof InvoiceActions\PreviewAction) {
                $actions[] = Action::make('preview')->label('Preview')->icon('heroicon-o-eye')->url(fn ($record) => url('/admin/v2/project-progress/api/finance/invoices/'.$record->id.'/print'))->openUrlInNewTab();

                continue;
            }
            if ($action instanceof InvoiceActions\PrintAndSendAction) {
                $actions[] = $this->printAndSendAction();

                continue;
            }
            if ($action instanceof InvoiceActions\ResetToDraftAction) {
                $action->name('reset-to-draft')->requiresConfirmation()->modalDescription('Return this unpaid invoice to Draft so it can be edited. Its invoice number is retained.')->visible(fn ($record) => app(NativeFinance::class)->canCancel(auth()->user(), 'invoices', $record));
            }
            $action->authorize(fn ($record) => auth()->user()->is_active && auth()->user()->can('update', $record));
            if ($action instanceof InvoiceActions\PayAction) {
                $action->authorize(fn ($record) => auth()->user()->is_active && auth()->user()->can('update', $record) && auth()->user()->can('create', Payment::class));
            }
            $actions[] = $action;
        }

        $actions[] = Action::make('cancel-invoice')->label('Cancel Invoice')->color('danger')->requiresConfirmation()
            ->visible(fn ($record) => app(NativeFinance::class)->canCancel(auth()->user(), 'invoices', $record))
            ->schema([Hidden::make('revision')->default(fn ($record) => app(NativeFinance::class)->revision($record)), Textarea::make('reason')->required()->maxLength(1000)])
            ->action(function ($record, array $data): void {
                app(NativeFinance::class)->cancelInvoice(auth()->user(), $record->id, $data['revision'], $data['reason']);
                $this->redirect(V2InvoiceResource::getUrl('view', ['record' => $record->id]));
            });

        return $actions;
    }

    protected function printAndSendAction(): Action
    {
        return Action::make('print-and-send')->label('Print & Send')->icon('heroicon-o-envelope')
            ->visible(fn ($record) => in_array($record->getRawOriginal('state'), ['posted', 'cancel'], true))
            ->authorize(fn ($record) => auth()->user()->is_active && auth()->user()->can('update', $record))
            ->modalDescription('Download or preview the invoice PDF, or email it to the customer below. The attached PDF includes the saved terms, bank details and deposit request.')
            ->schema([
                TextInput::make('recipient')->label('Customer Email')->default(fn ($record) => $record->partner?->email)->disabled()->dehydrated(false),
                TextInput::make('subject')->default(fn ($record) => 'Invoice '.$record->name.' — '.$record->company->name)->required()->maxLength(255),
                Textarea::make('message')->default(fn ($record) => 'Dear '.$record->partner->name.",\n\nPlease find attached invoice ".$record->name.".\n\nThank you.")->required()->maxLength(5000)->rows(5),
            ])->modalSubmitActionLabel('Send Invoice')->extraModalFooterActions(fn ($record) => [Action::make('download')->label('Download PDF')->url(url('/admin/v2/project-progress/api/finance/invoices/'.$record->id.'/print?download=1'))->openUrlInNewTab()])
            ->action(function ($record, array $data): void {
                $record = app(NativeFinance::class)->record(auth()->user(), 'invoices', $record->id);
                abort_unless(auth()->user()->can('update', $record) && in_array($record->getRawOriginal('state'), ['posted', 'cancel'], true), 403);
                if (! filter_var($record->partner?->email, FILTER_VALIDATE_EMAIL)) {
                    throw ValidationException::withMessages(['recipient' => 'Add a valid customer email address before sending.']);
                }
                $request = Request::create(url('/admin/v2/project-progress/api/finance/invoices/'.$record->id.'/print'), 'GET', ['download' => 1]);
                $request->setUserResolver(fn () => auth()->user());
                $pdf = app(NativeFinanceController::class)->print($request, 'invoices', $record->id)->getContent();
                app(EmailService::class)->send('accounts::mail/invoice/actions/invoice', InvoiceEmail::class, [
                    'record_name' => $record->name, 'model_name' => 'Invoice', 'subject' => $data['subject'], 'description' => nl2br(e($data['message'])),
                    'to'          => ['address' => $record->partner->email, 'name' => $record->partner->name],
                ], [['data' => $pdf, 'name' => str_replace('/', '-', $record->name).'.pdf', 'mime' => 'application/pdf']]);
                BusinessEvent::create(['company_id' => $record->company_id, 'actor_id' => auth()->id(), 'kind' => 'finance-invoices', 'record_id' => $record->id, 'action' => 'emailed', 'changes' => ['recipient' => $record->partner->email, 'subject' => $data['subject']]]);
                Notification::make()->success()->title('Invoice sent')->send();
            });
    }
}
