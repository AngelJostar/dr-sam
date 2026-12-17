<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PediatricAgentRun extends BaseModel
{
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'checks' => 'array',
            'findings' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
