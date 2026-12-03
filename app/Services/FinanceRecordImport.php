<?php

namespace App\Services;

use App\Models\BusinessEvent;
use App\Models\WorkOrder;
use App\Models\WorkOrderAllocation;
use App\Models\WorkOrderRoute;
use App\Models\WorkOrderVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Throwable;
use Webkul\Partner\Models\Partner;
use Webkul\Product\Models\Category;
use Webkul\Product\Models\Product;
use Webkul\Project\Models\ProgressRoute;
use Webkul\Project\Models\Project;
use Webkul\Purchase\Models\PurchaseOrder;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Company;
use Webkul\Support\Models\Currency;
use Webkul\Support\Models\UOM;

class FinanceRecordImport
{
    public function run(array $payload, User $actor, string $companyName, string $projectName, bool $dryRun = true, bool $renumberPo = false): array
    {
        Auth::setUser($actor);
        $connection = (new WorkOrder)->getConnection();
        $connection->beginTransaction();
        try {
            $result = Model::withoutEvents(fn () => app(WorkOrderPurchasing::class)->run(fn () => $this->import($payload, $actor, $companyName, $projectName, $renumberPo)));
            $dryRun ? $connection->rollBack() : $connection->commit();

            return $result + ['dry_run' => $dryRun];
        } catch (Throwable $error) {
            $connection->rollBack();
            throw $error;
        }
    }

    private function named(string $class, string $name, ?int $company = null): ?Model
    {
        $query = $class::withoutGlobalScopes()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))]);
        if ($company !== null) {
            $query->where(fn ($q) => $q->where('company_id', $company)->orWhereNull('company_id'));
        }
        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->whereNull((new $class)->getQualifiedDeletedAtColumn());
        }
        $matches = $query->get();
        if ($company !== null && $matches->contains(fn ($row) => (int) $row->company_id === $company)) {
            $matches = $matches->filter(fn ($row) => (int) $row->company_id === $company);
        }
        abort_if($matches->count() > 1, 409, 'Ambiguous existing record: '.$name);

        return $matches->first();
    }

    private function import(array $p, User $actor, string $companyName, string $projectName, bool $renumberPo): array
    {
        $company = $this->named(Company::class, $companyName) ?? abort(422, 'Target company not found.');
        app(FinanceDocuments::class)->company($actor, $company->id, true);
        $project = Project::withoutGlobalScopes()->where('company_id', $company->id)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($projectName))])->sole();
        abort_unless(app(WorkOrders::class)->manage($actor, $project), 403, 'The import actor must have financial and project configuration access.');
        $hash = hash('sha256', json_encode($p, JSON_THROW_ON_ERROR));
        $existing = BusinessEvent::where('actor_id', $actor->id)->where('request_id', $p['batch_id'])->first();
        if ($existing) {
            abort_unless($existing->kind === 'finance-import' && $existing->payload_hash === $hash && (int) $existing->company_id === $company->id && $existing->changes['project_id'] === $project->id, 409, 'Import key already used for different data.');
            $wo = WorkOrder::where('company_id', $company->id)->findOrFail($existing->record_id);
            $po = PurchaseOrder::withoutGlobalScopes()->where('company_id', $company->id)->findOrFail($existing->changes['po_id']);
            app(WorkOrderPurchasing::class)->assertExisting($actor, $po);

            return $this->result($wo, $po) + ['already_imported' => true];
        }
        abort_if(WorkOrder::where('company_id', $company->id)->where('reference', $p['work_order']['reference'])->exists(), 409, 'Work Order reference already exists; no records were changed.');
        $poName = $p['po']['name'];
        if (PurchaseOrder::withoutGlobalScopes()->where('company_id', $company->id)->where('name', $poName)->exists()) {
            abort_unless($renumberPo, 409, 'PO reference already exists; no records were changed.');
            $poName = app(FinanceDocuments::class)->next($company, 'po', substr($p['po']['ordered_at'], 0, 10));
        }
        abort_unless($p['po']['state'] === 'purchase' && $p['work_order']['state'] === 'active', 422, 'This importer preserves an approved WO and a confirmed PO only.');
        $currency = $this->named(Currency::class, $p['currency']) ?? abort(422, 'Currency not found.');
        abort_unless((int) $company->currency_id === $currency->id, 422, 'The target company currency differs from the source.');
        $maincon = $this->named(Partner::class, $companyName, $company->id) ?? Partner::create(['name' => $company->name, 'company_id' => $company->id, 'creator_id' => $actor->id, 'sub_type' => 'company']);
        $supplier = $this->named(Partner::class, $p['supplier']['name'], $company->id) ?? Partner::create([...Arr::only($p['supplier'], ['name', 'email', 'phone', 'street1', 'street2', 'city', 'zip']), 'company_id' => $company->id, 'creator_id' => $actor->id, 'supplier_rank' => 1, 'sub_type' => 'company']);
        abort_unless((int) $supplier->supplier_rank > 0, 422, 'The matching supplier is not registered as a vendor.');
        $itemMap = [];
        foreach ($p['items'] as $entry) {
            $unit = $this->named(UOM::class, $entry['unit']['name']) ?? abort(422, 'Required unit missing: '.$entry['unit']['name']);
            abort_unless(BigDecimal::of($unit->factor)->isEqualTo($entry['unit']['factor']), 422, 'Unit conversion differs from the source.');
            $item = $this->named(Product::class, $entry['attributes']['name'], $company->id);
            if ($item) {
                abort_unless((int) $item->uom_id === $unit->id && $item->enable_purchase && $item->getRawOriginal('type') === $entry['attributes']['type'], 422, 'Existing item type, unit or purchasing setup differs from the source.');
            } else {
                abort_unless($entry['attributes']['type'] === 'service', 422, 'Stock items require a separate inventory migration.');
                $category = $this->named(Category::class, $entry['category']) ?? Category::create(['name' => $entry['category'], 'full_name' => $entry['category'], 'creator_id' => $actor->id]);
                $item = Product::create([...Arr::only($entry['attributes'], ['name', 'reference', 'type', 'price', 'cost', 'description']), 'company_id' => $company->id, 'creator_id' => $actor->id, 'category_id' => $category->id, 'uom_id' => $unit->id, 'uom_po_id' => $unit->id, 'enable_purchase' => true, 'enable_sales' => true]);
            }
            $itemMap[$entry['source_id']] = $item;
        }
        $data = $p['version']['data'];
        foreach ($data['lines'] as &$line) {
            abort_unless(BigDecimal::of($line['quantity'])->isGreaterThan(0) && BigDecimal::of($line['maincon_rate'])->isGreaterThanOrEqualTo(0) && BigDecimal::of($line['subcon_rate'])->isGreaterThanOrEqualTo(0), 422, 'Invalid awarded quantity or rate.');
            $item = $itemMap[$line['item_id']] ?? abort(422, 'A Work Order item mapping is missing.');
            $line['item_id'] = $item->id;
            $line['uom_id'] = $item->uom_id;
        }
        unset($line);
        $wo = WorkOrder::create([...Arr::only($p['work_order'], ['reference', 'state', 'created_at']), 'company_id' => $company->id, 'project_id' => $project->id, 'partner_id' => $maincon->id, 'currency_id' => $currency->id]);
        $version = WorkOrderVersion::create(['work_order_id' => $wo->id, 'number' => $p['version']['number'], 'revision' => $p['version']['revision'], 'state' => 'approved', 'creator_id' => $actor->id, 'approver_id' => $actor->id, 'data' => $data]);
        foreach ($data['routes'] as $segment) {
            abort_unless(BigDecimal::of($segment['chainage_to'])->isGreaterThan($segment['chainage_from']), 422, 'Invalid route chainage.');
            $route = ProgressRoute::firstOrCreate(['project_id' => $project->id, 'name_key' => mb_strtolower($segment['name'])], ['name' => $segment['name'], 'is_active' => true]);
            abort_unless($route->is_active, 422, 'The target route is inactive.');
            WorkOrderRoute::create(['version_id' => $version->id, 'route_id' => $route->id, 'source_key' => $segment['key'], 'chainage_from' => $segment['chainage_from'], 'chainage_to' => $segment['chainage_to']]);
        }
        $wo->update(['current_version_id' => $version->id]);
        abort_unless(BigDecimal::of($p['po']['tax_amount'])->isZero(), 422, 'Taxed orders need explicit tax mapping.');
        $po = PurchaseOrder::create([...Arr::only($p['po'], ['name', 'state', 'ordered_at', 'planned_at', 'approved_at', 'partner_reference', 'description', 'invoice_status', 'receipt_status', 'currency_rate', 'untaxed_amount', 'tax_amount', 'total_amount', 'created_at']), 'company_id' => $company->id, 'partner_id' => $supplier->id, 'currency_id' => $currency->id, 'user_id' => $actor->id, 'creator_id' => $actor->id, 'work_order_id' => $wo->id, 'name' => $poName, 'partner_reference' => $poName === $p['po']['name'] ? ($p['po']['partner_reference'] ?? null) : 'Imported from local '.$p['po']['name'].' · '.$wo->reference]);
        $total = BigDecimal::zero();
        $awards = collect($data['lines'])->keyBy('key');
        foreach ($p['lines'] as $source) {
            $attributes = $source['attributes'];
            abort_unless(BigDecimal::of($attributes['product_qty'])->isGreaterThan(0) && BigDecimal::of($attributes['price_unit'])->isGreaterThanOrEqualTo(0) && BigDecimal::of($attributes['discount'])->isGreaterThanOrEqualTo(0) && BigDecimal::of($attributes['discount'])->isLessThanOrEqualTo(100), 422, 'Invalid PO quantity, rate or discount.');
            abort_unless(BigDecimal::of($attributes['qty_received'])->isZero() && BigDecimal::of($attributes['qty_invoiced'])->isZero() && BigDecimal::of($attributes['price_tax'])->isZero(), 422, 'Receipts, invoices or taxes require a separate migration.');
            $item = $itemMap[$source['item_id']] ?? abort(422, 'A PO item mapping is missing.');
            $award = $awards->get($source['source_key']);
            abort_unless($award && $award['item_id'] === $item->id, 422, 'PO line does not match its awarded item.');
            $rate = BigDecimal::of($attributes['price_unit'])->multipliedBy(BigDecimal::of(100)->minus($attributes['discount']))->dividedBy(100, 4, RoundingMode::HalfUp);
            $amount = $rate->multipliedBy($attributes['product_qty'])->toScale(2, RoundingMode::HalfUp);
            abort_unless($amount->isEqualTo($attributes['price_subtotal']) && $amount->isEqualTo($attributes['price_total']), 422, 'PO line totals do not reconcile.');
            $total = $total->plus($amount);
            $line = $po->lines()->create([...Arr::only($attributes, ['name', 'state', 'sort', 'qty_received_method', 'display_type', 'product_qty', 'product_uom_qty', 'price_tax', 'discount', 'price_unit', 'price_subtotal', 'price_total', 'qty_invoiced', 'qty_received', 'qty_to_invoice', 'planned_at', 'price_total_cc']), 'product_id' => $item->id, 'uom_id' => $item->uom_id, 'company_id' => $company->id, 'currency_id' => $currency->id, 'partner_id' => $supplier->id, 'creator_id' => $actor->id]);
            WorkOrderAllocation::create(['work_order_id' => $wo->id, 'version_id' => $version->id, 'source_key' => $source['source_key'], 'order_id' => $po->id, 'order_line_id' => $line->id, 'quantity' => $attributes['product_qty'], 'maincon_rate' => $award['maincon_rate'], 'subcon_rate' => (string) $rate]);
        }
        abort_unless($total->isEqualTo($po->total_amount) && $total->isEqualTo($po->untaxed_amount), 422, 'Imported PO total does not reconcile.');
        app(WorkOrderPurchasing::class)->assertExisting($actor, $po->fresh());
        $sequence = app(FinanceDocuments::class)->sequence($company->id, 'po');
        $number = (int) substr(strrchr($po->name, '/'), 1);
        if ($number && $sequence->formatNumber($number) === $po->name && $sequence->next_number <= $number) {
            $sequence->update(['next_number' => $number + 1]);
        }
        $result = $this->result($wo, $po);
        BusinessEvent::create(['company_id' => $company->id, 'actor_id' => $actor->id, 'kind' => 'finance-import', 'record_id' => $wo->id, 'action' => 'imported', 'request_id' => $p['batch_id'], 'payload_hash' => $hash, 'changes' => $result + ['project_id' => $project->id, 'main_contractor' => $company->name, 'source_po_reference' => $p['po']['name']]]);
        BusinessEvent::create(['company_id' => $company->id, 'actor_id' => $actor->id, 'kind' => 'finance-purchase-orders', 'record_id' => $po->id, 'action' => 'created', 'changes' => ['source' => 'local-record-import', 'document' => app(FinanceDocuments::class)->snapshot($company)]]);

        return $result + ['already_imported' => false];
    }

    private function result(WorkOrder $wo, PurchaseOrder $po): array
    {
        return ['wo_id' => $wo->id, 'work_order' => $wo->reference, 'po_id' => $po->id, 'purchase_order' => $po->name, 'state' => $po->state->value, 'total' => (string) $po->total_amount, 'items' => $po->lines()->count(), 'allocations' => $wo->allocations()->where('order_id', $po->id)->count()];
    }
}
