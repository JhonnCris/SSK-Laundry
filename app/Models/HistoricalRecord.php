<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistoricalRecord extends Model
{
    protected $fillable = ['historical_record_import_id', 'source_identity', 'operation_id', 'source_fingerprint', 'historical_date', 'transaction_type', 'service_summary', 'service_lines', 'recorded_total', 'customer_reference', 'payment_amount', 'outstanding_amount', 'lifecycle_status', 'staff_reference', 'source_worksheet', 'source_row'];

    protected function casts(): array
    {
        return ['historical_date' => 'date', 'service_lines' => 'array', 'recorded_total' => 'decimal:2', 'payment_amount' => 'decimal:2', 'outstanding_amount' => 'decimal:2'];
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(HistoricalRecordImport::class, 'historical_record_import_id');
    }

    /** @param Builder<HistoricalRecord> $query */
    public function scopeBetweenHistoricalDates(Builder $query, ?string $from, ?string $to): void
    {
        if ($from !== null) {
            $query->whereDate('historical_date', '>=', $from);
        }

        if ($to !== null) {
            $query->whereDate('historical_date', '<=', $to);
        }
    }
}
