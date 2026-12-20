<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PediatricIcuQuote extends BaseModel
{
    public const LABELS = [
        'pending' => 'Pendiente',
        'approved' => 'Autorizada',
        'rejected' => 'Rechazada',
        'converted' => 'Convertida en solicitud',
    ];

    protected $hidden = ['attachment_path', 'payload'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'total_cents' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function amountLabel(): string
    {
        return $this->total_cents === null ? 'Sin cotizar' : '$'.number_format($this->total_cents / 100, 2).' MXN';
    }

    public function hasConvertibleCapture(): bool
    {
        $commercial = $this->payload['commercial_npt'] ?? null;

        return ! $commercial || (count($commercial['mixtures']) === 1 && collect($commercial['mixtures'][0])
            ->every(fn ($item) => $item['unit'] === 'ml' && filled($item['key'] ?? null)));
    }
}
