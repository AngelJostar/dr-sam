<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PediatricNutritionDraft extends BaseModel
{
    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'submitted_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function scopePendingFor(Builder $query, MedicalUnit $unit, User $user): Builder
    {
        return $query->where('medical_unit_id', $unit->id)->where('user_id', $user->id)->whereNull('submitted_at');
    }
}
