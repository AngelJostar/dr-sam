<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ContractedService;
use App\Models\Doctor;
use App\Models\Institution;
use App\Models\MedicalUnit;
use App\Models\MedicationCatalogItem;
use App\Models\ProviderRequest;
use App\Models\Service;
use App\Models\UnitMedicationSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionAgentRunTest extends TestCase
{
    use RefreshDatabase;

    private const AGENTS = [
        'units', 'capacity', 'services', 'maintenance', 'contracts',
        'medications', 'doctors', 'specialties', 'requests', 'appointments',
    ];

    private function user(string $role, string $name): User
    {
        return User::query()->create(['name' => $name, 'username' => $name, 'role' => $role, 'status' => 'active']);
    }

    private function institution(): Institution
    {
        $owner = $this->user('institution', 'owner');
        $this->actingAs($owner);

        return Institution::query()->create(['name' => 'Red de prueba', 'owner_user_id' => $owner->id]);
    }

    private function endpoint(Institution $institution, string $agent): string
    {
        return route('institution.agents.run', ['agent' => $agent, 'institution' => $institution->id]);
    }

    private function hospital(Institution $institution, string $code): MedicalUnit
    {
        $hospital = MedicalUnit::query()->create([
            'institution_id' => $institution->id, 'name' => 'Hospital '.$code, 'clues' => $code,
            'beds' => 24, 'status' => 'active',
        ]);
        $service = Service::query()->create([
            'name' => 'Servicio '.$code, 'specialty' => 'Especialidad '.$code, 'status' => 'active',
            'metadata' => ['institution_ids' => [$institution->id]],
        ]);
        ContractedService::query()->create([
            'institution_id' => $institution->id, 'medical_unit_id' => $hospital->id, 'service_id' => $service->id,
            'contract_number' => 'Contrato '.$code, 'status' => 'active', 'ends_at' => now()->addWeek(),
        ]);
        MedicationCatalogItem::query()->create(['institution_id' => $institution->id, 'name' => 'Medicamento '.$code, 'status' => 'active']);
        ProviderRequest::query()->create([
            'medical_unit_id' => $hospital->id, 'request_type' => 'medication', 'status' => 'requested',
            'requested_at' => now(), 'payload' => ['notes' => 'Nota privada'],
        ]);
        Appointment::query()->create([
            'medical_unit_id' => $hospital->id, 'starts_at' => now(), 'ends_at' => now()->addMinutes(30),
            'status' => 'scheduled', 'reason' => 'Motivo privado',
        ]);

        return $hospital;
    }

    public function test_dashboard_renders_all_ten_actions_before_loading_templates(): void
    {
        $institution = $this->institution();
        $dashboard = $this->get(route('institution.dashboard'))->assertOk()
            ->assertDontSee('data-agent-center-config', false);
        $this->assertSame(10, substr_count($dashboard->getContent(), 'class="ia-button ia-card"'));
        foreach (self::AGENTS as $agent) {
            $dashboard->assertSee(route('institution.agents.run', [
                'agent' => $agent, 'institution' => $institution->id,
            ], false));
        }
    }

    public function test_all_ten_agents_can_run_with_or_without_hospitals_and_only_return_institutional_results(): void
    {
        $institution = $this->institution();
        $other = Institution::query()->create(['name' => 'Otra red']);
        $this->hospital($other, 'EXTERNO');

        foreach ([false, true] as $withHospital) {
            if ($withHospital) {
                $this->hospital($institution, 'LOCAL');
            }
            foreach (self::AGENTS as $agent) {
                $report = $this->postJson($this->endpoint($institution, $agent))
                    ->assertOk()->assertJsonPath('agent', $agent)
                    ->assertJsonStructure(['ran_at', 'summary', 'metrics', 'columns', 'rows', 'recommendation'])
                    ->assertDontSee('EXTERNO')->assertDontSee('Motivo privado')->assertDontSee('Nota privada')
                    ->json();
                $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $report['ran_at']);
                $this->assertNotEmpty($report['summary'], $agent);
                $this->assertNotEmpty($report['recommendation'], $agent);
                $this->assertNotEmpty($report['metrics'], $agent);
                $this->assertNotEmpty($report['columns'], $agent);
                $this->assertIsArray($report['rows'], $agent);
                foreach ($report['rows'] as $row) {
                    $this->assertCount(count($report['columns']), $row, $agent);
                    $this->assertTrue(array_is_list($row), $agent);
                    foreach ($row as $cell) {
                        $this->assertIsScalar($cell, $agent);
                    }
                }
                if ($agent === 'units') {
                    $this->assertCount((int) $withHospital, $report['rows']);
                }
            }
        }
    }

    public function test_runs_read_current_hospital_capacity_and_upcoming_contracts(): void
    {
        $institution = $this->institution();
        $hospital = $this->hospital($institution, 'LOCAL');
        $this->postJson($this->endpoint($institution, 'units'))->assertOk()
            ->assertJsonPath('rows.0.0', $hospital->name)->assertJsonPath('rows.0.1', 'LOCAL');
        $this->postJson($this->endpoint($institution, 'contracts'))->assertOk()
            ->assertJsonPath('rows.0.0', $hospital->name)->assertJsonPath('rows.0.2', 'Contrato LOCAL');
        $url = $this->endpoint($institution, 'capacity');
        $this->postJson($url)->assertOk()->assertJsonPath('rows.0.1', 24);
        $hospital->update(['beds' => 35]);
        $this->postJson($url)->assertOk()->assertJsonPath('rows.0.1', 35);
    }

    public function test_reports_distinguish_expired_contracts_disabled_medications_and_overdue_requests(): void
    {
        $institution = $this->institution();
        $hospital = $this->hospital($institution, 'LOCAL');
        $institution->services()->update(['ends_at' => today()->subDay()]);
        UnitMedicationSetting::query()->create([
            'medical_unit_id' => $hospital->id,
            'medication_catalog_item_id' => MedicationCatalogItem::where('institution_id', $institution->id)->sole()->id,
            'is_active' => false,
        ]);
        Doctor::query()->create([
            'full_name' => 'Nombre privado', 'medical_unit_id' => $hospital->id,
            'specialty' => 'Especialidad LOCAL', 'status' => 'active',
        ]);
        ProviderRequest::query()->create([
            'medical_unit_id' => $hospital->id, 'request_type' => 'maintenance', 'status' => 'requested',
            'requested_at' => now()->subDays(2), 'required_at' => now()->subDay(),
        ]);

        $this->postJson($this->endpoint($institution, 'contracts'))->assertJsonPath('rows.0.4', 'Vencido');
        $this->postJson($this->endpoint($institution, 'services'))->assertJsonPath('rows.0.1', 0);
        $this->postJson($this->endpoint($institution, 'medications'))->assertJsonPath('rows.0', [$hospital->name, 0, 1]);
        $this->postJson($this->endpoint($institution, 'doctors'))->assertJsonPath('rows.0.2', 1)->assertDontSee('Nombre privado');
        $this->postJson($this->endpoint($institution, 'specialties'))->assertJsonPath('metrics.Con médicos', 1);
        $this->postJson($this->endpoint($institution, 'maintenance'))->assertJsonPath('rows.0.4', 1);
        $this->postJson($this->endpoint($institution, 'requests'))->assertJsonPath('rows.0', [$hospital->name, 2, 2, 1, 0]);
        $this->postJson($this->endpoint($institution, 'appointments'))->assertJsonPath('rows.0.3', 1);
    }

    public function test_unknown_agents_foreign_institutions_and_unprivileged_users_are_rejected(): void
    {
        $institution = $this->institution();
        $other = Institution::query()->create(['name' => 'Otra red']);
        $this->postJson($this->endpoint($institution, 'missing'))->assertNotFound();
        $this->postJson($this->endpoint($other, 'units'))->assertForbidden();
        foreach (['institution', 'unit', 'operational', 'patient'] as $role) {
            $this->actingAs($this->user($role, $role))
                ->postJson($this->endpoint($institution, 'units'))->assertForbidden();
        }
    }

    public function test_administrators_only_see_the_selected_institution(): void
    {
        $this->hospital(Institution::query()->create(['name' => 'A']), 'EXTERNO');
        $selected = Institution::query()->create(['name' => 'B']);
        $this->hospital($selected, 'LOCAL');
        foreach (['admin', 'superadmin'] as $role) {
            $this->actingAs($this->user($role, $role))
                ->postJson($this->endpoint($selected, 'units'))->assertOk()
                ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.1', 'LOCAL');
        }
    }
}
