<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

class Institution extends BaseModel
{
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /** @return array<string, string> */
    public function billingDetails(): array
    {
        $details = Arr::only($this->metadata ?? [], [
            'legal_name', 'rfc', 'tax_regime', 'cfdi_use', 'billing_email', 'billing_phone',
        ]);
        if (filled($this->legal_name)) {
            $details['legal_name'] = $this->legal_name;
        }

        return collect($details)
            ->filter(fn ($value) => (is_string($value) || is_int($value)) && filled($value))
            ->map(fn ($value) => trim((string) $value))
            ->all();
    }

    public function serviceDefinitions(): array
    {
        $definitions = [
            'consulta-externa' => ['category' => 'Atencion medica', 'specialty' => 'Consulta Externa', 'name' => 'Consulta externa'],
            'hemodinamia' => ['category' => 'Atencion medica', 'specialty' => 'Hemodinamia', 'name' => 'Hemodinamia'],
            'laboratorio' => ['category' => 'Diagnostico', 'specialty' => 'Laboratorio clinico', 'name' => 'Laboratorio'],
            'nutricion-parenteral' => ['category' => 'Farmaceuticos', 'specialty' => 'Central de Mezclas de Nutricion Parenteral', 'name' => 'Nutricion Parenteral'],
            'quimioterapias' => ['category' => 'Farmaceuticos', 'specialty' => 'Central de Mezclas Oncologicas', 'name' => 'Quimioterapia'],
            'central-de-mezclas' => ['category' => 'Farmaceuticos', 'specialty' => 'Central de mezclas', 'name' => 'Central de mezclas'],
            'mantenimiento-equipo-medico' => ['category' => 'Soporte clinico', 'specialty' => 'Mantenimiento a equipo medico', 'name' => 'Mantenimiento a equipo medico'],
            'osteosintesis' => ['category' => 'Traumatologia', 'specialty' => 'Osteosintesis', 'name' => 'Osteosintesis'],
        ];

        if (in_array($this->external_id, ['inst-portal', 'inst-t2'], true)) {
            $definitions['farmacia-externa'] = ['category' => 'Farmacia', 'specialty' => 'Farmacia externa', 'name' => 'Farmacia externa'];
        }

        return $definitions;
    }

    public function catalogServices(): Builder
    {
        $definitions = $this->serviceDefinitions();

        return Service::query()->where(function ($query) use ($definitions) {
            $query->whereIn('external_id', array_keys($definitions))
                ->orWhereHas('contractedServices', fn ($contractQuery) => $contractQuery
                    ->where('institution_id', $this->id))
                ->orWhereJsonContains('metadata->institution_ids', $this->id);
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function medicalUnits(): HasMany
    {
        return $this->hasMany(MedicalUnit::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(ContractedService::class);
    }
}

