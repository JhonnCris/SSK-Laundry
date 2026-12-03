<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineCleaning extends Model
{
    protected $fillable = ['machine_id', 'staff_id', 'remaining_uses_before', 'cleaned_at'];

    protected function casts(): array
    {
        return ['cleaned_at' => 'datetime'];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
