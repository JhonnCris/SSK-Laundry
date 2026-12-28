<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BillStatement;
use App\Models\FinanceTransaction;
use App\Models\HistoricalRecord;
use App\Models\InventoryAdjustment;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryRestock;
use App\Models\LaundryTransaction;
use App\Models\Machine;
use App\Models\MachineCleaning;
use App\Models\MachineRate;
use App\Models\Notification;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AdminApiController extends Controller
{
    /** Restricted provenance endpoint; staff history never receives these fields. */
    public function showHistoricalRecord(HistoricalRecord $historicalRecord): JsonResponse
    {
        return response()->json(['record' => $historicalRecord->load('importBatch.importedBy:id,name,email')]);
    }

    public function resolveMachineRequirements(Request $request, LaundryTransaction $transaction): JsonResponse
    {
        $data = $request->validate([
            'requires_washer' => ['required', 'boolean'],
            'requires_dryer' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        if (trim($data['reason']) === '') {
            throw ValidationException::withMessages(['reason' => 'Provide a reason for this resolution.']);
        }

        DB::transaction(function () use ($request, $transaction, $data): void {
            $order = LaundryTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($order->transaction_type !== 'drop_off' || ! in_array($order->status, ['pending', 'processing'], true)
                || $order->requires_washer_snapshot !== null || $order->requires_dryer_snapshot !== null) {
                throw ValidationException::withMessages(['transaction' => 'This order is not eligible for requirement resolution.']);
            }
            $order->requires_washer_snapshot = $data['requires_washer'];
            $order->requires_dryer_snapshot = $data['requires_dryer'];
            $order->save();
            AuditLog::query()->create([
                'user_id' => $request->user()->id,
                'user_email' => $request->user()->email,
                'ip' => $request->ip(),
                'action' => 'order.machine_requirements_resolved',
                'context' => ['order_id' => $order->id, 'requires_washer' => (bool) $data['requires_washer'], 'requires_dryer' => (bool) $data['requires_dryer'], 'reason' => trim($data['reason'])],
                'created_at' => now(),
            ]);
        });

        return response()->json(['message' => 'Machine requirements recorded.']);
    }

    protected function staffId(): ?int
    {
        return Staff::query()->where('email', Auth::user()->email)->value('id');
    }

    public function bootstrap(Request $request): JsonResponse
    {
        $from = $request->query('from');
        $to = $request->query('to');
        // Default: last 7 days so charts/KPIs show data without empty date inputs
        $toDate = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $fromDate = $from ? Carbon::parse($from)->startOfDay() : now()->subDays(6)->startOfDay();

        // Cancelled orders live in the archive records and never count as revenue.
        $excludeCancelledIncome = fn ($query) => $query->whereDoesntHave('laundryTransaction', fn ($transactionQuery) => $transactionQuery->where('status', 'cancelled'));

        // A sale belongs to its order date, even when the customer pays later.
        $totalSales = (float) LaundryTransaction::query()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$fromDate, $toDate])
            ->sum('total_amount');

        // Cash belongs to the payment collection date. This prevents a release
        // payment from being counted as a second sale.
        $cashReceived = (float) FinanceTransaction::query()
            ->where($excludeCancelledIncome)
            ->where('type', 'income')
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->sum('amount');

        $paymentsCollectedOnRetrieval = (float) FinanceTransaction::query()
            ->where($excludeCancelledIncome)
            ->where('type', 'income')
            ->where('description', 'like', '%(paid on release)%')
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->sum('amount');

        $paidExpenses = (float) FinanceTransaction::query()
            ->where('type', 'expense')
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->sum('amount');

        // Outstanding balances are calculated at the selected reporting cutoff, rather
        // than from today's payment_status. A later retrieval payment must not rewrite
        // what was unpaid at the end of an earlier report period.
        $paymentsThroughCutoff = FinanceTransaction::query()
            ->selectRaw('laundry_transaction_id, SUM(amount) as paid_amount')
            ->where('type', 'income')
            ->whereNotNull('laundry_transaction_id')
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->groupBy('laundry_transaction_id');

        $outstandingPayments = LaundryTransaction::query()
            ->with(['customer:id,name,contact_number', 'service:id,name'])
            ->leftJoinSub($paymentsThroughCutoff, 'payments_through_cutoff', fn ($join) => $join->on('laundry_transactions.id', '=', 'payments_through_cutoff.laundry_transaction_id'))
            ->where('laundry_transactions.status', '!=', 'cancelled')
            ->where('laundry_transactions.transaction_type', 'drop_off')
            ->where('laundry_transactions.created_at', '<=', $toDate)
            ->select('laundry_transactions.*')
            ->selectRaw('CASE WHEN laundry_transactions.total_amount - COALESCE(payments_through_cutoff.paid_amount, 0) > 0 THEN laundry_transactions.total_amount - COALESCE(payments_through_cutoff.paid_amount, 0) ELSE 0 END as outstanding_amount')
            ->whereRaw('laundry_transactions.total_amount - COALESCE(payments_through_cutoff.paid_amount, 0) > 0')
            ->orderBy('laundry_transactions.created_at')
            ->get();
        $outstandingTotal = (float) $outstandingPayments->sum('outstanding_amount');

        $activeQuery = LaundryTransaction::query()
            ->whereIn('status', ['pending', 'processing', 'ready_for_pickup']);
        $statusCounts = (clone $activeQuery)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $statusBreakdown = [
            'pending' => (int) ($statusCounts['pending'] ?? 0),
            'processing' => (int) ($statusCounts['processing'] ?? 0),
            'ready_for_pickup' => (int) ($statusCounts['ready_for_pickup'] ?? 0),
        ];
        $activeCount = array_sum($statusBreakdown);

        $completedCount = LaundryTransaction::query()
            ->where('status', 'claimed')
            ->whereBetween('updated_at', [$fromDate, $toDate])
            ->count();

        $paidOrdersCount = LaundryTransaction::query()
            ->where('status', '!=', 'cancelled')
            ->where('payment_status', 'paid')
            ->whereBetween('created_at', [$fromDate, $toDate])
            ->count();

        $lowStock = InventoryItem::query()
            ->where('status', 'active')
            ->with('category:id,name')
            ->get()
            ->filter(fn ($i) => $i->isLowStock())
            ->values();

        $recentOrders = LaundryTransaction::query()
            ->with([
                'customer:id,name,contact_number,email',
                'basketTag:id,code',
                'service:id,name,base_price',
                'machineUsages.machine:id,name,type',
                'detergent:id,name,unit',
                'handledBy:id,name',
                'garmentTypes:id,name',
                'inventoryItems:id,name,unit',
            ])
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$fromDate->copy()->subDays(30), $toDate])
            ->latest()
            ->limit(50)
            ->get();

        $cancelledOrders = LaundryTransaction::query()
            ->with(['customer:id,name,contact_number,email', 'basketTag:id,code', 'service:id,name,base_price'])
            ->where('status', 'cancelled')
            ->latest('updated_at')
            ->limit(100)
            ->get();
        $cancelledCount = LaundryTransaction::query()->where('status', 'cancelled')->count();

        $activeOrders = (clone $activeQuery)
            ->with([
                'customer:id,name,contact_number,email',
                'basketTag:id,code',
                'service:id,name,base_price',
                'machineUsages.machine:id,name,type',
                'detergent:id,name,unit',
                'handledBy:id,name',
                'garmentTypes:id,name',
                'inventoryItems:id,name,unit',
            ])
            ->latest()
            ->get();

        $financeRows = FinanceTransaction::query()
            ->where($excludeCancelledIncome)
            ->with('staff:id,name')
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->latest('transaction_date')
            ->limit(200)
            ->get();
        $financeTotal = FinanceTransaction::query()
            ->where($excludeCancelledIncome)
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->count();

        $receiptsInRange = InventoryRestock::query()
            ->whereDate('restocked_at', '>=', $fromDate->toDateString())
            ->whereDate('restocked_at', '<=', $toDate->toDateString());
        $receiptsCount = (clone $receiptsInRange)->count();
        $receiptsSpend = (float) (clone $receiptsInRange)->sum('cost');

        $machines = Machine::query()->withCount('transactions')->orderBy('name')->get();
        $machineCleanings = MachineCleaning::query()->with(['machine:id,name', 'staff:id,name'])->latest('cleaned_at')->limit(100)->get();
        $machinesMaintenance = $machines
            ->filter(fn (Machine $machine): bool => in_array($machine->status, ['maintenance', 'out_of_service'], true) || $machine->remaining_maintenance_uses <= 1)
            ->values();

        $inventory = InventoryItem::query()->where('status', 'active')->with('category:id,name')->orderBy('name')->get();
        $categories = InventoryCategory::query()->orderBy('name')->get();
        $services = Service::query()->withCount('transactions')->orderBy('name')->get();
        $restocks = InventoryRestock::query()->with(['item:id,name,unit', 'staff:id,name'])->latest()->limit(200)->get();
        $awaitingStock = InventoryRestock::query()->whereNull('voided_at')->whereColumn('stocked_quantity', '<', 'quantity_received')->count();
        $movements = InventoryAdjustment::query()->with(['item:id,name,unit', 'staff:id,name'])->latest('id')->limit(300)->get();
        $users = User::query()->orderBy('name')->get(['id', 'name', 'email', 'role', 'rejection_reason', 'email_verified_at', 'created_at']);
        $staffAttendance = StaffAttendance::query()
            ->with('staff:id,name,email')
            ->whereHas('staff', fn ($query) => $query->where('role', 'staff'))
            ->orderByDesc('work_date')
            ->orderByDesc('clock_in')
            ->limit(100)
            ->get()
            ->map(function (StaffAttendance $attendance): array {
                $row = $attendance->toArray();
                $row['work_date'] = $attendance->work_date?->toDateString();

                return $row;
            });

        // Sale analysis uses the order date, independently from payment timing.
        $salesInRange = LaundryTransaction::query()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$fromDate, $toDate])
            ->get(['id', 'total_amount', 'subtotal', 'markup_percent', 'created_at', 'transaction_type', 'service_id']);

        $salesByDay = [];
        $cursor = $fromDate->copy()->startOfDay();
        $endCursor = $toDate->copy()->startOfDay();
        while ($cursor->lte($endCursor)) {
            $key = $cursor->toDateString();
            $salesByDay[$key] = 0.0;
            $cursor->addDay();
        }
        foreach ($salesInRange as $tx) {
            $key = $tx->created_at->toDateString();
            if (isset($salesByDay[$key])) {
                $salesByDay[$key] += (float) $tx->total_amount;
            }
        }
        $salesSeries = collect($salesByDay)->map(fn ($amount, $date) => [
            'date' => $date,
            'amount' => round($amount, 2),
        ])->values();

        // Cash-received series follows actual payment collection dates.
        $cashReceivedByDay = FinanceTransaction::query()
            ->where($excludeCancelledIncome)
            ->where('type', 'income')
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->selectRaw('transaction_date as date, SUM(amount) as amount')
            ->groupBy('transaction_date')
            ->orderBy('transaction_date')
            ->get()
            ->map(fn ($r) => ['date' => Carbon::parse($r->date)->toDateString(), 'amount' => round((float) $r->amount, 2)])
            ->values();

        // Expense series from finance
        $expenseByDay = FinanceTransaction::query()
            ->where('type', 'expense')
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->selectRaw('transaction_date as date, SUM(amount) as amount')
            ->groupBy('transaction_date')
            ->orderBy('transaction_date')
            ->get()
            ->map(fn ($r) => [
                'date' => Carbon::parse($r->date)->toDateString(),
                'amount' => round((float) $r->amount, 2),
            ])
            ->values();

        // Service mix
        $serviceMix = DB::table('laundry_transactions as lt')
            ->leftJoin('services as s', 's.id', '=', 'lt.service_id')
            ->where('lt.status', '!=', 'cancelled')
            ->where('lt.payment_status', 'paid')
            ->whereBetween('lt.created_at', [$fromDate, $toDate])
            ->whereNotNull('lt.service_id')
            ->selectRaw('lt.service_id, s.name as service_name, COUNT(*) as orders, SUM(lt.total_amount) as revenue')
            ->groupBy('lt.service_id', 's.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($r) => [
                'service' => $r->service_name ?? 'Service #'.$r->service_id,
                'orders' => (int) $r->orders,
                'revenue' => round((float) $r->revenue, 2),
            ])
            ->values();

        $typeMix = [
            'drop_off' => (int) $salesInRange->where('transaction_type', 'drop_off')->count(),
            'self_service' => (int) $salesInRange->where('transaction_type', 'self_service')->count(),
        ];

        // Busiest hours (0–23) from all transactions created in range
        $hourCounts = array_fill(0, 24, 0);
        $allInRange = LaundryTransaction::query()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$fromDate, $toDate])
            ->get(['created_at']);
        foreach ($allInRange as $tx) {
            $h = (int) $tx->created_at->format('G');
            $hourCounts[$h]++;
        }
        $ordersByHour = collect($hourCounts)->map(fn ($count, $hour) => [
            'hour' => sprintf('%02d:00', $hour),
            'count' => (int) $count,
        ])->values();

        // Popular products (transaction_items in range)
        $txIds = $salesInRange->pluck('id');
        $popularProducts = [];
        if ($txIds->isNotEmpty()) {
            $popularProducts = DB::table('transaction_items')
                ->join('inventory_items', 'inventory_items.id', '=', 'transaction_items.inventory_item_id')
                ->whereIn('transaction_items.laundry_transaction_id', $txIds)
                ->selectRaw('inventory_items.id, inventory_items.name, inventory_items.unit, SUM(transaction_items.quantity) as qty_sold, SUM(transaction_items.line_total) as revenue')
                ->groupBy('inventory_items.id', 'inventory_items.name', 'inventory_items.unit')
                ->orderByDesc('qty_sold')
                ->limit(10)
                ->get()
                ->map(fn ($r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'unit' => $r->unit,
                    'qty_sold' => (int) $r->qty_sold,
                    'revenue' => round((float) $r->revenue, 2),
                ])
                ->values();
        }

        $expensesByCategory = FinanceTransaction::query()->where('type', 'expense')
            ->whereDate('transaction_date', '>=', $fromDate->toDateString())
            ->whereDate('transaction_date', '<=', $toDate->toDateString())
            ->get(['category', 'amount'])
            ->groupBy(fn ($f) => $f->category ?? 'other')
            ->map(fn ($rows, $category) => ['category' => $category, 'amount' => round((float) $rows->sum('amount'), 2)])
            ->sortByDesc('amount')->values();

        $billsAttention = BillStatement::needingAttention()->map->toRow();

        $inventoryValue = $inventory->sum(fn ($i) => (float) $i->unit_price * (int) $i->quantity_on_hand);

        return response()->json([
            'range' => [
                'from' => $fromDate->toDateString(),
                'to' => $toDate->toDateString(),
            ],
            'metrics' => [
                'active_laundry' => $activeCount,
                'status_breakdown' => $statusBreakdown,
                'total_sales' => round($totalSales, 2),
                'markup_total' => round($salesInRange->sum(fn (LaundryTransaction $sale): float => $sale->markup_percent > 0 ? $sale->total_amount - $sale->subtotal : 0), 2),
                'cash_received' => round($cashReceived, 2),
                'outstanding_payments' => round($outstandingTotal, 2),
                'payments_collected_on_retrieval' => round($paymentsCollectedOnRetrieval, 2),
                'paid_expenses' => round($paidExpenses, 2),
                'cash_less_expenses' => round($cashReceived - $paidExpenses, 2),
                // Legacy fields remain for existing dashboard consumers during transition.
                'period_sales' => round($totalSales, 2),
                'today_sales' => round($totalSales, 2),
                'today_expenses' => round($paidExpenses, 2),
                'period_expenses' => round($paidExpenses, 2),
                'net' => round($cashReceived - $paidExpenses, 2),
                'low_stock_count' => $lowStock->count(),
                'completed_orders' => $completedCount,
                'paid_orders' => $paidOrdersCount,
                'machines_attention' => $machinesMaintenance->count(),
                'inventory_skus' => $inventory->count(),
                'inventory_value' => round($inventoryValue, 2),
                'finance_total' => $financeTotal,
                'cancelled_orders' => $cancelledCount,
                'receipts_count' => $receiptsCount,
                'receipts_spend' => round($receiptsSpend, 2),
                'receipts_awaiting_stock' => $awaitingStock,
            ],
            'low_stock' => $lowStock,
            'recent_orders' => $recentOrders,
            'active_orders' => $activeOrders,
            'staff_reports' => Notification::query()
                ->where('type', 'low_stock')->where('is_read', false)
                ->latest()->limit(30)->get(['id', 'message', 'notifiable_id', 'created_at']),
            'cancelled_orders' => $cancelledOrders,
            'finance' => $financeRows,
            'outstanding_payments' => $outstandingPayments,
            'machines' => $machines,
            'machine_cleanings' => $machineCleanings,
            'machine_rates' => MachineRate::query()->orderBy('size')->orderBy('kind')->orderBy('minutes')->get(),
            'machines_attention' => $machinesMaintenance,
            'bills_attention' => $billsAttention,
            'inventory' => $inventory,
            'categories' => $categories,
            'services' => $services,
            'markup_percent' => DB::table('checkout_pricing')->where('id', 1)->firstOrFail()->markup_percent,
            'restocks' => $restocks,
            'movements' => $movements,
            'archive_records' => InventoryAdjustment::archiveFeed(),
            'users' => $users,
            'staff_attendance' => $staffAttendance,
            'analytics' => [
                'sales_by_day' => $salesSeries,
                'cash_received_by_day' => $cashReceivedByDay,
                'expenses_by_day' => $expenseByDay,
                'expenses_by_category' => $expensesByCategory,
                'service_mix' => $serviceMix,
                'type_mix' => $typeMix,
                'popular_products' => $popularProducts,
                'orders_by_hour' => $ordersByHour,
            ],
        ]);
    }

    public function showTransaction(LaundryTransaction $transaction): JsonResponse
    {
        $transaction->load([
            'customer:id,name,contact_number,email',
            'basketTag:id,code',
            'service:id,name,base_price',
            'machineUsages.machine:id,name,type',
            'detergent:id,name,unit',
            'handledBy:id,name',
            'garmentTypes:id,name',
            'inventoryItems:id,name,unit',
            'statusLogs' => fn ($q) => $q->latest('changed_at')->limit(10),
        ]);

        return response()->json(['transaction' => $transaction]);
    }

    /** Records who exported which report (the CSV itself is built in the browser). */
    public function logExport(Request $request): JsonResponse
    {
        $data = $request->validate([
            'report' => ['required', Rule::in(['sales', 'expenses', 'full'])],
            'format' => ['nullable', Rule::in(['pdf', 'csv'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $this->audit('report.exported', $data);

        return response()->json(['message' => 'Export recorded.']);
    }

    public function readNotification(Notification $notification): JsonResponse
    {
        $notification->update(['is_read' => true]);

        return response()->json(['message' => 'Alert dismissed.']);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', 'unique:inventory_categories,name']]);
        $category = InventoryCategory::query()->create($data);
        $this->audit('inventory.category_created', ['category_id' => $category->id, 'name' => $category->name]);

        return response()->json(['category' => $category], 201);
    }

    public function updateCategory(Request $request, InventoryCategory $category): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('inventory_categories', 'name')->ignore($category->id)]]);
        $before = $category->name;
        $category->update($data);
        $this->audit('inventory.category_renamed', ['category_id' => $category->id, 'before' => $before, 'name' => $category->name]);

        return response()->json(['category' => $category]);
    }

    public function destroyCategory(InventoryCategory $category): JsonResponse
    {
        if ($category->items()->exists()) {
            return response()->json(['message' => "{$category->name} still has products. Move or archive them first."], 422);
        }
        $category->delete();
        $this->audit('inventory.category_deleted', ['category_id' => $category->id, 'name' => $category->name]);

        return response()->json(['message' => 'Category deleted.']);
    }

    public function storeInventoryItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'inventory_category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'unit' => ['required', 'string', 'max:40'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'quantity_on_hand' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
            'is_sellable' => ['required', 'boolean'],
        ]);

        $item = InventoryItem::query()->create($data);
        if ($item->quantity_on_hand > 0) {
            $item->logMovement($item->quantity_on_hand, 'Opening stock', $this->staffId());
        }

        $this->audit('inventory.item_created', ['item_id' => $item->id, 'name' => $item->name, 'unit_price' => (float) $item->unit_price, 'is_sellable' => $item->is_sellable]);

        return response()->json(['item' => $item->load('category')], 201);
    }

    /** Edit an inventory item's details; a changed quantity is logged as an adjustment. */
    public function updateInventoryItem(Request $request, InventoryItem $item): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'inventory_category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'unit' => ['required', 'string', 'max:40'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'quantity_on_hand' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
            'is_sellable' => ['sometimes', 'boolean'],
        ]);

        [$previousEligibility, $currentEligibility] = DB::transaction(function () use ($item, $data) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $previousEligibility = $item->is_sellable;
            $change = (int) $data['quantity_on_hand'] - (int) $item->quantity_on_hand;
            $item->update($data);
            if ($change !== 0) {
                $item->adjustments()->create([
                    'staff_id' => $this->staffId(),
                    'quantity_change' => $change,
                    'reason' => 'Edited by admin',
                ]);
            }

            return [$previousEligibility, $item->is_sellable];
        });

        $this->audit('inventory.item_updated', ['item_id' => $item->id, 'name' => $data['name'], 'unit_price' => (float) $data['unit_price'], 'previous_is_sellable' => $previousEligibility, 'is_sellable' => $currentEligibility]);

        return response()->json(['item' => $item->fresh('category')]);
    }

    /** Moves a recorded receipt into inventory (once). */
    public function stockRestock(Request $request, InventoryRestock $restock): JsonResponse
    {
        $data = $request->validate(['quantity' => ['nullable', 'integer', 'min:1']]);

        [$restock, $added] = DB::transaction(function () use ($restock, $data) {
            $restock = InventoryRestock::query()->lockForUpdate()->findOrFail($restock->id);
            if ($restock->voided_at) {
                throw ValidationException::withMessages(['restock' => 'This receipt was voided.']);
            }
            $remaining = $restock->remaining_quantity;
            if ($remaining <= 0) {
                throw ValidationException::withMessages(['restock' => 'This receipt was already added to inventory.']);
            }
            $qty = (int) ($data['quantity'] ?? $remaining);
            if ($qty > $remaining) {
                throw ValidationException::withMessages(['quantity' => "Only {$remaining} left to add from this receipt."]);
            }

            $this->applyRestockToInventory($restock, $qty);

            return [$restock->load(['item', 'staff']), $qty];
        });

        $this->audit('inventory.restocked', ['restock_id' => $restock->id, 'item_id' => $restock->inventory_item_id, 'quantity' => $added]);

        return response()->json([
            'message' => $added.' added to '.$restock->item->name.'. '.($restock->remaining_quantity > 0 ? $restock->remaining_quantity.' still to add.' : 'Receipt fully stocked.'),
            'restock' => $restock,
        ]);
    }

    /** Cancels a receipt entered by mistake (only while none of it has been added to inventory); its expense is removed. */
    public function voidRestock(Request $request, InventoryRestock $restock): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']]);

        DB::transaction(function () use ($restock, $data) {
            $restock = InventoryRestock::query()->lockForUpdate()->findOrFail($restock->id);
            if ($restock->voided_at || $restock->stocked_quantity > 0) {
                throw ValidationException::withMessages(['restock' => $restock->voided_at ? 'This receipt is already voided.' : 'Part of this receipt is already in inventory, so it cannot be voided. Correct the item quantity instead.']);
            }
            FinanceTransaction::query()->where('inventory_restock_id', $restock->id)->delete();
            $restock->update(['voided_at' => now(), 'void_reason' => $data['reason']]);
        });

        $this->audit('inventory.receipt_voided', ['restock_id' => $restock->id, 'reason' => $data['reason']]);

        return response()->json(['message' => 'Receipt voided and its expense removed.']);
    }

    /** Admin Activity Log: who did what, 8 per page, optional search. */
    public function auditLog(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $page = AuditLog::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('action', 'like', "%{$q}%")->orWhere('user_email', 'like', "%{$q}%")))
            ->latest('id')
            ->paginate(8);

        return response()->json($page);
    }

    /** Full-range data for CSV/PDF exports (the dashboard only keeps the latest rows). */
    public function reportData(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date']]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->endOfDay();

        $orders = LaundryTransaction::query()
            ->with(['customer:id,name', 'basketTag:id,code', 'service:id,name', 'inventoryItems:id,name,unit'])
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')->get();
        $finance = FinanceTransaction::query()
            ->with('staff:id,name')
            ->whereDoesntHave('laundryTransaction', fn ($transactionQuery) => $transactionQuery->where('status', 'cancelled'))
            ->whereDate('transaction_date', '>=', $from->toDateString())
            ->whereDate('transaction_date', '<=', $to->toDateString())
            ->orderBy('transaction_date')->get();

        return response()->json(['orders' => $orders, 'finance' => $finance]);
    }

    /** Applies received stock quantities to inventory atomically inside an active transaction. */
    private function applyRestockToInventory(InventoryRestock $restock, int $qty): int
    {
        $item = InventoryItem::query()->lockForUpdate()->findOrFail($restock->inventory_item_id);
        $item->increment('quantity_on_hand', $qty);
        $item->logMovement($qty, 'Received'.($restock->invoice_number ? ' · invoice '.$restock->invoice_number : ' · delivery #'.$restock->id), $this->staffId());
        // Stock arrived: staff low-stock reports for this item are resolved.
        Notification::query()->where('type', 'low_stock')->where('is_read', false)
            ->where('notifiable_type', InventoryItem::class)->where('notifiable_id', $item->id)
            ->update(['is_read' => true]);
        if (($item->status ?? 'active') !== 'active') {
            $item->update(['status' => 'active']);
        }
        $restock->stocked_quantity += $qty;
        $restock->stocked_at = $restock->stocked_quantity >= $restock->quantity_received ? now() : null;
        $restock->save();

        return $qty;
    }

    /** Records a delivery and automatically updates inventory quantities atomically. */
    public function storeRestock(Request $request): JsonResponse
    {
        $data = $request->validate([
            'operation_id' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'inventory_item_id' => ['required_without:items', 'nullable', 'integer', 'exists:inventory_items,id'],
            'quantity_received' => ['required_without:items', 'nullable', 'integer', 'min:1'],
            'quantity_invoiced' => ['nullable', 'integer', 'min:0'],
            'confirmed' => ['exclude_with:items', 'required', 'accepted'],
            'items' => ['required_without:inventory_item_id', 'array', 'min:1', 'max:50'],
            'items.*.inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'items.*.quantity_received' => ['required', 'integer', 'min:1'],
            'items.*.quantity_invoiced' => ['nullable', 'integer', 'min:0'],
            'items.*.confirmed' => ['required', 'accepted'],
            'supplier' => ['nullable', 'string', 'max:120'],
            'invoice_number' => ['nullable', 'string', 'max:80'],
            'invoice_date' => ['nullable', 'date'],
            'restocked_at' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $lines = $data['items'] ?? [[
            'inventory_item_id' => $data['inventory_item_id'],
            'quantity_received' => $data['quantity_received'],
            'quantity_invoiced' => $data['quantity_invoiced'] ?? null,
        ]];

        $operationId = $data['operation_id'];
        $fingerprint = hash('sha256', json_encode([
            'lines' => array_map(fn (array $line) => [
                'inventory_item_id' => (int) $line['inventory_item_id'],
                'quantity_received' => (int) $line['quantity_received'],
                'quantity_invoiced' => isset($line['quantity_invoiced']) ? (int) $line['quantity_invoiced'] : null,
            ], $lines),
            'supplier' => $data['supplier'] ?? null,
            'invoice_number' => $data['invoice_number'] ?? null,
            'invoice_date' => $data['invoice_date'] ?? null,
            'restocked_at' => $data['restocked_at'] ?? null,
            'cost' => $data['cost'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]));

        $execute = function () use ($data, $lines): array {
            $restocks = DB::transaction(function () use ($data, $lines) {
                $rows = collect();
                $receivedOn = $data['restocked_at'] ?? today();
                $invoiceRef = $data['invoice_number'] ?? null;
                $items = [];
                $itemIds = collect($lines)->pluck('inventory_item_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
                foreach ($itemIds as $itemId) {
                    $items[$itemId] = InventoryItem::query()->lockForUpdate()->findOrFail($itemId);
                }

                foreach ($lines as $index => $line) {
                    $item = $items[(int) $line['inventory_item_id']];
                    $cost = $index === 0 ? ($data['cost'] ?? null) : null;
                    $row = InventoryRestock::query()->create([
                        'inventory_item_id' => $item->id,
                        'staff_id' => $this->staffId(),
                        'quantity_received' => $line['quantity_received'],
                        'quantity_invoiced' => $line['quantity_invoiced'] ?? null,
                        'supplier' => $data['supplier'] ?? null,
                        'invoice_number' => $invoiceRef,
                        'invoice_date' => $data['invoice_date'] ?? null,
                        'cost' => $cost,
                        'notes' => $data['notes'] ?? null,
                        'restocked_at' => $receivedOn,
                        'stocked_quantity' => 0,
                    ]);

                    if ($cost !== null && (float) $cost > 0) {
                        $desc = 'Stock receipt: '.$item->name;
                        if ($invoiceRef) {
                            $desc .= ' (Invoice '.$invoiceRef.')';
                        }
                        FinanceTransaction::query()->create([
                            'type' => 'expense',
                            'category' => 'stock',
                            'inventory_restock_id' => $row->id,
                            'description' => $desc,
                            'amount' => $cost,
                            'staff_id' => $this->staffId(),
                            'transaction_date' => $receivedOn,
                            'notes' => trim(($data['supplier'] ?? '').(! empty($data['notes']) ? ' · '.$data['notes'] : '')),
                        ]);
                    }

                    $this->applyRestockToInventory($row, (int) $line['quantity_received']);
                    $rows->push($row->fresh(['item', 'staff']));
                }

                return $rows;
            });

            $this->audit('inventory.receipt_recorded', [
                'restock_id' => $restocks->first()->id,
                'item_id' => $restocks->first()->inventory_item_id,
                'quantity' => $restocks->sum('quantity_received'),
                'restock_ids' => $restocks->pluck('id')->all(),
                'item_ids' => $restocks->pluck('inventory_item_id')->all(),
                'quantities' => $restocks->pluck('quantity_received')->all(),
                'cost' => $data['cost'] ?? null,
                'stocked_automatically' => true,
            ]);

            return [
                'message' => 'Stock receiving saved and inventory updated automatically.',
                'restock' => $restocks->first(),
                'restocks' => $restocks,
            ];
        };

        $actorId = (int) $request->user()->id;
        $replay = function () use ($operationId, $actorId, $fingerprint): ?JsonResponse {
            $existing = DB::table('receiving_operations')->where('operation_id', $operationId)->first();
            if (! $existing) {
                return null;
            }
            if ((int) $existing->actor_id !== $actorId) {
                return response()->json(['message' => 'This stock receiving operation belongs to another user.'], 403);
            }
            if (! hash_equals($existing->fingerprint, $fingerprint)) {
                return response()->json(['message' => 'This stock receiving operation ID was already used with different details.'], 409);
            }
            $result = json_decode($existing->result ?? '', true);
            if (! is_array($result)) {
                return response()->json(['message' => 'This stock receiving operation requires administrator review.'], 409);
            }

            return response()->json([...$result, 'idempotent_replay' => true]);
        };

        if ($response = $replay()) {
            return $response;
        }

        try {
            $payload = DB::transaction(function () use ($operationId, $actorId, $fingerprint, $execute) {
                DB::table('receiving_operations')->insert([
                    'operation_id' => $operationId,
                    'actor_id' => $actorId,
                    'fingerprint' => $fingerprint,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $payload = $execute();
                DB::table('receiving_operations')->where('operation_id', $operationId)->update([
                    'result' => json_encode($payload, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

                return $payload;
            });
        } catch (QueryException $exception) {
            $message = $exception->getMessage();
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)
                && str_contains($exception->getSql(), 'receiving_operations')
                && (str_contains($message, 'receiving_operations.PRIMARY') || str_contains($message, 'receiving_operations.operation_id') || str_contains($message, "for key 'PRIMARY'"))) {
                if ($response = $replay()) {
                    return $response;
                }
            }
            throw $exception;
        }

        return response()->json($payload, 201);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email', 'unique:staff,email'],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', Rule::in(['admin', 'staff'])],
        ]);

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        // role and verification are never mass-assignable
        $user->forceFill(['role' => $data['role'], 'email_verified_at' => now()])->save();
        $this->audit('user.created', ['target_user_id' => $user->id, 'target_email' => $user->email, 'role' => $user->role]);

        if ($data['role'] === 'staff') {
            Staff::query()->firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make($data['password']),
                    'role' => 'staff',
                ]
            );
        }

        return response()->json(['user' => $user], 201);
    }

    public function updateUser(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id), Rule::unique('staff', 'email')->ignore($user->email, 'email')],
            'role' => ['sometimes', Rule::in(['admin', 'staff', 'pending'])],
            'password' => ['nullable', 'string', Password::defaults()],
        ]);

        if ($user->role === 'rejected') {
            return response()->json(['message' => 'This sign-up was rejected. A rejected account cannot be approved or changed.'], 422);
        }

        if ($user->is(Auth::user()) && ($data['role'] ?? $user->role) !== 'admin') {
            return response()->json(['message' => 'You cannot remove your own admin access.'], 422);
        }

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $roleBefore = $user->role;
        $user->fill(collect($data)->only(['name', 'email'])->all());
        if (isset($data['role'])) {
            $user->forceFill(['role' => $data['role']]);
        }
        $user->save();
        $this->audit('user.updated', [
            'target_user_id' => $user->id,
            'role_before' => $roleBefore,
            'role_after' => $user->role,
            'password_changed' => ! empty($data['password']),
        ]);

        // Keep the linked staff record (attendance, handled-by) in sync.
        // (the User model already moves an existing staff row when email/name change)
        if ($user->role === 'staff') {
            Staff::query()->firstOrCreate(
                ['email' => $user->email],
                ['name' => $user->name, 'password' => $user->getAuthPassword(), 'role' => 'staff']
            );
        }

        return response()->json(['user' => $user]);
    }

    public function updateCheckoutMarkup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'markup_percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,999.99'],
        ]);

        return DB::transaction(function () use ($data): JsonResponse {
            $pricing = DB::table('checkout_pricing')->where('id', 1);
            $before = $pricing->lockForUpdate()->firstOrFail()->markup_percent;
            $pricing->update($data);
            $this->audit('pricing.markup_updated', ['previous_percent' => $before, 'markup_percent' => $data['markup_percent']]);

            return response()->json($data);
        });
    }

    /** @return array<string, mixed> */
    protected function serviceRules(?Service $service = null): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('services', 'name')->ignore($service?->id)],
            'base_price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'rate_per_kg' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'is_active' => ['required', 'boolean'],
            'requires_washer' => [$service ? 'sometimes' : 'required', 'required_with:requires_dryer', 'boolean'],
            'requires_dryer' => [$service ? 'sometimes' : 'required', 'required_with:requires_washer', 'boolean'],
        ];
    }

    public function storeService(Request $request): JsonResponse
    {
        $service = Service::query()->create($request->validate($this->serviceRules()));
        $this->audit('service.created', ['service_id' => $service->id, 'name' => $service->name, 'base_price' => (float) $service->base_price, 'rate_per_kg' => $service->rate_per_kg]);

        return response()->json(['service' => $service], 201);
    }

    /** Price changes apply to new orders only; past orders keep what was charged. */
    public function updateService(Request $request, Service $service): JsonResponse
    {
        $before = ['base_price' => (float) $service->base_price, 'rate_per_kg' => $service->rate_per_kg];
        $service->update($request->validate($this->serviceRules($service)));
        $this->audit('service.updated', ['service_id' => $service->id, 'name' => $service->name, 'before' => json_encode($before), 'base_price' => (float) $service->base_price, 'rate_per_kg' => $service->rate_per_kg, 'active' => $service->is_active]);

        return response()->json(['service' => $service]);
    }

    /** Declines a pending sign-up. The account is kept (as "rejected") with the reason, and cannot sign in until an admin approves it. */
    public function rejectUser(Request $request, User $user): JsonResponse
    {
        if ($user->role !== 'pending') {
            return response()->json(['message' => 'Only accounts waiting for approval can be rejected.'], 422);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']]);

        $user->forceFill(['role' => 'rejected', 'rejection_reason' => $data['reason']])->save();
        $this->audit('user.rejected', ['target_user_id' => $user->id, 'target_email' => $user->email, 'reason' => $data['reason']]);

        return response()->json(['message' => 'Account rejected.']);
    }

    /** @return array<string, mixed> */
    protected function machineRules(?Machine $machine = null): array
    {
        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('machines', 'name')->ignore($machine?->id)],
            'type' => ['required', Rule::in(['washer', 'dryer'])],
            'size' => ['required', Rule::in(['giant', 'titan'])],
            'status' => ['required', Rule::in(['available', 'reserved', 'maintenance', 'out_of_service'])],
        ];
    }

    public function storeMachine(Request $request): JsonResponse
    {
        $machine = Machine::query()->create($request->validate($this->machineRules()));
        $this->audit('machine.created', ['machine_id' => $machine->id, 'name' => $machine->name]);

        return response()->json(['machine' => $machine], 201);
    }

    public function updateMachine(Request $request, Machine $machine): JsonResponse
    {
        $data = $request->validate($this->machineRules($machine));

        $machine->update($data);
        $this->audit('machine.updated', ['machine_id' => $machine->id, 'name' => $machine->name, 'status' => $machine->status]);

        return response()->json(['machine' => $machine]);
    }

    /** Set the wash price per load (and capacity) or a dryer time price for one machine size. */
    public function saveMachineRate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'size' => ['required', Rule::in(['giant', 'titan'])],
            'kind' => ['required', Rule::in(['wash', 'dry'])],
            'minutes' => ['required_if:kind,dry', 'nullable', 'integer', 'min:10', 'max:120', 'multiple_of:10'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'capacity_kg' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $minutes = $data['kind'] === 'wash' ? 0 : (int) $data['minutes'];

        $rate = MachineRate::query()->firstOrNew(['size' => $data['size'], 'kind' => $data['kind'], 'minutes' => $minutes]);
        $before = $rate->exists ? (float) $rate->price : null;
        $rate->fill(['price' => $data['price'], 'capacity_kg' => $data['kind'] === 'wash' ? ($data['capacity_kg'] ?? $rate->capacity_kg) : null])->save();
        $this->audit('machine_rate.saved', ['size' => $rate->size, 'kind' => $rate->kind, 'minutes' => $rate->minutes, 'before' => $before, 'price' => (float) $rate->price]);

        return response()->json(['rate' => $rate]);
    }

    public function destroyMachineRate(MachineRate $rate): JsonResponse
    {
        if ($rate->kind === 'wash') {
            return response()->json(['message' => 'A wash price cannot be removed; change it instead.'], 422);
        }
        $rate->delete();
        $this->audit('machine_rate.deleted', ['size' => $rate->size, 'minutes' => $rate->minutes]);

        return response()->json(['message' => 'Drying time removed.']);
    }

    public function destroyMachine(Machine $machine): JsonResponse
    {
        if ($machine->transactions()->exists()) {
            return response()->json(['message' => "{$machine->name} has order history and cannot be deleted. Set it to Out of service instead."], 422);
        }

        $machine->delete();
        $this->audit('machine.deleted', ['machine_id' => $machine->id, 'name' => $machine->name]);

        return response()->json(['message' => 'Machine deleted.']);
    }
}
