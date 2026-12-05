<?php

namespace App\Services;

use App\Models\BusinessEvent;
use App\Models\QuotationDocumentLine;
use App\Models\WorkOrder;
use App\Models\WorkOrderAllocation;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Webkul\Account\Facades\Account as Accounting;
use Webkul\Account\Models\Account;
use Webkul\Account\Models\Journal;
use Webkul\Account\Models\PaymentMethodLine;
use Webkul\Account\Models\Tax;
use Webkul\Accounting\Models\Bill;
use Webkul\Accounting\Models\Invoice;
use Webkul\Accounting\Models\Payment;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Category;
use Webkul\Product\Models\Product;
use Webkul\Project\Policies\ProgressAccess;
use Webkul\Purchase\Facades\PurchaseOrder as Purchasing;
use Webkul\Purchase\Models\Order;
use Webkul\Purchase\Models\PurchaseOrder;
use Webkul\Sale\Facades\SaleOrder as Sales;
use Webkul\Sale\Models\OrderLine;
use Webkul\Sale\Models\Quotation;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Currency;
use Webkul\Support\Models\UOM;

class NativeFinance
{
    public const TITLES = ['quotations' => 'Quotation', 'purchase-orders' => 'Purchase order', 'invoices' => 'Customer invoice', 'bills' => 'Vendor bill', 'payments' => 'Money In', 'vendor-payments' => 'Money Out', 'items' => 'Item'];

    public function model(string $kind): string
    {
        return match ($kind) {
            'quotations' => Quotation::class, 'purchase-orders' => PurchaseOrder::class, 'invoices' => Invoice::class, 'bills' => Bill::class, 'payments', 'vendor-payments' => Payment::class, 'items' => Product::class, default => abort(404)
        };
    }

    public function available(User $user, string $kind): bool
    {
        return $user->is_active && app(BusinessWorkspace::class)->section($user, 'finance', $kind)['state'] === 'available';
    }

    public function query(User $user, string $kind): Builder
    {
        $ids = app(NativeHr::class)->companyIds($user);
        $query = $this->model($kind)::query()->where(fn ($q) => $q->whereIn('company_id', $ids)->when($kind === 'items', fn ($shared) => $shared->orWhereNull('company_id')));

        return match ($kind) {
            'invoices' => $query->where('move_type', 'out_invoice'), 'bills' => $query->where('move_type', 'in_invoice'), 'payments' => $query->where('partner_type', 'customer')->where('payment_type', 'inbound'), 'vendor-payments' => $query->where('partner_type', 'supplier')->where('payment_type', 'outbound'), default => $query
        };
    }

    public function record(User $user, string $kind, int $id, bool $lock = false): Model
    {
        abort_unless($this->available($user, $kind), 403);
        $row = $this->query($user, $kind)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        Gate::forUser($user)->authorize('view', $row);

        return $row;
    }

    public function form(User $user, string $kind, int $companyId, ?int $orderId = null): array
    {
        abort_unless($this->available($user, $kind), 403);
        $company = app(FinanceDocuments::class)->company($user, $companyId);
        $shared = fn (string $class) => $class::query()->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'));
        $options = fn ($q, array $fields = []) => $q->orderBy('name')->get(['id', 'name', ...$fields])->toArray();
        $journals = Journal::query()->where('company_id', $companyId)->whereIn('type', in_array($kind, ['payments', 'vendor-payments'], true) ? ['bank', 'cash'] : [$kind === 'bills' ? 'purchase' : 'sale']);
        $lookups = ['companies' => $user->allowedCompanies()->whereKey(app(NativeHr::class)->companyIds($user))->get(['companies.id', 'companies.name'])->toArray(),
            'partners'          => $kind === 'items' ? [] : $options($shared(Partner::class)),
            'currencies'        => $options(Currency::query()->when($kind === 'quotations', fn ($q) => $q->whereKey($company->currency_id))), 'items' => $options($shared(Product::class)->where($kind === 'purchase-orders' || $kind === 'bills' ? 'enable_purchase' : 'enable_sales', true), ['price', 'cost', 'uom_id']),
            'taxes'             => $options(Tax::query()->where('company_id', $companyId)->where('is_active', true)->where('type_tax_use', in_array($kind, ['purchase-orders', 'bills'], true) ? 'purchase' : 'sale'), ['amount']),
            'journals'          => $options($journals), 'accounts' => $options(Account::query()->whereHas('companies', fn ($q) => $q->whereKey($companyId))->where('deprecated', false)->whereIn('account_type', $kind === 'bills' ? Account::expenseTypes() : Account::incomeTypes())),
            'methods'           => PaymentMethodLine::query()->whereHas('journal', fn ($q) => $q->where('company_id', $companyId)->whereIn('type', ['bank', 'cash']))->whereHas('paymentMethod', fn ($q) => $q->where('payment_type', $kind === 'vendor-payments' ? 'outbound' : 'inbound'))->get(['id', 'name', 'journal_id'])->toArray(),
            'projects'          => app(ProgressAccess::class)->projects($user)->where('company_id', $companyId)->get(['id', 'name'])->toArray(),
            'work_orders'       => $kind === 'purchase-orders' ? app(WorkOrderPurchasing::class)->options($user, $companyId, $orderId) : [],
            'uoms'              => $options(UOM::query()), 'categories' => $options(Category::query())];
        $config = app(FinanceDocuments::class)->snapshot($company);
        $class = $this->model($kind);

        return ['title' => self::TITLES[$kind], 'can_create' => $user->can('create', $class) && $user->can('view', new $class), 'lookups' => $lookups, 'defaults' => ['company_id' => $companyId, 'currency_id' => $company->currency_id, 'date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(), 'terms' => $config[$kind === 'purchase-orders' ? 'po_terms' : 'invoice_terms'], 'lines' => [], 'type' => 'goods', 'enable_purchase' => true, 'enable_sales' => true]];
    }

    public function listing(User $user, string $kind, array $filters): array
    {
        abort_unless($this->available($user, $kind), 403);
        $query = $this->query($user, $kind);
        if ($kind !== 'items' && filled($filters['state'] ?? null) && $filters['state'] !== 'all') {
            $query->where('state', $filters['state']);
        }
        if (filled($filters['search'] ?? null)) {
            $query->whereLike('name', '%'.$filters['search'].'%');
        }
        $page = $query->with($kind === 'items' ? ['company'] : ['company', 'partner', 'currency'])->orderByDesc('id')->simplePaginate(20, ['*'], 'page', $filters['page'] ?? 1);
        $rows = $page->getCollection()->filter(fn ($row) => $user->can('view', $row))->map(function ($row) use ($kind): array {
            $po = $kind === 'purchase-orders';
            $cells = $kind === 'items' ? [$row->name, $row->reference, $row->type?->value, $row->company?->name, (string) $row->getRawOriginal('price')] : [$row->name, $row->partner?->name, $row->company?->name, substr((string) $row->getRawOriginal($po ? 'ordered_at' : ($kind === 'quotations' ? 'date_order' : (in_array($kind, ['payments', 'vendor-payments'], true) ? 'date' : 'invoice_date'))), 0, 10), $this->state($row), (string) $row->getRawOriginal($po ? 'total_amount' : (in_array($kind, ['payments', 'vendor-payments'], true) ? 'amount' : 'amount_total')).' '.$row->currency?->name];

            return ['id' => $row->id, 'native' => true, 'url' => null, 'cells' => array_map(fn ($value) => filled($value) ? (string) $value : '—', $cells)];
        })->values();

        return ['columns' => $kind === 'items' ? ['Item', 'Reference', 'Type', 'Company', 'Sale price'] : ['Reference', in_array($kind, ['purchase-orders', 'bills', 'vendor-payments'], true) ? 'Vendor / Payee' : 'Customer', 'Company', 'Date', 'Status', 'Amount'], 'rows' => $rows, 'page' => $page->currentPage(), 'has_next' => $page->hasMorePages()];
    }

    public function state(Model $record): string
    {
        return $record->state instanceof BackedEnum ? $record->state->value : (string) $record->state;
    }

    public function editable(User $user, string $kind, Model $record): bool
    {
        $confirmedEditable = $kind === 'purchase-orders' && $this->state($record) === 'purchase'
            && (! Schema::hasTable('purchases_order_operations') || ! $record->getConnection()->table('purchases_order_operations')->where('purchase_order_id', $record->id)->exists()) && ! $record->bills()->exists() && ! $record->accountMoves()->exists()
            && ! $record->lines->contains(fn ($line) => (float) $line->qty_received > 0 || (float) $line->qty_invoiced > 0);

        return ! ($kind === 'quotations' && (QuotationDocumentLine::where('quotation_id', $record->id)->exists() || $record->accountMoves()->exists())) && $record->company_id && $user->can('update', $record) && ($kind === 'items' || in_array($this->state($record), ['draft', 'sent'], true) || $confirmedEditable);
    }

    public function canConfirm(User $user, string $kind, Model $row): bool
    {
        return ! in_array($kind, ['items', 'quotations'], true) && ($this->editable($user, $kind, $row) || ($kind === 'purchase-orders' && $this->state($row) === 'to_approve' && $user->can('update', $row) && Purchasing::canUserApprove($user)));
    }

    public function canCancel(User $user, string $kind, Model $row): bool
    {
        if (! $row->company_id || ! $user->can('update', $row)) {
            return false;
        }
        if ($kind === 'purchase-orders') {
            return in_array($this->state($row), ['draft', 'sent', 'to_approve'], true);
        }
        if ($kind !== 'invoices' || $this->state($row) !== 'posted') {
            return false;
        }

        return $row->getRawOriginal('payment_state') === 'not_paid'
            && ! $row->inalterable_hash && ! $row->secure_sequence_number && ! $row->journal?->restrict_mode_hash_table
            && ! $row->matchedPayments()->exists()
            && ! $row->lines()->where(fn ($query) => $query->whereHas('matchedDebits')->orWhereHas('matchedCredits'))->exists()
            && ! $row->newQuery()->where('reversed_entry_id', $row->id)->whereIn('state', ['draft', 'posted'])->exists()
            && $row->currency->isZero((float) $row->amount_total - (float) $row->amount_residual);
    }

    public function detail(User $user, string $kind, Model $row): array
    {
        $po = $kind === 'purchase-orders';
        $quote = $kind === 'quotations';
        $emailDelivery = $po ? app(PurchaseOrderEmails::class)->status($row->id) : null;
        $values = ['company_id' => $row->company_id];
        if ($kind === 'items') {
            $values += $row->only(['name', 'reference', 'description', 'price', 'cost', 'category_id', 'uom_id', 'uom_po_id', 'enable_sales', 'enable_purchase']);
            $values['type'] = $row->type?->value;
        } elseif (in_array($kind, ['payments', 'vendor-payments'], true)) {
            $values += $row->only(['partner_id', 'currency_id', 'journal_id', 'payment_method_line_id', 'amount']);
            $values['date'] = substr((string) $row->getRawOriginal('date'), 0, 10);
            $values['reference'] = $row->memo;
        } else {
            $values += $row->only(['partner_id', 'currency_id', 'journal_id']);
            $values['date'] = substr((string) $row->getRawOriginal($po ? 'ordered_at' : ($quote ? 'date_order' : 'invoice_date')), 0, 10);
            $values['due_date'] = substr((string) $row->getRawOriginal($po ? 'planned_at' : ($quote ? 'validity_date' : 'invoice_date_due')), 0, 10);
            $values['reference'] = $row->{$po ? 'partner_reference' : ($quote ? 'client_order_ref' : 'reference')};
            $values['terms'] = $row->{$po ? 'description' : ($quote ? 'note' : 'narration')};
            $lines = $po || $quote ? $row->lines : $row->invoiceLines;
            $sources = QuotationDocumentLine::where('kind', $kind)->where('document_id', $row->id)->get()->keyBy('document_line_id');
            $allocations = $po ? WorkOrderAllocation::query()->with('version')->where('order_id', $row->id)->get()->keyBy('order_line_id') : collect();
            if ($po) {
                $values['work_order_id'] = $row->work_order_id;
                $values['work_order_version_id'] = $allocations->first()?->version_id;
            }
            $values['lines'] = $lines->map(fn ($line) => [...($po ? ['expected_arrival' => substr((string) $line->getRawOriginal('planned_at'), 0, 10), 'work_order_line_key' => $allocations->get($line->id)?->source_key, 'work_order_route' => app(WorkOrderPurchasing::class)->sourceLabel($allocations->get($line->id))] : []), 'quotation_line_id' => $quote ? $line->id : $sources->get($line->id)?->quotation_line_id, 'source_quotation' => $sources->get($line->id)?->snapshot['reference'] ?? null, 'item_id' => $line->product_id, 'description' => $line->name, 'quantity' => (string) $line->{$po ? 'product_qty' : ($quote ? 'product_uom_qty' : 'quantity')}, 'unit_price' => (string) $line->{$po ? 'price_unit' : 'price_unit'}, 'discount' => (string) ($line->discount ?? 0), 'account_id' => $line->account_id, 'tax_ids' => $line->taxes->pluck('id')->all()])->all();
        }

        $deposit = null;
        if ($kind === 'invoices') {
            $values['deposit_percent'] = $row->v2_deposit_percent;
            $values['project_id'] = $row->v2_project_id;
            if ($row->v2_deposit_percent !== null) {
                $amount = $row->currency->round((float) $row->amount_total * (float) $row->v2_deposit_percent / 100);
                $deposit = ['percent' => $row->v2_deposit_percent, 'amount' => $amount, 'remaining' => $row->currency->round((float) $row->amount_total - $amount)];
            }
        }

        return ['cancellation' => $kind === 'invoices' && $this->state($row) === 'cancel' ? BusinessEvent::query()->where('kind', 'finance-invoices')->where('record_id', $row->id)->where('company_id', $row->company_id)->where('action', 'cancelled')->latest('id')->first()?->changes : null, 'deposit' => $deposit, 'id' => $row->id, 'kind' => $kind, 'title' => self::TITLES[$kind], 'name' => $row->name, 'state' => $kind === 'items' ? 'Active' : $this->state($row), 'values' => $values, 'work_order' => $po && $row->work_order_id ? ['reference' => WorkOrder::findOrFail($row->work_order_id)->reference, 'versions' => $allocations->pluck('version.number')->unique()->values()->all()] : null, 'revision' => $this->revision($row), 'can_edit' => $this->editable($user, $kind, $row), 'can_confirm' => $this->canConfirm($user, $kind, $row), 'total' => (string) ($row->{$po ? 'total_amount' : (in_array($kind, ['payments', 'vendor-payments'], true) ? 'amount' : 'amount_total')} ?? ''), 'currency' => $row->currency?->name, 'can_cancel' => $this->canCancel($user, $kind, $row), 'can_print' => ! in_array($kind, ['items', 'payments', 'vendor-payments'], true), 'can_convert' => $quote && in_array($this->state($row), ['draft', 'sent', 'sale'], true), 'linked_documents' => $quote ? $this->quotationDocuments($user, $row->id) : [], 'email_delivery' => $emailDelivery, 'can_retry_email' => $po && $emailDelivery && ! in_array($emailDelivery['status'], ['sent', 'sending'], true) && $user->can('update', $row) && in_array($this->state($row), ['purchase', 'done'], true)];
    }

    public function revision(Model $row): string
    {
        $lines = method_exists($row, 'lines') ? $row->lines()->with('taxes')->get()->toArray() : [];

        return hash('sha256', json_encode([$row->getRawOriginal(), $lines, QuotationDocumentLine::where('kind', $row instanceof Quotation ? 'quotations' : ($row instanceof Order ? 'purchase-orders' : 'invoices'))->where('document_id', $row->id)->get()->toArray(), $row instanceof Order ? WorkOrderAllocation::where('order_id', $row->id)->get()->toArray() : []], JSON_THROW_ON_ERROR));
    }

    private function validOption(array $options, mixed $id, string $field): void
    {
        if (! collect($options)->contains(fn ($option) => (string) $option['id'] === (string) $id)) {
            throw ValidationException::withMessages([$field => 'Choose an available option for this company.']);
        }
    }

    public function save(User $user, string $kind, array $input, ?int $id = null): Model
    {
        return app(WorkOrderPurchasing::class)->run(fn () => $this->persist($user, $kind, $input, $id));
    }

    private function persist(User $user, string $kind, array $input, ?int $id = null): Model
    {
        abort_unless($this->available($user, $kind), 403);
        $class = $this->model($kind);

        return (new $class)->getConnection()->transaction(function () use ($user, $kind, $input, $id, $class): Model {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->available($user, $kind), 403);
            $company = app(FinanceDocuments::class)->company($user, (int) $input['values']['company_id'], true);
            $hash = hash('sha256', json_encode($input['values']));
            if (! $id && $event = BusinessEvent::query()->where('actor_id', $user->id)->where('request_id', $input['request_id'])->first()) {
                abort_unless($event->kind === 'finance-'.$kind && $event->payload_hash === $hash, 409, 'This submission key was used for different data.');

                return $this->record($user, $kind, $event->record_id);
            }
            $row = $id ? $this->record($user, $kind, $id, true) : new $class;
            if ($id) {
                abort_unless((int) $row->company_id === $company->id, 422, 'A saved record cannot change company.');
                abort_unless($this->editable($user, $kind, $row), 403, 'This record cannot be edited. Confirmed POs with receipts or bills require a controlled amendment.');
                abort_unless(hash_equals($this->revision($row), $input['revision']), 409, 'This record changed. Reopen it before saving.');
            } else {
                Gate::forUser($user)->authorize('create', $class);
                Gate::forUser($user)->authorize('view', $row);
            }
            $data = $input['values'];
            $form = $this->form($user, $kind, $company->id, $kind === 'purchase-orders' ? $id : null);
            $workAllocations = $kind === 'purchase-orders' ? app(WorkOrderPurchasing::class)->prepare($user, $data, $id ? $row : null) : [];
            if ($kind === 'items') {
                $this->validOption($form['lookups']['categories'], $data['category_id'], 'values.category_id');
                foreach (['uom_id', 'uom_po_id'] as $field) {
                    $this->validOption($form['lookups']['uoms'], $data[$field], 'values.'.$field);
                }
                abort_unless(UOM::findOrFail($data['uom_id'])->category_id === UOM::findOrFail($data['uom_po_id'])->category_id, 422, 'Purchase and sales units must use the same unit category.');
                $row->fill($data);
            } else {
                $this->validOption($form['lookups']['partners'], $data['partner_id'], 'values.partner_id');
                $this->validOption($form['lookups']['currencies'], $data['currency_id'], 'values.currency_id');
                $po = $kind === 'purchase-orders';
                $values = ['company_id' => $company->id, 'partner_id' => $data['partner_id'], 'currency_id' => $data['currency_id']];
                if (in_array($kind, ['payments', 'vendor-payments'], true)) {
                    $this->validOption($form['lookups']['journals'], $data['journal_id'], 'values.journal_id');
                    $this->validOption(array_filter($form['lookups']['methods'], fn ($m) => $m['journal_id'] == $data['journal_id']), $data['payment_method_line_id'], 'values.payment_method_line_id');
                    $values += ['journal_id' => $data['journal_id'], 'payment_method_line_id' => $data['payment_method_line_id'], 'amount' => $data['amount'], 'date' => $data['date'], 'memo' => $data['reference'] ?? null, 'payment_type' => $kind === 'vendor-payments' ? 'outbound' : 'inbound', 'partner_type' => $kind === 'vendor-payments' ? 'supplier' : 'customer', 'state' => 'draft'];
                } elseif ($kind === 'quotations') {
                    $values += ['date_order' => $data['date'], 'validity_date' => $data['due_date'] ?? null, 'client_order_ref' => $data['reference'] ?? null, 'note' => $data['terms'] ?? null];
                    if (! $id) {
                        $values += ['state' => 'draft', 'creator_id' => $user->id, 'user_id' => $user->id];
                    }
                } elseif ($po) {
                    $values += ['work_order_id' => $data['work_order_id'] ?? null, 'ordered_at' => $data['date'], 'planned_at' => $data['due_date'] ?? null, 'partner_reference' => $data['reference'] ?? null, 'description' => $data['terms'] ?? null, 'user_id' => $user->id];
                    if (! $id) {
                        $values += ['state' => 'draft', 'creator_id' => $user->id, 'name' => app(FinanceDocuments::class)->next($company, 'po', $data['date'])];
                    }
                } else {
                    $this->validOption($form['lookups']['journals'], $data['journal_id'], 'values.journal_id');
                    $values += ['journal_id' => $data['journal_id'], 'date' => $data['date'], 'invoice_date' => $data['date'], 'invoice_date_due' => $data['due_date'] ?? $data['date'], 'reference' => $data['reference'] ?? null, 'narration' => $data['terms'] ?? null, 'move_type' => $kind === 'invoices' ? 'out_invoice' : 'in_invoice'];
                    if (! $id) {
                        $values += ['state' => 'draft', 'name' => $kind === 'invoices' ? app(FinanceDocuments::class)->next($company, 'invoice', $data['date']) : null];
                    }
                }
                if ($kind === 'invoices') {
                    $values['v2_deposit_percent'] = $data['deposit_percent'] ?? null;
                    if (filled($data['project_id'] ?? null)) {
                        $this->validOption($form['lookups']['projects'], $data['project_id'], 'values.project_id');
                    }
                    $values['v2_project_id'] = $data['project_id'] ?? null;
                }
                $row->fill($values);
            }
            $row->save();
            if (! in_array($kind, ['items', 'payments', 'vendor-payments'], true)) {
                $po = $kind === 'purchase-orders';
                if ($id) {
                    $existing = $po || $kind === 'quotations' ? $row->lines : $row->invoiceLines;
                    QuotationDocumentLine::where('kind', $kind)->where('document_id', $row->id)->delete();
                    abort_if($existing->contains(fn ($line) => filled($line->display_type) && ($line->display_type instanceof BackedEnum ? $line->display_type->value : $line->display_type) !== 'product'), 422, 'This document contains section or note lines that require an extended editor. Its existing data has been preserved.');
                    foreach ($existing as $line) {
                        $line->taxes()->detach();
                        $line->delete();
                    }
                }
                foreach ($data['lines'] as $index => $line) {
                    $this->validOption($form['lookups']['items'], $line['item_id'], 'values.lines.'.$index.'.item_id');
                    $item = Product::query()->findOrFail($line['item_id']);
                    foreach ($line['tax_ids'] ?? [] as $tax) {
                        $this->validOption($form['lookups']['taxes'], $tax, 'values.lines.'.$index.'.tax_ids');
                    }
                    $attributes = ['product_id' => $item->id, 'name' => $line['description'], 'price_unit' => $line['unit_price'], 'discount' => $line['discount'] ?? 0, 'company_id' => $company->id, 'currency_id' => $data['currency_id'], 'partner_id' => $data['partner_id'], 'uom_id' => $item->uom_id];
                    if ($kind === 'quotations') {
                        unset($attributes['partner_id'], $attributes['uom_id']);
                        $attributes += ['order_partner_id' => $data['partner_id'], 'product_uom_id' => $item->uom_id, 'product_uom_qty' => $line['quantity'], 'product_qty' => $line['quantity']];
                        $saved = $row->lines()->create($attributes);
                    } elseif ($po) {
                        $attributes += ['product_qty' => $line['quantity'], 'product_uom_qty' => $line['quantity'], 'planned_at' => $line['expected_arrival'] ?? $data['due_date'] ?? $data['date']];
                        $saved = $row->lines()->create($attributes);
                    } else {
                        $this->validOption($form['lookups']['accounts'], $line['account_id'], 'values.lines.'.$index.'.account_id');
                        $attributes += ['quantity' => $line['quantity'], 'account_id' => $line['account_id'], 'display_type' => 'product', 'journal_id' => $data['journal_id']];
                        $saved = $row->invoiceLines()->create($attributes);
                    }
                    if ($po && isset($workAllocations[$index])) {
                        WorkOrderAllocation::create([...$workAllocations[$index], 'order_id' => $row->id, 'order_line_id' => $saved->id]);
                    }
                    $saved->taxes()->sync($line['tax_ids'] ?? []);
                    if (in_array($kind, ['invoices', 'purchase-orders'], true) && filled($line['quotation_line_id'] ?? null)) {
                        $this->linkQuotationLine($user, $kind, $row, $saved, (int) $line['quotation_line_id']);
                    }
                }
                $row = $kind === 'quotations' ? Sales::computeSaleOrder($row->fresh()) : ($po ? Purchasing::computePurchaseOrder($row->fresh()) : Accounting::computeAccountMove($row->fresh()));
            }
            $this->audit($user, $kind, $row, $id ? 'updated' : 'created', ['values' => $this->detail($user, $kind, $row)['values'], 'document' => app(FinanceDocuments::class)->snapshot($company)], $id ? null : $input['request_id'], $hash);

            return $row->fresh();
        });
    }

    public function confirm(User $user, string $kind, int $id, string $revision): Model
    {
        return app(WorkOrderPurchasing::class)->run(fn () => $this->confirmRecord($user, $kind, $id, $revision));
    }

    private function confirmRecord(User $user, string $kind, int $id, string $revision): Model
    {
        return (new BusinessEvent)->getConnection()->transaction(function () use ($user, $kind, $id, $revision): Model {
            $visible = $this->record($user, $kind, $id);
            app(FinanceDocuments::class)->company($user, $visible->company_id, true);
            $row = $this->record($user, $kind, $id, true);
            abort_unless($this->canConfirm($user, $kind, $row), 403);
            abort_unless(hash_equals($this->revision($row), $revision), 409, 'This record changed. Reopen it before confirming.');
            if ($kind === 'purchase-orders') {
                abort_unless($row->lines()->exists(), 422, 'Add at least one item.');
                app(WorkOrderPurchasing::class)->assertExisting($user, $row);
                $row = Purchasing::confirmPurchaseOrder($row);
            } elseif (in_array($kind, ['payments', 'vendor-payments'], true)) {
                $row = Accounting::postPayment($row);
                if (! $row->move_id) {
                    $row->generateJournalEntry();
                    $row->refresh();
                }
                Accounting::confirmMove($row->move);
            } else {
                $row = Accounting::confirmMove($row);
            }
            $this->audit($user, $kind, $row, 'confirmed', ['document' => app(FinanceDocuments::class)->snapshot(app(FinanceDocuments::class)->company($user, $row->company_id))]);

            return $row->fresh();
        });
    }

    public function cancel(User $user, int $id, string $revision): Model
    {
        return app(WorkOrderPurchasing::class)->run(fn () => (new BusinessEvent)->getConnection()->transaction(function () use ($user, $id, $revision): Model {
            $visible = $this->record($user, 'purchase-orders', $id);
            app(FinanceDocuments::class)->company($user, $visible->company_id, true);
            $row = $this->record($user, 'purchase-orders', $id, true);
            abort_unless($this->canCancel($user, 'purchase-orders', $row), 403, 'Only unconfirmed POs can be cancelled here.');
            abort_unless(hash_equals($this->revision($row), $revision), 409, 'Reopen the PO before cancelling.');
            if ($row->work_order_id) {
                WorkOrder::whereKey($row->work_order_id)->lockForUpdate()->firstOrFail();
            }
            $row = Purchasing::cancelPurchaseOrder($row);
            $this->audit($user, 'purchase-orders', $row, 'cancelled', ['work_order_id' => $row->work_order_id]);

            return $row->fresh();
        }));
    }

    public function cancelInvoice(User $user, int $id, string $revision, string $reason): Model
    {
        return (new Invoice)->getConnection()->transaction(function () use ($user, $id, $revision, $reason): Model {
            $visible = $this->record($user, 'invoices', $id);
            app(FinanceDocuments::class)->company($user, $visible->company_id, true);
            $row = $this->record($user, 'invoices', $id, true);
            Gate::forUser($user)->authorize('update', $row);
            abort_unless(hash_equals($this->revision($row), $revision), 409, 'Reopen the invoice before cancelling.');
            $row->lines()->lockForUpdate()->get();
            abort_unless($this->canCancel($user, 'invoices', $row), 422, 'Only unpaid, unreconciled posted invoices without accounting locks or reversals can be cancelled here.');
            $row = Accounting::cancelMove($row);
            $this->audit($user, 'invoices', $row, 'cancelled', ['reason' => $reason]);

            return $row->fresh();
        });
    }

    private function linkQuotationLine(User $user, string $kind, Model $document, Model $line, int $sourceId): void
    {
        abort_unless($this->available($user, 'quotations'), 403);
        $source = OrderLine::query()->findOrFail($sourceId);
        $quote = $this->record($user, 'quotations', $source->order_id, true);
        abort_unless(in_array($this->state($quote), ['draft', 'sent', 'sale'], true), 422, 'This quotation is not available for reuse.');
        abort_unless((int) $quote->company_id === (int) $document->company_id && (int) $quote->currency_id === (int) $document->currency_id, 422, 'Quotation company and currency must match.');
        abort_unless((int) $source->product_id === (int) $line->product_id && (int) $source->product_uom_id === (int) $line->uom_id, 422, 'The linked item and base unit must match the quotation.');
        abort_if($kind === 'invoices' && (int) $quote->partner_id !== (int) $document->partner_id, 422, 'The invoice customer must match the quotation.');
        QuotationDocumentLine::create(['quotation_id' => $quote->id, 'quotation_line_id' => $source->id, 'kind' => $kind, 'document_id' => $document->id, 'document_line_id' => $line->id, 'snapshot' => ['reference' => $quote->name, 'item_id' => $source->product_id, 'unit_id' => $source->product_uom_id, 'description' => $source->name, 'quantity' => $source->product_uom_qty, 'unit_price' => $source->price_unit]]);
        if ($kind === 'invoices') {
            $quote->accountMoves()->syncWithoutDetaching([$document->id]);
            $source->accountMoveLines()->syncWithoutDetaching([$line->id]);
        }
    }

    private function quotationDocuments(User $user, int $id): array
    {
        return QuotationDocumentLine::where('quotation_id', $id)->get()->unique(fn ($link) => $link->kind.':'.$link->document_id)->filter(fn ($link) => $this->available($user, $link->kind))->map(function ($link) use ($user): ?array {
            $row = $this->query($user, $link->kind)->find($link->document_id);

            return $row && $user->can('view', $row) ? ['kind' => $link->kind, 'id' => $row->id, 'name' => $row->name] : null;
        })->filter()->values()->all();
    }

    private function audit(User $user, string $kind, Model $row, string $action, array $changes, ?string $key = null, ?string $hash = null): void
    {
        BusinessEvent::create(['company_id' => $row->company_id, 'actor_id' => $user->id, 'kind' => 'finance-'.$kind, 'record_id' => $row->id, 'action' => $action, 'changes' => $changes, 'request_id' => $key, 'payload_hash' => $hash]);
    }
}
