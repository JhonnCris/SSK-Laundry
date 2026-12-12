<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HistoricalRecordImport extends Model
{
    protected $fillable = ['source_manifest_hash', 'source_artifact_hash', 'record_count', 'recorded_total', 'imported_by_user_id', 'imported_at'];

    protected function casts(): array
    {
        return ['recorded_total' => 'decimal:2', 'imported_at' => 'datetime'];
    }

    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by_user_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(HistoricalRecord::class);
    }
}
