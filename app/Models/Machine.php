<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Machine extends Model
{
    protected $fillable = ['name', 'type', 'size', 'status', 'lifetime_usage_count', 'remaining_maintenance_uses'];

    public function timeSlots(): HasMany
    {
        return $this->hasMany(MachineTimeSlot::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(TransactionMachine::class);
    }

    public function cleanings(): HasMany
    {
        return $this->hasMany(MachineCleaning::class);
    }
}
