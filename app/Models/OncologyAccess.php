<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OncologyAccess extends BaseModel
{
    public const PROFILES = ['read' => 'Consulta', 'operator' => 'Operación'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
