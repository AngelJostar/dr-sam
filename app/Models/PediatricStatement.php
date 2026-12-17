<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PediatricStatement extends BaseModel
{
    public const LABELS = [
        'review' => 'Por revisar',
        'changes' => 'Cambios solicitados',
        'withdrawn' => 'Retirada',
        'accepted' => 'Aceptada',
        'invoiced' => 'Facturada',
    ];

    protected function casts(): array
    {
        return [
            'history' => 'array', 'total_cents' => 'integer',
            'invoice_date' => 'date', 'due_date' => 'date',
        ];
    }

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(ProviderRequest::class, 'pediatric_statement_items', 'statement_id')
            ->withPivot(['amount_cents', 'quote_folio']);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PediatricPaymentReport::class, 'statement_id');
    }

    public function balance(bool $reservePending = false): int
    {
        $states = $reservePending ? ['approved', 'pending'] : ['approved'];

        return $this->total_cents - $this->payments->whereIn('status', $states)->sum('amount_cents');
    }

    public function paymentStatus(): string
    {
        return match (true) {
            $this->balance() === 0 => 'Saldada',
            $this->payments->contains('status', 'pending') => 'Pago en revisión',
            $this->due_date?->isBefore(today()) => 'Vencida',
            $this->balance() < $this->total_cents => 'Pago parcial',
            default => 'Pendiente',
        };
    }
}
