<?php

namespace App\Http\Controllers;

use App\Mail\LaundryReadyMail;
use App\Mail\TransactionReceiptMail;
use App\Models\AuditLog;
use App\Models\BasketTag;
use App\Models\BillStatement;
use App\Models\Customer;
use App\Models\FinanceTransaction;
use App\Models\GarmentType;
use App\Models\HistoricalRecord;
use App\Models\InventoryAdjustment;
use App\Models\InventoryItem;
use App\Models\LaundryTransaction;
use App\Models\Machine;
use App\Models\MachineCleaning;
use App\Models\MachineRate;
use App\Models\Notification;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\TransactionGarment;
use App\Models\TransactionItem;
use App\Models\TransactionMachine;
use App\Models\TransactionStatusLog;
use App\Services\FcmService;
use App\Services\SmsService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StaffApiController extends Controller
{
    protected function staffId(): ?int
    {
        $user = Auth::user();
        if (! $user) {
            return null;
        }

        return Staff::query()->where('email', $user->email)->value('id');
    }

    /** Staff may only add customers and record transactions while clocked in (and not yet clocked out) today. */
    protected function offDutyResponse(): ?JsonResponse
    {
        if (Auth::user()?->role !== 'staff') {
            return null;
        }

        $onDuty = StaffAttendance::query()
            ->where('staff_id', $this->staffId())
            ->whereDate('work_date', today())
            ->whereNotNull('clock_in')
            ->whereNull('clock_out')
            ->exists();

        return $onDuty ? null : response()->json(['message' => 'Clock in on the Attendance page before adding customers or recording transactions.'], 403);
    }

    public function recordCoinMovement(Request $request): JsonResponse
    {
        if ($blocked = $this->offDutyResponse()) {
            return $blocked;
        }

        $data = $request->validate([
            'direction' => ['required', Rule::in(['collected', 'sent_to_cashier'])],
            'counts' => ['required', 'array:1,5,10,20'],
            'counts.*' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        $context = [];
        $amount = 0;
        foreach ($data['counts'] as $peso => $pieces) {
            if ($pieces > 0) {
                $context["PHP_{$peso}_pcs"] = (int) $pieces;
                $amount += $peso * $pieces;
            }
        }
        if (! $amount) {
            throw ValidationException::withMessages(['counts' => 'Enter at least one coin.']);
        }

        $context['pieces'] = array_sum($context);
        $context['amount_php'] = $amount;
        AuditLog::query()->create([
            'user_id' => $request->user()->id,
            'user_email' => $request->user()->email,
            'ip' => $request->ip(),
            'action' => 'coins.'.$data['direction'],
            'context' => $context,
            'created_at' => now(),
        ]);

        return response()->json($context, 201);
    }

    /** Bootstrap data for staff dashboard UI */
    public function bootstrap(): JsonResponse
    {
        $staffId = $this->staffId();

        $garments = GarmentType::query()->orderBy('name')->get(['id', 'name', 'is_custom']);
        $services = Service::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'base_price', 'rate_per_kg', 'requires_washer', 'requires_dryer']);
        // Machines remain a configurable self-service price list. They are not an
        // operational tracking board, so no current order, timer, or progress data is exposed.
        $machines = Machine::query()->orderBy('name')->get(['id', 'name', 'type', 'size', 'status', 'lifetime_usage_count', 'remaining_maintenance_uses']);
        $machineRates = MachineRate::query()->orderBy('size')->orderBy('kind')->orderBy('minutes')->get(['size', 'kind', 'minutes', 'price', 'capacity_kg']);
        $baskets = BasketTag::query()->orderBy('code')->get(['id', 'code', 'status']);
        $inventory = InventoryItem::query()->with('category:id,name')->orderBy('name')->get();
        $activeInventory = $inventory->filter(fn ($i) => ($i->status ?? 'active') === 'active')->values();
        $archivedInventory = $inventory->filter(fn ($i) => ($i->status ?? 'active') !== 'active')->values();
        $customers = Customer::query()
            ->withCount('transactions')
            ->withMax('transactions', 'created_at')
            ->orderBy('name')
            ->get(['id', 'name', 'contact_number', 'email']);

        $activeLaundry = LaundryTransaction::query()
            ->with([
                'customer:id,name,contact_number,email',
                'basketTag:id,code',
                'service:id,name',
                'machineUsages.machine:id,name,type',
                'detergent:id,name,unit,unit_price',
                'handledBy:id,name',
                'garmentTypes:id,name',
                'inventoryItems:id,name,unit',
            ])
            ->whereIn('status', ['pending', 'processing', 'ready_for_pickup'])
            ->latest()
            ->limit(50)
            ->get();

        // Who currently holds each basket: the customer of its latest unfinished order.
        $basketAssignments = LaundryTransaction::query()
            ->with('customer:id,name')
            ->whereNotNull('basket_tag_id')
            ->whereIn('status', ['pending', 'processing', 'ready_for_pickup'])
            ->latest()
            ->get()
            ->unique('basket_tag_id')
            ->mapWithKeys(fn ($t) => [$t->basket_tag_id => [
                'order_id' => $t->id,
                'customer' => $t->customer?->name,
                'order_status' => $t->status,
            ]])
            ->all();

        $attendance = null;
        $recentAttendance = collect();
        if ($staffId) {
            $attendance = StaffAttendance::query()
                ->where('staff_id', $staffId)
                ->whereDate('work_date', today())
                ->orderByDesc('id')
                ->first();
            $recentAttendance = StaffAttendance::query()
                ->where('staff_id', $staffId)
                ->orderByDesc('work_date')
                ->orderByDesc('id')
                ->limit(30)
                ->get();
        }

        $snacks = $activeInventory->filter(fn ($i) => in_array(optional($i->category)->name, ['Snack/Drink', 'Supply', 'Supplies'], true)
            && $i->is_sellable && (float) $i->unit_price > 0)->values();
        $detergents = $activeInventory->filter(fn ($i) => in_array(optional($i->category)->name, ['Detergent', 'Consumable'], true)
            && $i->is_sellable && (float) $i->unit_price > 0)->values();

        $customersWithStats = $customers->map(function ($c) {
            return [
                'id' => $c->id,
                'name' => $c->name,
                'contact_number' => $c->contact_number,
                'email' => $c->email,
                'orders_count' => $c->transactions_count,
                'last_service' => $c->transactions_max_created_at,
            ];
        });

        $lowStockItems = $activeInventory->filter(fn ($i) => $i->isLowStock())->values();
        $dbNotifications = Notification::query()
            ->where('is_read', false)
            ->latest()
            ->limit(20)
            ->get(['id', 'type', 'message', 'is_read', 'created_at']);

        $notifications = $dbNotifications->map(fn ($n) => [
            'id' => $n->id,
            'type' => $n->type,
            'message' => $n->message,
            'created_at' => $n->created_at,
            'source' => 'db',
        ])->values();

        // Always surface live low-stock as alerts (even if no notification row yet)
        foreach ($lowStockItems as $item) {
            $notifications->push([
                'id' => 'stock-'.$item->id,
                'type' => 'low_stock',
                'message' => $item->name.' is low on stock ('.$item->quantity_on_hand.' '.$item->unit.' left).',
                'created_at' => now(),
                'source' => 'live',
            ]);
        }

        return response()->json([
            'user' => [
                'id' => Auth::id(),
                'name' => Auth::user()->name,
                'email' => Auth::user()->email,
                'role' => Auth::user()->role ?? 'staff',
            ],
            'staff_id' => $staffId,
            'garment_types' => $garments,
            'services' => $services,
            'markup_percent' => DB::table('checkout_pricing')->where('id', 1)->firstOrFail()->markup_percent,
            'machines' => $machines,
            'machine_rates' => $machineRates,
            'server_now' => now()->toIso8601String(),
            'baskets' => $baskets->map(fn ($b) => [
                'id' => $b->id,
                'code' => $b->code,
                'status' => $b->status,
                'assigned' => $basketAssignments[$b->id] ?? null,
            ])->values(),
            'available_baskets' => $baskets->where('status', 'available')->reject(fn ($b) => isset($basketAssignments[$b->id]))->values(),
            'inventory' => $activeInventory->values(),
            'archived_inventory' => $archivedInventory->values(),
            'archive_records' => InventoryAdjustment::archiveFeed(),
            'snacks' => $snacks,
            'detergents' => $detergents,
            'customers' => $customersWithStats,
            'active_laundry' => $this->withNotifyUrls($activeLaundry),
            'attendance_today' => $attendance,
            'attendance_recent' => $recentAttendance,
            'low_stock_count' => $lowStockItems->count(),
            'reported_low_stock_ids' => Notification::query()
                ->where('type', 'low_stock')->where('is_read', false)
                ->where('notifiable_type', InventoryItem::class)
                ->pluck('notifiable_id')->values(),
            'active_laundry_count' => LaundryTransaction::query()->whereIn('status', ['pending', 'processing', 'ready_for_pickup'])->count(),
            'notifications' => $notifications,
        ]);
    }

    public function saveTransaction(Request $request): JsonResponse
    {
        if ($blocked = $this->offDutyResponse()) {
            return $blocked;
        }

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:120'],
            'transaction_type' => ['required', Rule::in(['drop_off', 'self_service'])],
            'basket_code' => ['nullable', 'string', 'max:20'],
            'service_id' => ['nullable', 'integer'],
            'service_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'machines' => ['nullable', 'array', 'max:20'],
            'machines.*.machine_id' => ['required', 'integer', 'distinct'],
            'machines.*.minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'machines.*.uses' => ['nullable', 'integer', 'min:1', 'max:12'],
            'pay_later' => ['nullable', 'boolean'],
            'load_weight_kg' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'detergent_item_id' => ['nullable', 'integer'],
            'detergent_quantity' => ['nullable', 'integer', 'min:0', 'max:99'],
            'garments' => ['nullable', 'array'],
            'garments.*.name' => ['required_with:garments', 'string', 'max:80'],
            'garments.*.quantity' => ['required_with:garments', 'integer', 'min:1', 'max:999'],
            'items' => ['nullable', 'array'],
            'items.*.inventory_item_id' => [
                'required_with:items',
                'integer',
            ],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'cash_tendered' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'total_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100000'],
            'operation_id' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        // Purchase-only transactions have no service or garments and are never queued.
        $purchaseOnly = $data['transaction_type'] === 'drop_off'
            && empty($data['service_id'])
            && (float) $data['service_amount'] == 0.0
            && (int) ($data['detergent_quantity'] ?? 0) <= 0
            && collect($data['garments'] ?? [])->sum('quantity') <= 0;
        if ($purchaseOnly && empty($data['items'])) {
            return response()->json(['message' => 'Add a service or at least one inventory item.'], 422);
        }

        $payLater = (bool) ($data['pay_later'] ?? false);
        if ($payLater && ($data['transaction_type'] !== 'drop_off' || $purchaseOnly)) {
            return response()->json(['message' => 'Only drop-off laundry can be paid on release.'], 422);
        }

        $cash = (float) ($data['cash_tendered'] ?? 0);
        $total = (float) $data['total_amount'];
        if (! $payLater && $cash + 0.001 < $total) {
            return response()->json(['message' => 'Cash tendered is less than total amount.'], 422);
        }

        $staffId = $this->staffId();
        $operationId = $data['operation_id'];
        $fingerprint = $this->transactionOperationFingerprint($data);
        $actorId = (int) Auth::id();

        $existing = LaundryTransaction::query()
            ->where('operation_id', $operationId)
            ->first();
        if ($existing) {
            return $this->resolveIdempotentReplay($existing, $actorId, $fingerprint);
        }

        $request->validate([
            'machines.*.machine_id' => ['required', 'integer', 'exists:machines,id'],
            'detergent_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'items.*.inventory_item_id' => ['required_with:items', 'integer', Rule::exists('inventory_items', 'id')->where('status', 'active')],
        ]);
        $customer = isset($data['customer_id']) ? Customer::query()->find($data['customer_id']) : null;
        if (isset($data['customer_id']) && ! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Choose an existing customer.']);
        }

        try {
            $tx = DB::transaction(function () use ($data, $customer, $cash, $total, $staffId, $purchaseOnly, $payLater, $operationId, $fingerprint, $actorId) {
                $service = isset($data['service_id']) ? Service::query()->lockForUpdate()->find($data['service_id']) : null;
                if (isset($data['service_id']) && ! $service) {
                    throw ValidationException::withMessages(['service_id' => 'Choose an existing service.']);
                }
                if (! $purchaseOnly && ($service === null || ! $service->is_active || $service->requires_washer === null || $service->requires_dryer === null)) {
                    throw ValidationException::withMessages(['service_id' => 'Service requires administrator configuration.']);
                }
                $requiredTypes = [];
                if ($service?->requires_washer) {
                    $requiredTypes[] = 'washer';
                }
                if ($service?->requires_dryer) {
                    $requiredTypes[] = 'dryer';
                }
                $selectedTypes = Machine::query()->whereIn('id', collect($data['machines'] ?? [])->pluck('machine_id'))->pluck('type')->all();
                if (array_diff($requiredTypes, $selectedTypes) !== []) {
                    throw ValidationException::withMessages(['machines' => 'Select the required washer or dryer for this service.']);
                }
                if (! $customer) {
                    $customer = Customer::create([
                        'first_name' => trim((string) $data['customer_name']),
                        'last_name' => '',
                        'contact_number' => null,
                    ]);
                }
                $basketId = null;
                if (! $purchaseOnly && ! empty($data['basket_code']) && $data['transaction_type'] === 'drop_off') {
                    $basket = BasketTag::query()->where('code', $data['basket_code'])->first();
                    if (! $basket) {
                        throw ValidationException::withMessages([
                            'basket_code' => 'That basket is no longer available. Choose another basket or continue without one.',
                        ]);
                    }
                    $holder = LaundryTransaction::query()
                        ->with('customer:id,name')
                        ->where('basket_tag_id', $basket->id)
                        ->whereIn('status', ['pending', 'processing', 'ready_for_pickup'])
                        ->first();
                    if ($holder || $basket->status !== 'available') {
                        throw ValidationException::withMessages([
                            'basket_code' => "Basket {$basket->code} is already in use by ".($holder->customer?->name ?? 'another customer').'. Pick another basket or continue without one.',
                        ]);
                    }
                    $basket->update(['status' => 'in_use']);
                    $basketId = $basket->id;
                }

                $usages = [];
                $dropOffPlans = [];
                if ($data['transaction_type'] === 'self_service') {
                    $rates = MachineRate::query()->get();
                    foreach ($data['machines'] ?? [] as $line) {
                        $machine = Machine::query()->lockForUpdate()->findOrFail($line['machine_id']);
                        if ($machine->status !== 'available') {
                            throw ValidationException::withMessages([
                                'machines' => "{$machine->name} is not available right now. Pick another machine.",
                            ]);
                        }
                        $isWasher = $machine->type === 'washer';
                        $minutes = $isWasher ? MachineRate::WASH_MINUTES : (int) ($line['minutes'] ?? 0);
                        $rate = $rates->first(fn ($r) => $r->size === $machine->size
                            && $r->kind === ($isWasher ? 'wash' : 'dry')
                            && ($isWasher || $r->minutes === $minutes));
                        if (! $rate) {
                            throw ValidationException::withMessages([
                                'machines' => "Pick a valid drying time for {$machine->name}.",
                            ]);
                        }
                        $usages[] = ['machine' => $machine, 'type' => $machine->type, 'minutes' => $minutes, 'price' => (float) $rate->price];
                    }
                } elseif (! empty($data['machines'])) {
                    foreach ($data['machines'] as $line) {
                        $machine = Machine::query()->lockForUpdate()->findOrFail($line['machine_id']);
                        if ($machine->status !== 'available') {
                            throw ValidationException::withMessages([
                                'machines' => "{$machine->name} is not available right now. Pick another machine.",
                            ]);
                        }
                        $dropOffPlans[] = ['machine' => $machine, 'uses' => (int) ($line['uses'] ?? 1)];
                    }
                }

                $detergentQty = (int) ($data['detergent_quantity'] ?? 0);
                $detergentId = $data['detergent_item_id'] ?? null;
                if ($detergentQty <= 0) {
                    $detergentId = null;
                }

                $subtotal = 0.0;
                $serviceId = $data['service_id'] ?? null;
                if ($data['transaction_type'] === 'drop_off' && ! empty($data['service_id'])) {
                    $subtotal = (float) $service->base_price;
                } elseif ($data['transaction_type'] === 'self_service') {
                    $subtotal = $usages === [] ? (float) $service->base_price : array_sum(array_column($usages, 'price'));
                    if (abs($subtotal - (float) $data['service_amount']) > 0.01) {
                        throw ValidationException::withMessages([
                            'service_amount' => 'Machine charge does not match current rates. Please refresh and try again.',
                        ]);
                    }
                }
                foreach ($data['items'] ?? [] as $line) {
                    $item = InventoryItem::query()->lockForUpdate()->findOrFail($line['inventory_item_id']);
                    if ($item->status !== 'active' || ! $item->is_sellable) {
                        throw ValidationException::withMessages([
                            'items' => "{$item->name} is no longer available for sale. Refresh inventory and try again.",
                        ]);
                    }
                    if ((float) $item->unit_price <= 0) {
                        throw ValidationException::withMessages([
                            'items' => "{$item->name} has no sale price configured and cannot be sold.",
                        ]);
                    }
                    $subtotal += (float) $item->unit_price * (int) $line['quantity'];
                }
                if ($detergentId && $detergentQty > 0) {
                    $det = InventoryItem::query()->lockForUpdate()->findOrFail($detergentId);
                    if ($det->status !== 'active' || ! $det->is_sellable) {
                        throw ValidationException::withMessages([
                            'detergent_item_id' => "{$det->name} is no longer available. Refresh inventory and try again.",
                        ]);
                    }
                    if ((float) $det->unit_price <= 0) {
                        throw ValidationException::withMessages([
                            'detergent_item_id' => "{$det->name} has no sale price configured and cannot be sold.",
                        ]);
                    }
                    $subtotal += (float) $det->unit_price * $detergentQty;
                }
                $rate = DB::table('checkout_pricing')->where('id', 1)->lockForUpdate()->firstOrFail()->markup_percent;
                $subtotalCents = (int) round($subtotal * 100);
                $basisPoints = (int) round((float) $rate * 100);
                $markupCents = intdiv($subtotalCents * $basisPoints + 5000, 10000);
                if ($subtotalCents + $markupCents !== (int) round($total * 100)) {
                    throw ValidationException::withMessages([
                        'total_amount' => 'Total does not match current prices. Please refresh and try again.',
                    ]);
                }

                $txn = LaundryTransaction::query()->create([
                    'customer_id' => $customer->id,
                    'basket_tag_id' => $basketId,
                    'machine_id' => $usages[0]['machine']->id ?? $dropOffPlans[0]['machine']->id ?? null,
                    'machine_time_slot_id' => null,
                    'service_id' => $serviceId,
                    'detergent_item_id' => $detergentId,
                    'detergent_quantity' => $detergentQty,
                    'handled_by' => $staffId,
                    'transaction_type' => $data['transaction_type'],
                    // Self-service is a completed counter sale. Do not create a machine-progress task.
                    'status' => ($purchaseOnly || $data['transaction_type'] === 'self_service') ? 'claimed' : 'pending',
                    'payment_status' => $payLater ? 'unpaid' : 'paid',
                    'subtotal' => $subtotal,
                    'markup_percent' => $rate,
                    'total_amount' => $total,
                    'cash_tendered' => $payLater ? null : $cash,
                    'change_given' => $payLater ? null : $cash - $total,
                    'notes' => $data['notes'] ?? null,
                    'load_weight_kg' => $data['load_weight_kg'] ?? null,
                    'cycle_minutes' => $usages ? max(array_column($usages, 'minutes')) : null,
                ]);
                $txn->forceFill([
                    'operation_id' => $operationId,
                    'operation_actor_id' => $actorId,
                    'operation_fingerprint' => $fingerprint,
                    'requires_washer_snapshot' => $service?->requires_washer ?? false,
                    'requires_dryer_snapshot' => $service?->requires_dryer ?? false,
                ])->save();

                foreach ($usages as $u) {
                    TransactionMachine::query()->create([
                        'laundry_transaction_id' => $txn->id,
                        'machine_id' => $u['machine']->id,
                        'minutes' => $u['minutes'],
                        'price' => $u['price'],
                    ]);

                    $remaining = max(0, (int) $u['machine']->remaining_maintenance_uses - 1);
                    $u['machine']->increment('lifetime_usage_count');
                    $u['machine']->update(['remaining_maintenance_uses' => $remaining]);
                    if ($remaining <= 1) {
                        Notification::query()->firstOrCreate([
                            'type' => 'machine_maintenance',
                            'notifiable_type' => Machine::class,
                            'notifiable_id' => $u['machine']->id,
                            'is_read' => false,
                        ], [
                            'message' => $u['machine']->name.($remaining === 0 ? ' requires cleaning.' : ' has one use left before cleaning is due.'),
                        ]);
                    }
                }

                foreach ($dropOffPlans as $plan) {
                    TransactionMachine::query()->create([
                        'laundry_transaction_id' => $txn->id,
                        'machine_id' => $plan['machine']->id,
                        'minutes' => 0,
                        'price' => 0,
                        'usage_count' => 0,
                        'planned_usage_count' => $plan['uses'],
                    ]);
                }

                foreach ($data['garments'] ?? [] as $g) {
                    if ((int) $g['quantity'] <= 0) {
                        continue;
                    }
                    $type = GarmentType::query()->firstOrCreate(
                        ['name' => $g['name']],
                        ['is_custom' => true]
                    );
                    TransactionGarment::query()->updateOrCreate(
                        [
                            'laundry_transaction_id' => $txn->id,
                            'garment_type_id' => $type->id,
                        ],
                        ['quantity' => (int) $g['quantity']]
                    );
                }

                foreach ($data['items'] ?? [] as $line) {
                    $item = InventoryItem::query()->lockForUpdate()->findOrFail($line['inventory_item_id']);
                    if ($item->status !== 'active' || ! $item->is_sellable) {
                        throw ValidationException::withMessages([
                            'items' => "{$item->name} is no longer available for sale. Refresh inventory and try again.",
                        ]);
                    }
                    $qty = (int) $line['quantity'];
                    if ($item->quantity_on_hand < $qty) {
                        throw ValidationException::withMessages([
                            'items' => "Not enough stock for {$item->name} ({$item->quantity_on_hand} left).",
                        ]);
                    }
                    $unit = (float) $item->unit_price;
                    TransactionItem::query()->create([
                        'laundry_transaction_id' => $txn->id,
                        'inventory_item_id' => $item->id,
                        'quantity' => $qty,
                        'unit_price' => $unit,
                        'line_total' => $unit * $qty,
                    ]);
                    $item->decrement('quantity_on_hand', $qty);
                    $item->logMovement(-$qty, "Sold · order #{$txn->id}", $staffId);
                }

                if ($detergentId && $detergentQty > 0) {
                    $det = InventoryItem::query()->lockForUpdate()->findOrFail($detergentId);
                    if ($det->status !== 'active' || ! $det->is_sellable) {
                        throw ValidationException::withMessages([
                            'detergent_item_id' => "{$det->name} is no longer available. Refresh inventory and try again.",
                        ]);
                    }
                    if ($det->quantity_on_hand < $detergentQty) {
                        throw ValidationException::withMessages([
                            'detergent_quantity' => "Not enough stock for {$det->name} ({$det->quantity_on_hand} left).",
                        ]);
                    }
                    $det->decrement('quantity_on_hand', $detergentQty);
                    $det->logMovement(-$detergentQty, "Used for order #{$txn->id}", $staffId);
                }

                TransactionStatusLog::query()->create([
                    'laundry_transaction_id' => $txn->id,
                    'status' => $txn->status,
                    'changed_by' => $staffId,
                    'changed_at' => now(),
                ]);

                if (! $payLater) {
                    FinanceTransaction::query()->create([
                        'type' => 'income',
                        'description' => ($purchaseOnly ? 'Inventory purchase #' : 'Laundry order #').$txn->id,
                        'amount' => $total,
                        'staff_id' => $staffId,
                        'laundry_transaction_id' => $txn->id,
                        'transaction_date' => today(),
                    ]);
                }

                $auditWho = ['user_id' => Auth::id(), 'user_email' => Auth::user()?->email, 'ip' => request()->ip()];
                $auditContext = ['order_id' => $txn->id, 'total' => (float) $txn->total_amount, 'markup_percent' => $rate, 'markup_amount' => $markupCents / 100, 'type' => $txn->transaction_type];
                AuditLog::query()->create([
                    ...$auditWho,
                    'action' => 'order.created',
                    'context' => $auditContext,
                    'created_at' => now(),
                ]);
                if (! app()->runningUnitTests()) {
                    Log::channel('audit')->info('order.created', [...$auditWho, ...$auditContext]);
                }

                return $txn->load(['customer', 'basketTag', 'service', 'inventoryItems', 'garmentTypes', 'machineUsages.machine:id,name,type']);
            });
        } catch (QueryException $e) {
            $error = strtolower($e->getMessage());
            if (in_array((string) $e->getCode(), ['23000', '23505'], true) && (str_contains($error, 'laundry_transactions_operation_id_unique') || str_contains($error, 'laundry_transactions.operation_id'))) {
                $existing = LaundryTransaction::query()
                    ->where('operation_id', $operationId)
                    ->first();
                if ($existing) {
                    return $this->resolveIdempotentReplay($existing, $actorId, $fingerprint);
                }
            }

            throw $e;
        }

        $notifyUrl = app(FcmService::class)->webConfig() !== null
            ? URL::temporarySignedRoute('notify.show', now()->addDays(14), ['transaction' => $tx->id])
            : null;

        $tx->loadMissing('customer:id,name,first_name,email');

        return response()->json([
            'notify_url' => $notifyUrl,
            'message' => 'Transaction saved',
            'transaction' => $tx,
            'change_given' => (float) $tx->change_given,
        ]);
    }

    /**
     * Build a canonical SHA-256 fingerprint for a validated transaction payload.
     *
     * @param  array<string, mixed>  $data
     */
    private function transactionOperationFingerprint(array $data): string
    {
        $machines = collect($data['machines'] ?? [])
            ->map(fn (array $m): array => [
                'machine_id' => (int) $m['machine_id'],
                'minutes' => isset($m['minutes']) ? (int) $m['minutes'] : null,
                'uses' => isset($m['uses']) ? (int) $m['uses'] : null,
            ])
            ->values()
            ->all();

        $items = collect($data['items'] ?? [])
            ->map(fn (array $i): array => [
                'inventory_item_id' => (int) $i['inventory_item_id'],
                'quantity' => (int) $i['quantity'],
            ])
            ->values()
            ->all();

        $garments = collect($data['garments'] ?? [])
            ->map(fn (array $g): array => [
                'name' => trim((string) $g['name']),
                'quantity' => (int) $g['quantity'],
            ])
            ->values()
            ->all();

        $canonical = [
            'authenticated_user_id' => (int) Auth::id(),
            'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            'customer_name' => isset($data['customer_name']) ? trim((string) $data['customer_name']) : null,
            'transaction_type' => (string) $data['transaction_type'],
            'basket_code' => isset($data['basket_code']) && $data['basket_code'] !== '' ? trim((string) $data['basket_code']) : null,
            'service_id' => isset($data['service_id']) ? (int) $data['service_id'] : null,
            'service_amount' => round((float) $data['service_amount'], 2),
            'machines' => $machines,
            'pay_later' => (bool) ($data['pay_later'] ?? false),
            'load_weight_kg' => isset($data['load_weight_kg']) ? round((float) $data['load_weight_kg'], 2) : null,
            'detergent_item_id' => isset($data['detergent_item_id']) ? (int) $data['detergent_item_id'] : null,
            'detergent_quantity' => (int) ($data['detergent_quantity'] ?? 0),
            'garments' => $garments,
            'items' => $items,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            'cash_tendered' => isset($data['cash_tendered']) ? round((float) $data['cash_tendered'], 2) : null,
            'total_amount' => round((float) $data['total_amount'], 2),
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    /**
     * Resolve an idempotent replay or reject actor/payload mismatches.
     */
    private function resolveIdempotentReplay(LaundryTransaction $existing, int $staffId, string $fingerprint): JsonResponse
    {
        if ((int) $existing->operation_actor_id !== $staffId) {
            return response()->json([
                'message' => 'This operation identifier belongs to another staff member.',
            ], 403);
        }

        if (! hash_equals((string) $existing->operation_fingerprint, $fingerprint)) {
            return response()->json([
                'message' => 'This operation identifier was already used with different transaction details.',
            ], 409);
        }

        $existing->load(['customer', 'basketTag', 'service', 'inventoryItems', 'garmentTypes', 'machineUsages.machine:id,name,type']);
        $existing->loadMissing('customer:id,name,first_name,email');

        $notifyUrl = app(FcmService::class)->webConfig() !== null
            ? URL::temporarySignedRoute('notify.show', now()->addDays(14), ['transaction' => $existing->id])
            : null;

        return response()->json([
            'notify_url' => $notifyUrl,
            'message' => 'Transaction saved',
            'transaction' => $existing,
            'change_given' => (float) $existing->change_given,
            'idempotent_replay' => true,
        ]);
    }

    public function updateStatus(Request $request, LaundryTransaction $transaction): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'processing', 'ready_for_pickup', 'claimed'])],
            'cash_tendered' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        if ($transaction->status === 'claimed') {
            return response()->json(['message' => 'This order is already claimed and cannot be changed.'], 422);
        }

        if ($data['status'] === $transaction->status) {
            return response()->json(['message' => 'Already up to date.', 'transaction' => $transaction, 'notify' => null]);
        }

        $allowed = [
            'pending' => ['processing'],
            'processing' => ['pending', 'ready_for_pickup'],
            'ready_for_pickup' => ['processing', 'claimed'],
            'cancelled' => [],
        ];
        if (! in_array($data['status'], $allowed[$transaction->status] ?? [], true)) {
            return response()->json(['message' => "An order cannot move from {$transaction->status} to {$data['status']}."], 422);
        }
        $previousStatus = $transaction->status;

        $staffId = $this->staffId();

        // Laundry accepted without payment is paid when it is released to the customer.
        $cash = (float) ($data['cash_tendered'] ?? 0);

        $updated = DB::transaction(function () use ($transaction, $data, $staffId, $cash, $previousStatus) {
            $order = LaundryTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($order->status !== $previousStatus) {
                return false;
            }
            $collect = $data['status'] === 'claimed' && $order->payment_status === 'unpaid';
            if ($collect && $cash + 0.001 < (float) $order->total_amount) {
                abort(response()->json(['message' => 'Collect the full amount of '.number_format((float) $order->total_amount, 2).' before releasing this laundry.', 'amount_due' => (float) $order->total_amount], 422));
            }
            if ($data['status'] === 'ready_for_pickup' && $order->transaction_type === 'drop_off') {
                $this->commitPlannedMachineUses($order);
            }
            $order->update(['status' => $data['status']]);
            if ($collect) {
                $order->update([
                    'payment_status' => 'paid',
                    'cash_tendered' => $cash,
                    'change_given' => $cash - (float) $order->total_amount,
                ]);
                FinanceTransaction::query()->create([
                    'type' => 'income',
                    'description' => 'Laundry order #'.$order->id.' (paid on release)',
                    'amount' => $order->total_amount,
                    'staff_id' => $staffId,
                    'laundry_transaction_id' => $order->id,
                    'transaction_date' => today(),
                ]);
            }
            TransactionStatusLog::query()->create([
                'laundry_transaction_id' => $order->id,
                'status' => $data['status'],
                'changed_by' => $staffId,
                'changed_at' => now(),
            ]);

            if ($data['status'] === 'claimed' && $order->basket_tag_id) {
                $stillHeld = LaundryTransaction::query()
                    ->where('basket_tag_id', $order->basket_tag_id)
                    ->where('id', '!=', $order->id)
                    ->whereIn('status', ['pending', 'processing', 'ready_for_pickup'])
                    ->exists();
                if (! $stillHeld) {
                    BasketTag::query()->where('id', $order->basket_tag_id)->update(['status' => 'available']);
                }
            }

            return ['collected' => $collect];
        });

        if (! $updated) {
            return response()->json(['message' => 'This order changed while the request was being processed. Refresh and try again.'], 409);
        }

        $this->audit('order.status_changed', ['order_id' => $transaction->id, 'from' => $previousStatus, 'to' => $data['status']]);

        $notify = $data['status'] === 'ready_for_pickup'
            ? $this->notifyCustomerReady($transaction->fresh(['customer', 'basketTag']))
            : null;

        return response()->json(['message' => 'Status updated', 'transaction' => $transaction->fresh(), 'notify' => $notify, 'change_given' => $updated['collected'] ? (float) $transaction->fresh()->change_given : null]);
    }

    /**
     * Tell the customer their laundry is ready (email + SMS). A failure here never blocks the
     * status change; each channel reports sent | logged | skipped | failed.
     *
     * @return array{email: string, sms: string, push: string}
     */
    protected function notifyCustomerReady(LaundryTransaction $transaction): array
    {
        $customer = $transaction->customer;
        $result = ['email' => 'skipped', 'sms' => 'skipped', 'push' => 'skipped'];

        if ($customer?->email && ! $transaction->email_sent_at) {
            try {
                Mail::to($customer->email)->send(new LaundryReadyMail($transaction));
                $live = ! in_array(config('mail.default'), ['log', 'array'], true);
                $result['email'] = $live ? 'sent' : 'logged';
                if ($live) {
                    $transaction->update(['email_sent_at' => now()]);
                }
            } catch (Throwable $e) {
                Log::warning('Ready-for-pickup email failed', ['order_id' => $transaction->id, 'error' => $e->getMessage()]);
                $result['email'] = 'failed';
            }
        }

        if ($customer?->contact_number && ! $transaction->sms_sent_at) {
            $sms = app(SmsService::class);
            $code = $transaction->basketTag?->code ?? '#'.$transaction->id;
            $ok = $sms->send($customer->contact_number, "SSK Laba Dami: Hi {$customer->name}, your laundry (basket {$code}) is ready for pickup.");
            $result['sms'] = ! $ok ? 'failed' : ($sms->isLive() ? 'sent' : 'logged');
            if ($ok && $sms->isLive()) {
                $transaction->update(['sms_sent_at' => now()]);
            }
        }

        $pushToken = Cache::get("fcm:order:{$transaction->id}");
        if ($pushToken) {
            $fcm = app(FcmService::class);
            if (! $fcm->isConfigured()) {
                $result['push'] = 'logged';
            } else {
                $code = $transaction->basketTag?->code ?? '#'.$transaction->id;
                $outcome = $fcm->send($pushToken, 'Your laundry is ready', "Order {$code} is ready for pickup at SSK Laba Dami.", url('/'));
                $result['push'] = $outcome === 'sent' ? 'sent' : 'failed';
                if ($outcome !== 'failed') {
                    Cache::forget("fcm:order:{$transaction->id}");
                }
            }
        }

        $this->audit('order.customer_notified', ['order_id' => $transaction->id, ...$result]);

        return $result;
    }

    /**
     * Cancel an order: it leaves all sales totals, stock is returned and the
     * order is kept in the archive records with the reason.
     */
    public function cancelTransaction(Request $request, LaundryTransaction $transaction): JsonResponse
    {
        $this->authorize('cancel', $transaction);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        DB::transaction(function () use ($transaction, $data) {
            $order = LaundryTransaction::query()->lockForUpdate()->findOrFail($transaction->id);

            // A claimed laundry order is done; a claimed snacks/drinks sale can still be voided.
            $isPurchaseOnly = $order->transaction_type === 'drop_off'
                && ! $order->service_id
                && ! $order->detergent_item_id
                && ! $order->garmentTypes()->exists();
            if ($order->status === 'cancelled' || ($order->status === 'claimed' && ! $isPurchaseOnly)) {
                throw ValidationException::withMessages([
                    'status' => "A {$order->status} order cannot be cancelled.",
                ]);
            }

            foreach ($order->inventoryItems as $item) {
                $item->increment('quantity_on_hand', (int) $item->pivot->quantity);
                $item->logMovement((int) $item->pivot->quantity, "Returned · order #{$order->id} cancelled", $this->staffId());
            }
            if ($order->detergent_item_id && $order->detergent_quantity > 0) {
                $det = InventoryItem::query()->find($order->detergent_item_id);
                $det?->increment('quantity_on_hand', (int) $order->detergent_quantity);
                $det?->logMovement((int) $order->detergent_quantity, "Returned · order #{$order->id} cancelled", $this->staffId());
            }
            if ($order->basket_tag_id) {
                BasketTag::query()->whereKey($order->basket_tag_id)->update(['status' => 'available']);
            }

            $order->update([
                'status' => 'cancelled',
                'notes' => trim(($order->notes ? $order->notes."\n" : '').'[Cancelled: '.$data['reason'].']'),
            ]);
            TransactionStatusLog::query()->create([
                'laundry_transaction_id' => $order->id,
                'status' => 'cancelled',
                'changed_by' => $this->staffId(),
                'changed_at' => now(),
            ]);
        });

        $this->audit('order.cancelled', ['order_id' => $transaction->id, 'reason' => $data['reason']]);

        return response()->json(['message' => 'Order cancelled and archived.', 'transaction' => $transaction->fresh()]);
    }

    public function clockIn(): JsonResponse
    {
        $staffId = $this->staffId();
        if (! $staffId) {
            return response()->json(['message' => 'No staff record linked to this user email.'], 422);
        }

        $row = DB::transaction(function () use ($staffId) {
            Staff::query()->whereKey($staffId)->lockForUpdate()->firstOrFail();

            $activeAttendance = StaffAttendance::query()
                ->where('staff_id', $staffId)
                ->whereDate('work_date', today())
                ->whereNotNull('clock_in')
                ->whereNull('clock_out')
                ->latest('id')
                ->first();

            if ($activeAttendance) {
                return $activeAttendance;
            }

            return StaffAttendance::query()->create([
                'staff_id' => $staffId,
                'work_date' => today()->toDateString(),
                'clock_in' => now(),
            ]);
        });

        return response()->json([
            'message' => $row->wasRecentlyCreated ? 'Clocked in' : 'Already clocked in.',
            'attendance' => $row,
        ]);
    }

    public function clockOut(): JsonResponse
    {
        $staffId = $this->staffId();
        if (! $staffId) {
            return response()->json(['message' => 'No staff record linked to this user email.'], 422);
        }

        $row = DB::transaction(function () use ($staffId) {
            Staff::query()->whereKey($staffId)->lockForUpdate()->firstOrFail();

            $activeAttendance = StaffAttendance::query()
                ->where('staff_id', $staffId)
                ->whereDate('work_date', today())
                ->whereNotNull('clock_in')
                ->whereNull('clock_out')
                ->latest('id')
                ->first();

            if (! $activeAttendance) {
                return null;
            }

            $activeAttendance->update(['clock_out' => now()]);

            return $activeAttendance->fresh();
        });

        if (! $row) {
            return response()->json(['message' => 'Clock in first.'], 422);
        }

        return response()->json(['message' => 'Clocked out', 'attendance' => $row]);
    }

    /** Removes expired/spoiled/damaged stock and keeps a record of how many were removed. */
    public function archiveItem(Request $request, InventoryItem $item): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'in:expired,spoiled,damaged'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $item->archiveStock($data['reason'], (int) $data['quantity'], $this->staffId());

        $this->audit('inventory.archived', ['item_id' => $item->id, 'reason' => $data['reason'], 'quantity' => (int) $data['quantity']]);

        return response()->json(['message' => 'Item archived', 'item' => $item->fresh('category')]);
    }

    /** Staff flags a low-stock item so it shows in the admin alerts panel. */
    public function notifyLowStock(InventoryItem $item): JsonResponse
    {
        if ($item->status !== 'active' || ! $item->isLowStock()) {
            return response()->json(['message' => 'This item is not low on stock.'], 422);
        }

        $alreadyReported = Notification::query()
            ->where('type', 'low_stock')
            ->where('is_read', false)
            ->where('notifiable_type', InventoryItem::class)
            ->where('notifiable_id', $item->id)
            ->exists();

        if (! $alreadyReported) {
            Notification::query()->create([
                'type' => 'low_stock',
                'message' => "{$item->name} is low: {$item->quantity_on_hand} {$item->unit} left (reported by ".Auth::user()->name.')',
                'notifiable_type' => InventoryItem::class,
                'notifiable_id' => $item->id,
                'is_read' => false,
            ]);
            $this->audit('inventory.low_stock_reported', ['item_id' => $item->id]);
        }

        return response()->json(['message' => $alreadyReported ? 'Admin was already notified about this item.' : 'Admin notified.']);
    }

    /**
     * Give each order still waiting for pickup its signed "notify me" link (shown as a QR on the receipt).
     *
     * @param  Collection<int, LaundryTransaction>  $orders
     */
    protected function withNotifyUrls($orders)
    {
        if (app(FcmService::class)->webConfig() === null) {
            return $orders;
        }

        return $orders->each(function (LaundryTransaction $order) {
            if ($order->transaction_type === 'drop_off' && in_array($order->status, ['pending', 'processing', 'ready_for_pickup'], true)) {
                $order->setAttribute('notify_url', URL::temporarySignedRoute('notify.show', now()->addDays(14), ['transaction' => $order->id]));
            }
        });
    }

    /** Email a saved transaction receipt to the customer's email address. */
    public function sendReceiptEmail(LaundryTransaction $transaction): JsonResponse
    {
        $transaction->load([
            'customer',
            'service',
            'basketTag',
            'detergent',
            'handledBy',
            'garmentTypes',
            'inventoryItems',
        ]);
        $email = $transaction->customer?->email;

        if (blank($email)) {
            return response()->json(['message' => 'This customer has no email address on file.'], 422);
        }

        try {
            Mail::to($email)->send(new TransactionReceiptMail($transaction));
        } catch (Throwable $exception) {
            Log::warning('Transaction receipt email failed', [
                'order_id' => $transaction->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'The receipt email could not be sent.'], 500);
        }

        $result = in_array(config('mail.default'), ['log', 'array'], true) ? 'logged' : 'sent';
        $this->audit('order.receipt_email', ['order_id' => $transaction->id, 'result' => $result]);

        return response()->json(['result' => $result]);
    }

    /** Completed (claimed) orders, newest first. */
    public function history(): JsonResponse
    {
        $orders = LaundryTransaction::query()
            ->with([
                'customer:id,name,contact_number,email',
                'basketTag:id,code',
                'service:id,name',
                'machineUsages.machine:id,name,type',
                'detergent:id,name,unit,unit_price',
                'handledBy:id,name',
                'garmentTypes:id,name',
                'inventoryItems:id,name,unit',
                'statusLogs' => fn ($q) => $q->where('status', 'claimed'),
            ])
            ->where('status', 'claimed')
            ->latest('updated_at')
            ->limit(200)
            ->get();

        return response()->json(['orders' => $this->withNotifyUrls($orders)]);
    }

    /** Read-only historical source records, deliberately separate from operational orders and finance. */
    public function historicalRecords(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = HistoricalRecord::query()->betweenHistoricalDates($data['from'] ?? null, $data['to'] ?? null);
        $summary = (clone $query)->selectRaw('COUNT(*) AS record_count, COALESCE(SUM(recorded_total), 0) AS recorded_total')->first();
        $records = $query->select(['id', 'historical_date', 'transaction_type', 'service_summary', 'recorded_total'])
            ->orderByDesc('historical_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return response()->json([
            'records' => $records->items(),
            'pagination' => ['current_page' => $records->currentPage(), 'last_page' => $records->lastPage(), 'per_page' => $records->perPage(), 'total' => $records->total()],
            'summary' => ['record_count' => (int) $summary->record_count, 'recorded_total' => (float) $summary->recorded_total],
        ]);
    }

    /** Record actual cleaning; acknowledgement alone never resets a maintenance cycle. */
    public function recordMachineCleaning(Request $request, Machine $machine): JsonResponse
    {
        if ($blocked = $this->offDutyResponse()) {
            return $blocked;
        }

        $cleaning = DB::transaction(function () use ($machine): MachineCleaning {
            $lockedMachine = Machine::query()->lockForUpdate()->findOrFail($machine->id);
            $record = MachineCleaning::query()->create([
                'machine_id' => $lockedMachine->id,
                'staff_id' => $this->staffId(),
                'remaining_uses_before' => $lockedMachine->remaining_maintenance_uses,
                'cleaned_at' => now(),
            ]);
            $lockedMachine->update(['remaining_maintenance_uses' => 12]);
            Notification::query()
                ->where('type', 'machine_maintenance')
                ->where('notifiable_type', Machine::class)
                ->where('notifiable_id', $lockedMachine->id)
                ->update(['is_read' => true]);
            Notification::query()->create([
                'type' => 'machine_maintenance',
                'message' => $lockedMachine->name.' cleaning was completed and its maintenance cycle reset to 12 uses.',
                'notifiable_type' => MachineCleaning::class,
                'notifiable_id' => $record->id,
            ]);

            return $record;
        });

        return response()->json([
            'message' => $machine->name.' cleaning recorded. Remaining uses reset to 12.',
            'cleaning' => $cleaning->load('staff:id,name'),
            'machine' => $machine->fresh(['cleanings'])->only(['id', 'name', 'lifetime_usage_count', 'remaining_maintenance_uses']),
        ]);
    }

    /** Save the actual-machine plan for a drop-off before its work is confirmed complete. */
    public function saveDropOffMachinePlan(Request $request, LaundryTransaction $transaction): JsonResponse
    {
        if ($blocked = $this->offDutyResponse()) {
            return $blocked;
        }

        $data = $request->validate([
            'machine_uses' => ['required', 'array', 'min:1', 'max:20'],
            'machine_uses.*.machine_id' => ['required', 'integer', 'distinct', 'exists:machines,id'],
            'machine_uses.*.uses' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        if ($transaction->transaction_type !== 'drop_off' || ! in_array($transaction->status, ['pending', 'processing'], true)) {
            return response()->json(['message' => 'Machine plans can be updated before a drop-off order is ready for pickup.'], 422);
        }

        DB::transaction(function () use ($data, $transaction): void {
            $order = LaundryTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($order->transaction_type !== 'drop_off' || ! in_array($order->status, ['pending', 'processing'], true)) {
                throw ValidationException::withMessages([
                    'machine_uses' => 'Machine plans can only be updated before the order is ready for pickup.',
                ]);
            }
            if ($order->requires_washer_snapshot === null || $order->requires_dryer_snapshot === null) {
                throw ValidationException::withMessages(['machine_uses' => 'This existing order requires administrator review before it can be marked Ready.']);
            }
            $plans = TransactionMachine::query()
                ->where('laundry_transaction_id', $order->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('machine_id');
            $requestedIds = collect($data['machine_uses'])
                ->pluck('machine_id')
                ->map(fn (mixed $machineId): int => (int) $machineId)
                ->all();
            $recordedIds = $plans->filter(fn (TransactionMachine $plan): bool => (int) $plan->usage_count > 0)->pluck('machine_id')->all();
            $types = Machine::query()->whereIn('id', array_merge($requestedIds, $recordedIds))->pluck('type')->all();
            $required = [];
            if ($order->requires_washer_snapshot) {
                $required[] = 'washer';
            }
            if ($order->requires_dryer_snapshot) {
                $required[] = 'dryer';
            }
            if (array_diff($required, $types) !== []) {
                throw ValidationException::withMessages(['machine_uses' => 'Select the required washer or dryer for this order.']);
            }

            foreach ($data['machine_uses'] as $line) {
                $machine = Machine::query()->lockForUpdate()->findOrFail($line['machine_id']);
                if ($machine->status !== 'available') {
                    throw ValidationException::withMessages([
                        'machine_uses' => "{$machine->name} is not available right now. Pick another machine.",
                    ]);
                }
                $plan = $plans->get($machine->id);
                if ($plan?->usage_count > 0) {
                    throw ValidationException::withMessages([
                        'machine_uses' => "{$machine->name} already has recorded usage and cannot be changed.",
                    ]);
                }
                TransactionMachine::query()->updateOrCreate(
                    ['laundry_transaction_id' => $order->id, 'machine_id' => $machine->id],
                    ['minutes' => 0, 'price' => 0, 'usage_count' => 0, 'planned_usage_count' => (int) $line['uses']]
                );
            }

            $plans->filter(fn (TransactionMachine $plan): bool => $plan->usage_count === 0 && ! in_array((int) $plan->machine_id, $requestedIds, true))
                ->each(fn (TransactionMachine $plan): bool => $plan->delete());
        });

        return response()->json(['message' => 'Machine plan saved. Usage is recorded when the order is marked ready.', 'transaction' => $transaction->fresh('machineUsages.machine')]);
    }

    /**
     * Turn saved drop-off plans into completed physical use exactly once.
     */
    protected function commitPlannedMachineUses(LaundryTransaction $transaction): void
    {
        $plans = TransactionMachine::query()
            ->where('laundry_transaction_id', $transaction->id)
            ->lockForUpdate()
            ->get();
        $pendingPlans = $plans->filter(fn (TransactionMachine $plan): bool => $plan->usage_count === 0 && (int) $plan->planned_usage_count > 0);
        if ($transaction->requires_washer_snapshot === null || $transaction->requires_dryer_snapshot === null) {
            throw ValidationException::withMessages(['machine_uses' => 'This existing order requires administrator review before it can be marked Ready.']);
        }
        $requiredTypes = [];
        if ($transaction->requires_washer_snapshot) {
            $requiredTypes[] = 'washer';
        }
        if ($transaction->requires_dryer_snapshot) {
            $requiredTypes[] = 'dryer';
        }
        $usedMachineIds = $plans->filter(fn (TransactionMachine $plan): bool => (int) $plan->planned_usage_count > 0 || (int) $plan->usage_count > 0)->pluck('machine_id');
        $machineTypes = Machine::query()->whereIn('id', $usedMachineIds)->pluck('type')->all();
        if (array_diff($requiredTypes, $machineTypes) !== []) {
            throw ValidationException::withMessages([
                'machine_uses' => 'Select the required washer or dryer for this service before marking it ready.',
            ]);
        }

        if ($pendingPlans->isEmpty()) {
            return;
        }

        foreach ($pendingPlans as $plan) {
            $machine = Machine::query()->lockForUpdate()->findOrFail($plan->machine_id);
            $uses = (int) $plan->planned_usage_count;
            $plan->update(['usage_count' => $uses]);

            $remaining = max(0, (int) $machine->remaining_maintenance_uses - $uses);
            $machine->increment('lifetime_usage_count', $uses);
            $machine->update(['remaining_maintenance_uses' => $remaining]);
            if ($remaining <= 1) {
                Notification::query()->firstOrCreate([
                    'type' => 'machine_maintenance',
                    'notifiable_type' => Machine::class,
                    'notifiable_id' => $machine->id,
                    'is_read' => false,
                ], ['message' => $machine->name.($remaining === 0 ? ' requires cleaning.' : ' has one use left before cleaning is due.')]);
            }
        }
    }

    /**
     * Record a deliberate set of physical machine uses inside the caller's transaction.
     *
     * @param  array<int, array{machine_id: int, uses: int}>  $machineUses
     */
    protected function recordMachineUses(LaundryTransaction $transaction, array $machineUses, string $clientToken): bool
    {
        if (DB::table('machine_usage_submissions')->where('client_token', $clientToken)->exists()) {
            return false;
        }

        DB::table('machine_usage_submissions')->insert([
            'laundry_transaction_id' => $transaction->id,
            'client_token' => $clientToken,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($machineUses as $line) {
            $machine = Machine::query()->lockForUpdate()->findOrFail($line['machine_id']);
            $uses = (int) $line['uses'];
            $usage = TransactionMachine::query()->firstOrNew([
                'laundry_transaction_id' => $transaction->id,
                'machine_id' => $machine->id,
            ]);
            if ($usage->exists) {
                // The unique pair keeps one historical row per actual machine.
                // Additional uses are explicit quantities, never billing intervals.
                $usage->increment('usage_count', $uses);
            } else {
                $usage->fill([
                    'laundry_transaction_id' => $transaction->id,
                    'machine_id' => $machine->id,
                    'minutes' => 0,
                    'price' => 0,
                    'usage_count' => $uses,
                ])->save();
            }
            $remaining = max(0, (int) $machine->remaining_maintenance_uses - $uses);
            $machine->increment('lifetime_usage_count', $uses);
            $machine->update(['remaining_maintenance_uses' => $remaining]);
            if ($remaining <= 1) {
                Notification::query()->firstOrCreate([
                    'type' => 'machine_maintenance',
                    'notifiable_type' => Machine::class,
                    'notifiable_id' => $machine->id,
                    'is_read' => false,
                ], ['message' => $machine->name.($remaining === 0 ? ' requires cleaning.' : ' has one use left before cleaning is due.')]);
            }
        }

        return true;
    }

    /** Record an expense already paid or confirmed as paid; no online payment is performed. */
    public function recordPaidExpense(Request $request): JsonResponse
    {
        if ($blocked = $this->offDutyResponse()) {
            return $blocked;
        }

        $data = $request->validate([
            'description' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['utilities', 'rent', 'tax', 'supplies', 'repairs', 'other'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference_no' => ['nullable', 'string', 'max:80'],
            'client_token' => ['required', 'string', 'max:64'],
        ]);
        $staffId = $this->staffId();
        if (DB::table('expense_submission_tokens')->where('client_token', $data['client_token'])->exists()) {
            return response()->json(['message' => 'This paid expense already appears to be recorded. Check Sales & Summary before saving it again.'], 409);
        }
        try {
            $expense = DB::transaction(function () use ($data, $staffId): FinanceTransaction {
                if (DB::table('expense_submission_tokens')->where('client_token', $data['client_token'])->exists()) {
                    abort(response()->json(['message' => 'This paid expense already appears to be recorded. Check Sales & Summary before saving it again.'], 409));
                }
                $expense = FinanceTransaction::query()->create([
                    'type' => 'expense', 'description' => $data['description'], 'category' => $data['category'],
                    'reference_no' => $data['reference_no'] ?? null, 'amount' => $data['amount'],
                    'staff_id' => $staffId, 'transaction_date' => $data['paid_on'],
                ]);
                DB::table('expense_submission_tokens')->insert(['finance_transaction_id' => $expense->id, 'client_token' => $data['client_token'], 'created_at' => now(), 'updated_at' => now()]);

                return $expense;
            });
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'expense_submission_tokens')) {
                return response()->json(['message' => 'This paid expense already appears to be recorded. Check Sales & Summary before saving it again.'], 409);
            }
            throw $exception;
        }
        $this->audit('expense.recorded', ['expense_id' => $expense->id, 'category' => $expense->category, 'amount' => (float) $expense->amount]);

        return response()->json(['message' => 'Paid expense recorded.', 'expense' => $expense], 201);
    }

    /** Record an actual payment against an existing Admin-managed bill statement. */
    public function recordBillPayment(Request $request, BillStatement $statement): JsonResponse
    {
        if ($blocked = $this->offDutyResponse()) {
            return $blocked;
        }
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference_no' => ['nullable', 'string', 'max:80'],
            'client_token' => ['required', 'string', 'max:64'],
        ]);
        if (DB::table('expense_submission_tokens')->where('client_token', $data['client_token'])->exists()) {
            return response()->json(['message' => 'This bill payment was already recorded.'], 409);
        }
        try {
            $payment = DB::transaction(function () use ($statement, $data): FinanceTransaction {
                if (DB::table('expense_submission_tokens')->where('client_token', $data['client_token'])->exists()) {
                    abort(response()->json(['message' => 'This bill payment was already recorded.'], 409));
                }
                $payment = app(BillsApiController::class)->recordExistingStatementPayment($statement, $data, $this->staffId());
                DB::table('expense_submission_tokens')->insert(['finance_transaction_id' => $payment->id, 'client_token' => $data['client_token'], 'created_at' => now(), 'updated_at' => now()]);

                return $payment;
            });
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'expense_submission_tokens')) {
                return response()->json(['message' => 'This bill payment was already recorded.'], 409);
            }
            throw $exception;
        }
        $fresh = $statement->fresh(['bill', 'payments']);
        $this->audit('bill.payment_recorded', ['bill' => $fresh->bill->name, 'month' => $fresh->period_month, 'amount' => (float) $payment->amount]);

        return response()->json(['message' => 'Bill payment recorded.', 'payment' => $payment, 'statement' => $fresh->toRow()], 201);
    }

    /** Existing bill obligations Staff may pay; no obligation configuration is exposed. */
    public function billPaymentOptions(): JsonResponse
    {
        $statements = BillStatement::query()->with(['bill', 'payments'])
            ->whereNotNull('amount_due')->orderByDesc('period_month')->get()
            ->filter(fn (BillStatement $statement) => $statement->status() !== 'paid')
            ->map->toRow()->values();

        return response()->json(['statements' => $statements]);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        if ($blocked = $this->offDutyResponse()) {
            return $blocked;
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $request->validate(['confirm_shared_phone' => ['nullable', 'boolean']]);
        $key = Customer::phoneKey($data['contact_number'] ?? null);

        // Two staff saving the same person at the same moment must not both get through.
        $outcome = Cache::lock('customer-add:'.($key ?? uniqid()), 5)->block(3, function () use ($data, $key, $request) {
            $sameNumber = $key ? Customer::query()->where('phone_key', $key)->get() : collect();
            $norm = fn (?string $v) => mb_strtolower(trim((string) $v));
            $display = collect([$data['first_name'], $data['middle_name'] ?? null, $data['last_name'] ?? null])->filter()->implode(' ');

            $same = $sameNumber->first(fn (Customer $c) => ($norm($c->first_name) === $norm($data['first_name']) && $norm($c->last_name) === $norm($data['last_name'] ?? '')) || $norm($c->name) === $norm($display));
            if ($same) {
                return response()->json([
                    'code' => 'duplicate',
                    'message' => "{$same->name} is already a customer with this phone number.",
                    'customer' => $same->only(['id', 'name', 'contact_number', 'email']),
                ], 409);
            }
            if ($sameNumber->isNotEmpty() && ! $request->boolean('confirm_shared_phone')) {
                return response()->json([
                    'code' => 'phone_shared',
                    'message' => 'This phone number is already used by '.$sameNumber->pluck('name')->implode(', ').'.',
                ], 409);
            }

            // `name` (the display name) is rebuilt from the three parts by the Customer model.
            return Customer::query()->create($data);
        });
        if ($outcome instanceof JsonResponse) {
            return $outcome;
        }
        $customer = $outcome;

        return response()->json([
            'message' => 'Customer created',
            'customer' => $customer,
            'start_transaction' => true,
        ], 201);
    }

    public function updateCustomer(Request $request, Customer $customer): JsonResponse
    {
        // Design: regular edit is limited to phone/SMS and email only
        $data = $request->validate([
            'contact_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);

        $customer->update($data);

        return response()->json([
            'message' => 'Customer updated',
            'customer' => $customer->fresh(),
        ]);
    }

    public function storeBasket(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:basket_tags,code'],
        ]);

        $code = strtoupper(trim($data['code']));
        if (! str_starts_with($code, '#')) {
            $code = '#'.$code;
        }
        // normalize #14 -> #014 style optional: keep user format if already padded
        if (preg_match('/^#(\d+)$/', $code, $m)) {
            $code = '#'.str_pad($m[1], 3, '0', STR_PAD_LEFT);
        }

        // re-check unique after normalize
        if (BasketTag::query()->where('code', $code)->exists()) {
            return response()->json(['message' => "Basket {$code} already exists."], 422);
        }

        $basket = BasketTag::query()->create([
            'code' => $code,
            'status' => 'available',
        ]);

        return response()->json([
            'message' => 'Basket added',
            'basket' => $basket,
        ], 201);
    }
}
