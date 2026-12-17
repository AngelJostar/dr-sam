<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PediatricIcuAccess extends BaseModel
{
    public const PROFILES = ['read' => 'Consulta', 'operator' => 'Operación'];

    public const BUILT_IN_ROLES = ['superadmin', 'admin'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function medicalUnit(): BelongsTo
    {
        return $this->belongsTo(MedicalUnit::class);
    }
}
