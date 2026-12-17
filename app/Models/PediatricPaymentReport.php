<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PediatricPaymentReport extends BaseModel
{
    public const LABELS = ['pending' => 'Por validar', 'approved' => 'Validado', 'rejected' => 'Rechazado'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'payment_date' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(PediatricStatement::class, 'statement_id');
    }
}
