<?php

namespace App\Services\Institution;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Institution;
use App\Models\MedicationCatalogItem;
use App\Models\ProviderRequest;
use App\Models\UnitMedicationSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class OperationsReports
{
    use FormatsInstitutionReports;

    public function medications(Institution $institution): array
    {
        $hospitals = $this->hospitals($institution);
        $catalog = MedicationCatalogItem::query()->where('institution_id', $institution->id);
        $total = (clone $catalog)->count();
        $active = $catalog->where('status', 'active')->count();

        // En Unidad los medicamentos activos se habilitan por defecto salvo desactivación local.
        $disabled = UnitMedicationSetting::query()
            ->whereIn('medical_unit_id', $hospitals->keys())
            ->whereIn('medication_catalog_item_id', $catalog->select('id'))
            ->where('is_active', false)
            ->groupBy('medical_unit_id')
            ->selectRaw('medical_unit_id, COUNT(*) AS disabled_count')
            ->pluck('disabled_count', 'medical_unit_id');

        $rows = $hospitals->map(function ($name, $id) use ($active, $disabled) {
            $excluded = (int) $disabled->get($id, 0);

            return [$name, $active - $excluded, $excluded];
        })->sortByDesc(2);

        return $this->report(
            summary: match (true) {
                $total === 0 => 'No hay medicamentos en el catálogo de esta institución.',
                $active === 0 => 'El catálogo no tiene medicamentos activos.',
                $hospitals->isEmpty() => 'No hay hospitales donde comprobar la habilitación.',
                default => 'Se revisó la habilitación de los medicamentos activos en cada hospital.',
            },
            metrics: [
                'En catálogo' => $total,
                'Activos' => $active,
                'Hospitales' => $hospitals->count(),
                'Con desactivaciones' => $disabled->count(),
            ],
            columns: ['Hospital', 'Habilitados', 'Desactivados en el hospital'],
            rows: $total ? $rows : collect(),
            recommendation: match (true) {
                $active === 0 => 'Revisa el catálogo de Medicamentos y activa las claves que correspondan.',
                $hospitals->isEmpty() => 'Registra un hospital para consultar su catálogo.',
                $disabled->isNotEmpty() => 'Confirma con los hospitales si deben mantenerse las desactivaciones locales.',
                default => 'Consulta el inventario de cada hospital para comprobar las existencias físicas.',
            },
        );
    }

    public function doctors(Institution $institution): array
    {
        $hospitals = $this->hospitals($institution);
        $counts = Doctor::query()
            ->whereIn('medical_unit_id', $hospitals->keys())
            ->groupBy('medical_unit_id')
            ->selectRaw("medical_unit_id, COUNT(*) AS total,
                COUNT(CASE WHEN status = 'active' THEN 1 END) AS active_count,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) AS pending_count")
            ->toBase()->get()->keyBy('medical_unit_id');

        $rows = $hospitals->map(function ($name, $id) use ($counts) {
            $group = $counts->get($id);

            return [$name, (int) ($group->total ?? 0), (int) ($group->active_count ?? 0), (int) ($group->pending_count ?? 0)];
        })->sortBy([[2, 'asc'], [3, 'desc']]);
        $uncovered = $rows->where(2, 0)->count();
        $pending = $counts->sum('pending_count');

        return $this->report(
            summary: $hospitals->isEmpty()
                ? 'No hay hospitales registrados para revisar adscripciones.'
                : 'Los hospitales con menos médicos activos aparecen primero.',
            metrics: [
                'Adscripciones' => $counts->sum('total'),
                'Activas' => $counts->sum('active_count'),
                'Pendientes' => $pending,
                'Hospitales sin activos' => $uncovered,
            ],
            columns: ['Hospital', 'Adscripciones', 'Activas', 'Pendientes'],
            rows: $rows,
            recommendation: match (true) {
                $hospitals->isEmpty() => 'Registra los hospitales antes de asignar personal médico.',
                $pending > 0 => 'Revisa las adscripciones pendientes en Médicos y prioriza los hospitales sin personal activo.',
                $uncovered > 0 => 'Verifica las adscripciones de los hospitales que figuran sin médicos activos.',
                default => 'Contrasta las adscripciones activas con los turnos de cada hospital.',
            },
        );
    }

    public function specialties(Institution $institution): array
    {
        $normalize = static fn (string $name) => Str::lower(Str::ascii(Str::squish($name)));
        $specialties = $institution->catalogServices()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['specialty', 'name'])
            ->map(fn ($service) => $service->specialty ?: $service->name)
            ->unique($normalize);

        $doctors = Doctor::query()
            ->whereIn('medical_unit_id', $institution->medicalUnits()->select('id'))
            ->where('status', 'active')
            ->whereNotNull('specialty')
            ->groupBy('specialty', 'medical_unit_id')
            ->selectRaw('specialty, medical_unit_id, COUNT(*) AS total')
            ->toBase()->get()->groupBy(fn ($group) => $normalize($group->specialty));

        $rows = $specialties->map(function ($name) use ($doctors, $normalize) {
            $matches = $doctors->get($normalize($name), collect());

            return [$name, $matches->sum('total'), $matches->pluck('medical_unit_id')->unique()->count()];
        })->sortBy(1);
        $unmatched = $rows->where(1, 0)->count();

        return $this->report(
            summary: $rows->isEmpty()
                ? 'No hay especialidades activas en el catálogo institucional.'
                : 'Se comparó el nombre de cada especialidad activa con el registrado por los médicos activos.',
            metrics: [
                'Especialidades activas' => $rows->count(),
                'Con médicos' => $rows->count() - $unmatched,
                'Sin coincidencias' => $unmatched,
            ],
            columns: ['Especialidad', 'Médicos activos', 'Hospitales con médicos'],
            rows: $rows,
            recommendation: match (true) {
                $rows->isEmpty() => 'Revisa las especialidades que deben estar activas en el catálogo.',
                $unmatched > 0 => 'Comprueba los nombres y las adscripciones antes de concluir que falta personal.',
                default => 'Revisa la distribución de médicos entre hospitales para cada especialidad.',
            },
        );
    }

    public function requests(Institution $institution): array
    {
        $hospitals = $this->hospitals($institution);
        $pending = "status IN ('requested', 'accepted', 'preparing', 'in_route')";
        $counts = ProviderRequest::query()
            ->whereIn('medical_unit_id', $hospitals->keys())
            ->groupBy('medical_unit_id')
            ->selectRaw("medical_unit_id, COUNT(*) AS total,
                COUNT(CASE WHEN {$pending} THEN 1 END) AS pending_count,
                COUNT(CASE WHEN {$pending} AND required_at < ? THEN 1 END) AS overdue_count,
                COUNT(CASE WHEN status = 'delivered' THEN 1 END) AS delivered_count", [now()])
            ->orderByDesc('overdue_count')->orderByDesc('pending_count')->orderBy('medical_unit_id')
            ->toBase()->get();

        return $this->report(
            summary: $counts->isEmpty()
                ? 'No hay solicitudes a proveedores para los hospitales de esta institución.'
                : 'Las vencidas son solicitudes pendientes cuya fecha requerida ya pasó.',
            metrics: [
                'Solicitudes' => $counts->sum('total'),
                'Pendientes de entrega' => $counts->sum('pending_count'),
                'Vencidas' => $counts->sum('overdue_count'),
                'Entregadas' => $counts->sum('delivered_count'),
            ],
            columns: ['Hospital', 'Solicitudes', 'Pendientes', 'De ellas, vencidas', 'Entregadas'],
            rows: $counts->map(fn ($group) => [
                $hospitals->get($group->medical_unit_id), (int) $group->total,
                (int) $group->pending_count, (int) $group->overdue_count, (int) $group->delivered_count,
            ]),
            recommendation: match (true) {
                $counts->isEmpty() => 'Comprueba que las solicitudes estén vinculadas al hospital correspondiente.',
                $counts->sum('overdue_count') > 0 => 'Solicita al proveedor una fecha de entrega actualizada para las solicitudes vencidas.',
                $counts->sum('pending_count') > 0 => 'Confirma las fechas de entrega de las solicitudes abiertas.',
                default => 'Revisa los acuses de entrega y los posibles rechazos o cancelaciones.',
            },
        );
    }

    public function appointments(Institution $institution): array
    {
        $hospitals = $this->hospitals($institution);
        $query = Appointment::query()
            ->whereIn('medical_unit_id', $hospitals->keys())
            ->selectRaw("COUNT(*) AS total,
                COUNT(CASE WHEN status = 'scheduled' THEN 1 END) AS scheduled_count,
                COUNT(CASE WHEN status = 'cancelled' THEN 1 END) AS cancelled_count")
            ->toBase();
        $totals = (clone $query)->first();
        $today = today()->toDateString();
        $rows = $query->selectRaw('medical_unit_id, DATE(starts_at) AS appointment_date')
            ->groupBy('medical_unit_id')->groupByRaw('DATE(starts_at)')
            ->orderByRaw('CASE WHEN appointment_date >= ? THEN 0 ELSE 1 END', [$today])
            ->orderByRaw('CASE WHEN appointment_date >= ? THEN appointment_date END', [$today])
            ->orderByDesc('appointment_date')->orderBy('medical_unit_id')
            ->limit(self::ROW_LIMIT + 1)
            ->get()->map(fn ($group) => [
                $group->appointment_date ?? 'Sin fecha', $hospitals->get($group->medical_unit_id),
                (int) $group->total, (int) $group->scheduled_count, (int) $group->cancelled_count,
            ]);

        return $this->report(
            summary: $rows->isEmpty()
                ? 'No hay citas registradas en los hospitales de esta institución.'
                : 'Se revisó toda la agenda por hospital y fecha, empezando por las próximas citas.',
            metrics: [
                'Citas' => (int) $totals->total,
                'Por confirmar' => (int) $totals->scheduled_count,
                'Canceladas' => (int) $totals->cancelled_count,
            ],
            columns: ['Fecha', 'Hospital', 'Citas', 'Por confirmar', 'Canceladas'],
            rows: $rows,
            recommendation: match (true) {
                $rows->isEmpty() => 'Comprueba que cada cita esté vinculada a un hospital.',
                $totals->scheduled_count > 0 => 'Confirma las próximas citas y actualiza las citas pasadas que siguen como programadas.',
                $totals->cancelled_count > 0 => 'Revisa los horarios liberados por cancelaciones antes de ofrecer nuevos espacios.',
                default => 'Contrasta la agenda con la disponibilidad de consultorios de cada hospital.',
            },
        );
    }

    private function hospitals(Institution $institution): Collection
    {
        return $institution->medicalUnits()->orderBy('name')->pluck('name', 'id');
    }
}
