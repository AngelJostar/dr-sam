<?php

namespace Database\Seeders;

use App\Models\MedicalUnit;
use App\Support\UnitAreaCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConsultationRoomsDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Los consultorios de demostración solo se crean en local o pruebas.');
        }

        DB::transaction(function (): void {
            $unit = MedicalUnit::query()
                ->where('external_id', 'demo-hospital-general-dr-sam')
                ->where('name', 'Hospital General Demo Klini')
                ->lockForUpdate()->sole();

            $rooms = [
                'C-01' => ['Consulta externa', '34', '08:00', '16:00'],
                'C-02' => ['Cardiología', '34', '08:00', '16:00'],
                'C-03' => ['Pediatría', '34', '09:00', '17:00'],
                'C-04' => ['Oftalmología', '35', '09:00', '15:00'],
                'C-05' => ['Traumatología', '35', '10:00', '18:00'],
                'C-06' => ['Medicina general', '35', '08:00', '16:00'],
            ];
            $existing = UnitAreaCatalog::records($unit)->where('type', 'consulting');
            $location = $existing->firstWhere('unit_number', 'C-01')['location'] ?? 'Consulta externa';
            $missing = collect($rooms)->except($existing->pluck('unit_number')->all())
                ->take(max(0, count($rooms) - $existing->count()));
            if ($missing->isEmpty()) {
                return;
            }

            $metadata = $unit->metadata ?? [];
            $days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
            foreach ($missing as $number => [$specialty, $floor, $start, $end]) {
                $area = $unit->procedureAreas()->create([
                    'external_id' => (string) Str::uuid(), 'type' => 'consulting', 'unit_number' => $number,
                    'location' => $location, 'floor' => $floor, 'simultaneous_capacity' => 4,
                    'responsible_name' => 'Sin responsable', 'status' => 'active',
                    'metadata' => ['source' => 'consultation_rooms_demo', 'specialty' => $specialty],
                ]);
                $schedule = [];
                foreach ($days as $index => $day) {
                    $area->schedules()->create([
                        'day_of_week' => $index, 'starts_at' => $start, 'ends_at' => $end, 'active' => true,
                    ]);
                    $schedule[$day] = ['enabled' => true, 'start' => $start, 'end' => $end];
                }
                $metadata['procedure_areas'][] = [
                    'id' => $area->external_id, 'type' => $area->type, 'unit_number' => $number,
                    'location' => $location, 'floor' => $floor, 'capacity' => $area->simultaneous_capacity,
                    'responsible' => $area->responsible_name, 'schedule' => $schedule,
                ];
            }
            $unit->update(['metadata' => $metadata]);
        });
    }
}
