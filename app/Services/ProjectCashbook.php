<?php

namespace App\Services;

use App\Models\BusinessEvent;
use App\Models\CashbookClassification;
use App\Models\CashbookMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Webkul\Account\Facades\Account as Accounting;
use Webkul\Account\Models\Account;
use Webkul\Account\Models\Journal;
use Webkul\Account\Models\MoveLine;
use Webkul\Accounting\Models\JournalEntry;
use Webkul\Project\Models\Project;
use Webkul\Project\Policies\ProgressAccess;
use Webkul\Security\Models\User;

class ProjectCashbook
{
    public const CATEGORIES = ['Materials', 'Subcontractors', 'Labour', 'Equipment & Rental', 'Transport & Fuel', 'Client Entertainment', 'Site Expenses', 'Office & Overhead', 'Utilities', 'Professional Fees', 'Customer Receipt', 'Supplier Payment', 'Other'];

    public function available(User $user): bool
    {
        return app(NativeFinance::class)->available($user, 'payments');
    }

    public function canWrite(User $user): bool
    {
        return $this->available($user) && $user->can('create', JournalEntry::class);
    }

    public function journals(User $user): Builder
    {
        return Journal::query()->whereIn('company_id', app(NativeHr::class)->companyIds($user))->whereIn('type', ['bank', 'cash'])->whereNotNull('default_account_id');
    }

    public function projects(User $user): Builder
    {
        return app(ProgressAccess::class)->projects($user)->whereIn('company_id', app(NativeHr::class)->companyIds($user));
    }

    public function query(User $user): Builder
    {
        abort_unless($this->available($user), 403);

        return CashbookMovement::query()->whereIn('company_id', app(NativeHr::class)->companyIds($user))
            ->whereIn('account_id', $this->journals($user)->select('default_account_id'))
            ->whereHas('move', fn ($q) =>$q->where('state', 'posted'))
            ->with(['move', 'journal', 'company.currency', 'classification.project', 'partner', 'move.originPayment.invoices']);
    }

    public function projectLabel(CashbookMovement $line): string
    {
        if ($line->classification) {
            return $line->classification->project?->name ?? 'Company / Overhead';
        }
        $invoices = $line->move?->originPayment?->invoices ?? collect();
        if ($invoices->contains(fn ($i) =>! $i->v2_project_id)) {
            return 'Unallocated';
        }
        $projects = $invoices->pluck('v2_project_id')->filter()->unique();
        if ($projects->count() === 1) {
            return Project::where('company_id', $line->company_id)->find($projects->first())?->name ?? 'Unallocated';
        }

        return $projects->count() > 1 ? 'Multiple projects — allocation required' : 'Unallocated';
    }

    public function runningBalance(User $user, CashbookMovement $line): string
    {
        return (string) $this->query($user)->where('company_id', $line->company_id)->where('account_id', $line->account_id)->where(fn ($q) =>$q->where('date', '<', $line->date)->orWhere(fn ($q) =>$q->whereDate('date', $line->date)->where('id', '<=', $line->id)))->sum('balance');
    }

    public function classify(User $user, int $lineId, array $data): void
    {
        abort_unless($this->canWrite($user), 403);
        $line = $this->query($user)->findOrFail($lineId);
        $this->project($user, $line->company_id, $data['project_id'] ?? null);
        if ($line->classification?->claim_id) {
            $claim = app(HrWorkflows::class)->record($user, 'expenses', $line->classification->claim_id);
            abort_unless((int) ($data['project_id'] ?? 0) === (int) ($claim->data['project_id'] ?? 0), 422, 'Use the approved claim project.');
        }
        abort_unless(in_array($data['category'], self::CATEGORIES, true), 422);
        CashbookClassification::updateOrCreate(['move_line_id'=>$line->id], ['company_id'=>$line->company_id, 'project_id'=>$data['project_id'] ?? null, 'category'=>$data['category'], 'creator_id'=>$user->id]);
        BusinessEvent::create(['company_id'=>$line->company_id, 'actor_id'=>$user->id, 'kind'=>'cashbook', 'record_id'=>$line->id, 'action'=>'classified', 'changes'=>$data]);
    }

    private function project(User $user, int $companyId, ?int $projectId): void
    {
        if ($projectId) {
            abort_unless($this->projects($user)->where('company_id', $companyId)->whereKey($projectId)->exists(), 422, 'Choose an accessible project belonging to this company.');
        }
    }

    public function postExpense(User $user, array $data): CashbookMovement
    {
        abort_unless($this->canWrite($user), 403);

        return (new CashbookClassification)->getConnection()->transaction(function () use ($user, $data) {
            ksort($data);
            $fingerprint = hash('sha256', json_encode($data));
            $existing = CashbookClassification::where('request_id', $data['request_id'])->first();
            if ($existing) {
                $event = BusinessEvent::where('kind', 'cashbook')->where('action', 'expense-posted')->where('request_id', $data['request_id'])->firstOrFail();
                abort_unless(($event->changes['fingerprint'] ?? null) === $fingerprint, 409, 'This request was already posted with different details.');

                return $this->query($user)->findOrFail($existing->move_line_id);
            }
            $journal = $this->journals($user)->with('company.currency')->lockForUpdate()->findOrFail($data['journal_id']);
            app(FinanceDocuments::class)->company($user, $journal->company_id, true);
            $this->project($user, $journal->company_id, $data['project_id'] ?? null);
            abort_unless((int) $journal->currency_id === 0 || (int) $journal->currency_id === (int) $journal->company->currency_id, 422, 'Use a bank/cash journal in the company currency.');
            if (filled($data['receipt_path'] ?? null)) {
                abort_unless(str_starts_with($data['receipt_path'], 'cashbook-receipts/'.$journal->company_id.'/') && Storage::disk('local')->exists($data['receipt_path']), 422, 'Upload a receipt for this company.');
            }
            $expense = Account::whereHas('companies', fn ($q) =>$q->whereKey($journal->company_id))->whereIn('account_type', Account::expenseTypes())->where('deprecated', false)->findOrFail($data['expense_account_id']);
            $precision = (int) $journal->company->currency->decimal_places;
            try {
                $amount = (string) BigDecimal::of($data['amount'])->toScale($precision, RoundingMode::Unnecessary);
            } catch (\Throwable) {
                throw ValidationException::withMessages(['amount'=>'Use the exact currency precision; no rounding is applied.']);
            }
            abort_unless(BigDecimal::of($amount)->isPositive(), 422);
            abort_unless(in_array($data['category'], self::CATEGORIES, true), 422);
            if ($claimId = $data['claim_id'] ?? null) {
                $claim = app(HrWorkflows::class)->record($user, 'expenses', (int) $claimId, true);
                abort_unless($claim->state === 'approved' && (int) $claim->company_id === (int) $journal->company_id, 422, 'Only an approved claim in this company can be paid.');
                abort_if(CashbookClassification::where('claim_id', $claimId)->exists(), 422, 'This claim already has a cashbook payment.');
                abort_unless((string) BigDecimal::of($amount)->multipliedBy(10 ** $precision)->toScale(0) === (string) $claim->data['amount_minor'], 422, 'The payment must match the approved claim amount.');
                abort_unless((int) ($data['project_id'] ?? 0) === (int) ($claim->data['project_id'] ?? 0), 422, 'Use the approved claim project.');
            }
            $move = JournalEntry::create(['company_id'=>$journal->company_id, 'journal_id'=>$journal->id, 'currency_id'=>$journal->company->currency_id, 'move_type'=>'entry', 'state'=>'draft', 'date'=>$data['date'], 'reference'=>$data['reference'], 'creator_id'=>$user->id]);
            foreach ([[$expense->id, $amount, 0], [$journal->default_account_id, 0, $amount]] as [$account,$debit,$credit]) {
                MoveLine::create(['move_id'=>$move->id, 'account_id'=>$account, 'name'=>$data['description'], 'currency_id'=>$move->currency_id, 'amount_currency'=>(string) BigDecimal::of($debit)->minus($credit), 'balance'=>(string) BigDecimal::of($debit)->minus($credit), 'debit'=>$debit, 'credit'=>$credit, 'display_type'=>'product']);
            }
            Accounting::computeAccountMove($move);
            Accounting::confirmMove($move);
            $line = $this->query($user)->where('move_id', $move->id)->where('account_id', $journal->default_account_id)->firstOrFail();
            CashbookClassification::create(['company_id'=>$journal->company_id, 'move_line_id'=>$line->id, 'project_id'=>$data['project_id'] ?? null, 'claim_id'=>$claimId, 'category'=>$data['category'], 'receipt_path'=>$data['receipt_path'] ?? null, 'request_id'=>$data['request_id'], 'creator_id'=>$user->id]);
            BusinessEvent::create(['company_id'=>$journal->company_id, 'actor_id'=>$user->id, 'kind'=>'cashbook', 'record_id'=>$line->id, 'action'=>'expense-posted', 'request_id'=>$data['request_id'], 'changes'=>['fingerprint'=>$fingerprint, 'amount'=>$amount, 'reference'=>$data['reference'], 'project_id'=>$data['project_id'] ?? null, 'claim_id'=>$claimId]]);

            return $line->refresh();
        });
    }
}
