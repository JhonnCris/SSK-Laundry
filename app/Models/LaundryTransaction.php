<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LaundryTransaction extends Model
{
    protected $fillable = [
        'customer_id',
        'basket_tag_id',
        'machine_id',
        'machine_time_slot_id',
        'service_id',
        'detergent_item_id',
        'detergent_quantity',
        'handled_by',
        'transaction_type',
        'status',
        'payment_status',
        'subtotal',
        'markup_percent',
        'total_amount',
        'cash_tendered',
        'change_given',
        'notes',
        'load_weight_kg',
        'cycle_minutes',
        'email_sent_at',
        'sms_sent_at',
    ];

    protected $appends = ['machine_summary'];

    public function getMachineSummaryAttribute(): string
    {
        return $this->machineSummary();
    }

    protected function casts(): array
    {
        return [
            'markup_percent' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'cash_tendered' => 'decimal:2',
            'change_given' => 'decimal:2',
            'load_weight_kg' => 'decimal:2',
            'requires_washer_snapshot' => 'boolean',
            'requires_dryer_snapshot' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function basketTag(): BelongsTo
    {
        return $this->belongsTo(BasketTag::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function machineUsages(): HasMany
    {
        return $this->hasMany(TransactionMachine::class);
    }

    /** e.g. "2 washers · 3 dryers"; uses saved plan counts until drop-off work is confirmed. */
    public function machineSummary(): string
    {
        $usages = $this->relationLoaded('machineUsages') ? $this->machineUsages : $this->machineUsages()->with('machine:id,type')->get();
        $parts = [];
        foreach (['washer' => 'washer', 'dryer' => 'dryer'] as $type => $word) {
            $n = $usages->filter(fn ($u) => $u->machine?->type === $type)->sum(
                fn (TransactionMachine $usage): int => $usage->usage_count > 0
                    ? $usage->usage_count
                    : (int) $usage->planned_usage_count
            );
            if ($n) {
                $parts[] = $n.' '.$word.($n > 1 ? 's' : '');
            }
        }

        return implode(' · ', $parts);
    }

    public function timeSlot(): BelongsTo
    {
        return $this->belongsTo(MachineTimeSlot::class, 'machine_time_slot_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function detergent(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'detergent_item_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'handled_by');
    }

    public function garmentTypes(): BelongsToMany
    {
        return $this->belongsToMany(GarmentType::class, 'transaction_garments')
            ->withPivot('quantity')
            ->withTimestamps();
    }

    public function inventoryItems(): BelongsToMany
    {
        return $this->belongsToMany(InventoryItem::class, 'transaction_items')
            ->withPivot('quantity', 'unit_price', 'line_total')
            ->withTimestamps();
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(TransactionStatusLog::class);
    }

    public function claim(): HasOne
    {
        return $this->hasOne(TransactionClaim::class);
    }
}
