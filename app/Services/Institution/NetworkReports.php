<?php

namespace App\Services\Institution;

use App\Models\ContractedService;
use App\Models\Institution;
use App\Models\MedicalUnit;

class NetworkReports
{
    use FormatsInstitutionReports;

    public function units(Institution $institution): array
    {
        $units = $institution->medicalUnits()->orderBy('name')->get([
            'name', 'clues', 'entity', 'state', 'municipality', 'city', 'care_level', 'typology', 'type',
        ]);
        $codes = $units->pluck('clues')->filter(fn ($code) => filled($code))
            ->countBy(fn ($code) => mb_strtoupper(trim($code)));
        $rows = $units->map(function (MedicalUnit $unit) use ($codes) {
            $missing = collect([
                'CLUES' => $unit->clues,
                'Entidad' => $unit->entity ?: $unit->state,
                'Municipio' => $unit->municipality ?: $unit->city,
                'Nivel de atención' => $unit->care_level,
                'Tipología' => $unit->typology ?: $unit->type,
            ])->filter(fn ($value) => blank($value))->keys();

            if ($codes->get(mb_strtoupper(trim((string) $unit->clues)), 0) > 1) {
                $missing->push('CLUES repetida');
            }

            return [$unit->name, $unit->clues ?: 'Sin CLUES', $missing->count(), $missing->implode(', ') ?: 'Sin observaciones'];
        })->sortByDesc(2);
        $pending = $rows->where(2, '>', 0)->count();

        return $this->report(
            summary: $units->isEmpty() ? 'No hay hospitales registrados.' : 'Se revisaron la identificación, ubicación y clasificación de cada hospital.',
            metrics: [
                'Hospitales' => $units->count(),
                'Por revisar' => $pending,
                'Sin CLUES' => $units->filter(fn ($unit) => blank($unit->clues))->count(),
                'CLUES repetidas' => $codes->filter(fn ($count) => $count > 1)->count(),
            ],
            columns: ['Hospital', 'CLUES', 'Hallazgos', 'Datos por revisar'],
            rows: $rows,
            recommendation: match (true) {
                $units->isEmpty() => 'Registra el primer hospital en Hospitales.',
                $pending > 0 => 'Revisa los datos señalados en la ficha de cada hospital.',
                default => 'Verifica estos datos al registrar o actualizar un hospital.',
            },
        );
    }

    public function capacity(Institution $institution): array
    {
        $units = $institution->medicalUnits()->select('id', 'name', 'beds')
            ->withCount([
                'procedureAreas',
                'procedureAreas as active_areas' => fn ($query) => $query->where('status', 'active'),
            ])
            ->orderByDesc('beds')->orderBy('name')->get();

        return $this->report(
            summary: $units->isEmpty() ? 'No hay hospitales registrados.' : 'Capacidad registrada por hospital, sin estimar ocupación ni disponibilidad.',
            metrics: [
                'Hospitales' => $units->count(),
                'Camas registradas' => $units->sum('beds'),
                'Áreas registradas' => $units->sum('procedure_areas_count'),
                'Áreas activas' => $units->sum('active_areas'),
            ],
            columns: ['Hospital', 'Camas', 'Áreas registradas', 'Áreas activas'],
            rows: $units->map(fn ($unit) => [$unit->name, $unit->beds, $unit->procedure_areas_count, $unit->active_areas]),
            recommendation: match (true) {
                $units->isEmpty() => 'Registra hospitales para consultar su capacidad.',
                $units->contains(fn ($unit) => ! $unit->beds || ! $unit->procedure_areas_count) => 'Verifica los hospitales que tienen cero camas o áreas registradas.',
                default => 'Actualiza el inventario de camas y áreas cuando cambie la capacidad de un hospital.',
            },
        );
    }

    public function services(Institution $institution): array
    {
        $today = today()->toDateString();
        $available = $institution->catalogServices()->where('status', 'active')->count();
        $units = $institution->medicalUnits()->where('status', 'active')
            ->with(['contractedServices' => fn ($query) => $query
                ->select('medical_unit_id', 'service_id')
                ->where('institution_id', $institution->id)->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
                ->whereHas('service', fn ($q) => $q->where('status', 'active'))
                ->with('service:id,name')->distinct()])
            ->orderBy('name')->get(['id', 'name']);
        $rows = $units->map(function (MedicalUnit $unit) {
            $services = $unit->contractedServices->pluck('service.name')->sort();

            return [$unit->name, $services->count(), $services->implode(', ') ?: 'Sin servicios habilitados'];
        })->sortBy(1);
        $uncovered = $rows->where(1, 0)->count();

        return $this->report(
            summary: $units->isEmpty() ? 'No hay hospitales activos.' : 'Servicios activos habilitados hoy en cada hospital. Se incluyen las asignaciones sin fechas.',
            metrics: [
                'Servicios activos' => $available,
                'Hospitales activos' => $units->count(),
                'Con servicios' => $units->count() - $uncovered,
                'Sin servicios' => $uncovered,
            ],
            columns: ['Hospital', 'Total', 'Servicios integrales habilitados'],
            rows: $rows,
            recommendation: match (true) {
                $units->isEmpty() => 'Verifica el registro y estatus de los hospitales.',
                $uncovered > 0 => 'Revisa las asignaciones y sus fechas en Servicios integrales para los hospitales sin cobertura.',
                default => 'Confirma que cada hospital tenga habilitados los servicios que le corresponden.',
            },
        );
    }

    public function maintenance(Institution $institution): array
    {
        $open = fn ($query) => $query->whereIn('request_type', ['maintenance', 'equipment-maintenance'])
            ->whereNotIn('status', ['draft', 'completed', 'delivered', 'cancelled', 'rejected', 'closed']);
        $units = $institution->medicalUnits()->select('id', 'name', 'status')
            ->withCount([
                'procedureAreas as affected_areas' => fn ($query) => $query->where('status', 'maintenance'),
                'providerRequests as open_requests' => $open,
                'providerRequests as overdue_requests' => fn ($query) => $open($query)->where('required_at', '<', now()),
            ])
            ->orderByDesc('overdue_requests')->orderByDesc('open_requests')->orderBy('name')->get();
        $affected = $units->filter(fn ($unit) => $unit->status === 'maintenance' || $unit->affected_areas || $unit->open_requests);

        return $this->report(
            summary: match (true) {
                $units->isEmpty() => 'No hay hospitales registrados.',
                $affected->isEmpty() => 'No hay hospitales ni áreas en mantenimiento ni solicitudes abiertas.',
                default => 'Hospitales con mantenimiento registrado o solicitudes de mantenimiento abiertas.',
            },
            metrics: [
                'Hospitales en mantenimiento' => $units->where('status', 'maintenance')->count(),
                'Áreas en mantenimiento' => $units->sum('affected_areas'),
                'Solicitudes abiertas' => $units->sum('open_requests'),
                'Solicitudes vencidas' => $units->sum('overdue_requests'),
            ],
            columns: ['Hospital', 'Hospital en mantenimiento', 'Áreas en mantenimiento', 'Solicitudes abiertas', 'Vencidas'],
            rows: $affected->map(fn ($unit) => [
                $unit->name, $unit->status === 'maintenance' ? 'Sí' : 'No',
                $unit->affected_areas, $unit->open_requests, $unit->overdue_requests,
            ]),
            recommendation: $affected->isEmpty() ? 'Verifica el registro de hospitales, áreas y solicitudes de mantenimiento.'
                : 'Atiende primero las solicitudes vencidas y confirma con cada hospital la fecha de término del mantenimiento.',
        );
    }

    public function contracts(Institution $institution): array
    {
        $today = today();
        $deadline = $today->copy()->addDays(30);
        $contracts = $institution->services()->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('medical_unit_id')
                ->orWhereHas('medicalUnit', fn ($unit) => $unit->where('institution_id', $institution->id)));
        $totals = (clone $contracts)
            ->selectRaw('COUNT(*) AS reviewed, COUNT(*) - COUNT(ends_at) AS undated')
            ->selectRaw('COUNT(CASE WHEN DATE(ends_at) < ? THEN 1 END) AS expired', [$today->toDateString()])
            ->selectRaw('COUNT(CASE WHEN DATE(ends_at) BETWEEN ? AND ? THEN 1 END) AS upcoming', [
                $today->toDateString(), $deadline->toDateString(),
            ])->first();
        $alerts = $contracts
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhereDate('ends_at', '<=', $deadline))
            ->with(['medicalUnit:id,name', 'service:id,name'])
            ->orderByRaw('CASE WHEN ends_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('ends_at')->orderBy('id')
            ->limit(self::ROW_LIMIT + 1)
            ->get(['id', 'medical_unit_id', 'service_id', 'ends_at', 'contract_number']);

        return $this->report(
            summary: match (true) {
                ! $totals->reviewed => 'No hay contratos con estatus activo.',
                $alerts->isEmpty() => 'No hay vencimientos pendientes en los próximos 30 días.',
                default => 'Contratos con estatus activo vencidos, por vencer en los próximos 30 días o sin fecha de fin.',
            },
            metrics: [
                'Revisados' => (int) $totals->reviewed,
                'Vencidos' => (int) $totals->expired,
                'Vencen en 30 días' => (int) $totals->upcoming,
                'Sin fecha de fin' => (int) $totals->undated,
            ],
            columns: ['Hospital', 'Servicio', 'Contrato', 'Fecha de fin', 'Estado'],
            rows: $alerts->map(fn (ContractedService $contract) => [
                $contract->medicalUnit?->name ?? 'Sin hospital asignado',
                $contract->service?->name ?? 'Sin servicio asignado',
                $contract->contract_number ?: '#'.$contract->id,
                $contract->ends_at?->format('d/m/Y') ?? 'Sin fecha',
                match (true) {
                    ! $contract->ends_at => 'Sin fecha de fin',
                    $contract->ends_at->lt($today) => 'Vencido',
                    $contract->ends_at->eq($today) => 'Vence hoy',
                    default => 'Por vencer',
                },
            ]),
            recommendation: $alerts->isEmpty() ? 'Confirma las fechas de vigencia al habilitar cada servicio.'
                : 'Revisa las renovaciones con los responsables de cada hospital y registra las fechas de fin pendientes.',
        );
    }
}
