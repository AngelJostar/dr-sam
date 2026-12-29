<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstitutionUnitRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private string $dashboard;

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::create([
            'name' => 'Administración hospitalaria', 'username' => 'institucion.registro',
            'role' => 'institution', 'module' => 'institution', 'status' => 'active',
        ]);
        $this->institution = Institution::create([
            'owner_user_id' => $owner->id,
            'name' => 'Red Hospitalaria del Valle',
            'legal_name' => 'Red Hospitalaria del Valle, S.A. de C.V.',
            'metadata' => ['rfc' => 'XAXX010101000'],
        ]);
        $this->dashboard = route('institution.dashboard', ['institution' => $this->institution->id, 'section' => 'units']);
        $this->store = route('institution.units.store');
        $this->actingAs($owner);
    }

    public function test_registration_persists_contact_tax_and_schedule_and_assigns_only_selected_services_to_the_new_unit(): void
    {
        $otherUnit = $this->institution->medicalUnits()->create(['name' => 'Hospital Norte']);
        $contracted = Service::create(['name' => 'Imagenología', 'status' => 'active']);
        $existing = $otherUnit->contractedServices()->create([
            'institution_id' => $this->institution->id, 'service_id' => $contracted->id,
            'status' => 'active', 'metadata' => ['sla' => '8 h'],
        ]);
        $custom = $this->service('Rehabilitación');
        $this->service('Hemodiálisis');
        $input = $this->registration() + ['service_ids' => [$custom->id, $contracted->id]];

        $this->post($this->store, $input)->assertSessionHasNoErrors()
            ->assertRedirect(route('institution.dashboard', ['institution' => $this->institution->id]));

        $unit = $this->institution->medicalUnits()->where('clues', $input['clues'])->sole();
        foreach (['code', 'type', 'typology', 'status', 'contact'] as $field) {
            $this->assertSame($input[$field], $unit->{$field}, $field);
        }
        foreach ([
            'short_name', 'notes', 'legal_name', 'rfc', 'tax_regime', 'cfdi_use', 'billing_email',
            'billing_phone', 'maps_url', 'contact_position', 'phone', 'email', 'reception_hours', 'operating_days',
        ] as $field) {
            $this->assertSame($input[$field], $unit->metadata[$field], $field);
        }
        $this->assertDatabaseHas('users', ['id' => $unit->metadata['user_id'], 'role' => 'unit']);
        $this->assertCount(2, $unit->contractedServices);
        foreach ([$custom, $contracted] as $service) {
            $this->assertDatabaseHas('contracted_services', [
                'institution_id' => $this->institution->id, 'medical_unit_id' => $unit->id,
                'service_id' => $service->id, 'status' => 'active',
            ]);
        }
        $this->assertDatabaseCount('contracted_services', 3);
        $this->assertSame('active', $existing->refresh()->status);
        $this->assertSame('8 h', $existing->metadata['sla']);
        $this->assertSame($otherUnit->id, $existing->medical_unit_id);
    }

    public function test_tax_copy_uses_available_institution_values_and_keeps_the_remaining_unit_fields(): void
    {
        $input = array_replace($this->registration(), ['use_institution_tax_data' => '1', 'status' => 'inactive']);
        $this->post($this->store, $input)->assertSessionHasNoErrors()->assertRedirect();

        $unit = $this->institution->medicalUnits()->sole();
        $this->assertSame('inactive', $unit->status);
        $this->assertTrue($unit->metadata['use_institution_tax_data']);
        $this->assertSame($this->institution->legal_name, $unit->metadata['legal_name']);
        $this->assertSame($this->institution->metadata['rfc'], $unit->metadata['rfc']);
        foreach (['tax_regime', 'cfdi_use', 'billing_email', 'billing_phone'] as $field) {
            $this->assertSame($input[$field], $unit->metadata[$field], $field);
        }
        $this->assertCount(0, $unit->contractedServices);
    }

    public function test_service_picker_is_scoped_to_active_services_and_restores_selections_after_invalid_registration(): void
    {
        $allowed = $this->service('Rehabilitación');
        $inactive = $this->service('Imagenología', 'inactive');
        $foreign = $this->service('Radiología externa', 'active', Institution::create(['name' => 'Red externa']));
        $xpath = $this->dashboardXPath();
        $form = '//dialog[@id="institution-unit-dialog"]//form[@id="institution-unit-form"]';
        $picker = '//dialog[@id="institution-unit-services-dialog"]';
        $checkbox = $picker.'//input[@type="checkbox" and @name="service_ids[]" and @form="institution-unit-form"]';
        $this->assertCount(1, $xpath->query($form.'//button[@type="button" and @aria-controls="institution-unit-services-dialog"]'));
        $this->assertCount(1, $xpath->query($picker));
        $this->assertStringContainsString('Seleccionar todo', $xpath->evaluate('string('.$picker.')'));
        $shared = Service::where('external_id', 'laboratorio')->sole();
        foreach ([$allowed, $shared] as $service) {
            $this->assertCount(1, $xpath->query($checkbox.'[@value="'.$service->id.'"]'));
        }
        foreach ([$inactive, $foreign] as $service) {
            $this->assertCount(0, $xpath->query($picker.'//input[@name="service_ids[]" and @value="'.$service->id.'"]'));
        }

        $input = array_replace($this->registration(), [
            'billing_email' => 'invalido', 'email' => 'sin-correo', 'status' => 'desconocido',
            'operating_days' => ['tue', 'otro'], 'service_ids' => [(string) $allowed->id],
        ]);
        $this->from($this->dashboard)->post($this->store, $input)
            ->assertRedirect($this->dashboard)->assertSessionHasErrors(['billing_email', 'email', 'status', 'operating_days.1'])
            ->assertSessionHasInput('form_context', 'unit');
        $this->assertNoRegistration();
        $xpath = $this->dashboardXPath();
        $this->assertCount(1, $xpath->query('//dialog[@id="institution-unit-dialog" and @data-retry]'));
        $this->assertSame($input['contact'], $xpath->evaluate('string('.$form.'//input[@name="contact"]/@value)'));
        $this->assertSame($input['legal_name'], $xpath->evaluate('string('.$form.'//input[@name="legal_name"]/@value)'));
        $this->assertCount(1, $xpath->query($form.'//input[@name="operating_days[]" and @value="tue" and @checked]'));
        $this->assertCount(1, $xpath->query($checkbox.'[@checked]'));
        $this->assertSame((string) $allowed->id, $xpath->evaluate('string('.$checkbox.'[@checked]/@value)'));
    }

    public function test_mixed_selections_with_inactive_or_foreign_services_leave_no_partial_registration(): void
    {
        $allowed = $this->service('Rehabilitación');
        $inactive = $this->service('Imagenología', 'inactive');
        $foreign = $this->service('Radiología externa', 'active', Institution::create(['name' => 'Red externa']));
        foreach ([$inactive, $foreign] as $invalid) {
            $this->from($this->dashboard)->post($this->store, $this->registration() + [
                'service_ids' => [$allowed->id, $invalid->id],
            ])->assertRedirect($this->dashboard)->assertSessionHasErrors('service_ids');
            $this->assertNoRegistration();
        }
    }

    public function test_unit_creation_permission_does_not_grant_permission_to_assign_services(): void
    {
        $allowed = $this->service('Rehabilitación');
        $permissions = config('drsam_permissions');
        $permissions['institution.services.manage'] = [];
        config(['drsam_permissions' => $permissions]);
        $this->post($this->store, $this->registration() + ['service_ids' => [$allowed->id]])->assertForbidden();
        $this->assertNoRegistration();
        $this->post($this->store, $this->registration())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('medical_units', 1);
        $this->assertDatabaseCount('contracted_services', 0);
    }

    private function dashboardXPath(): \DOMXPath
    {
        $html = $this->get($this->dashboard)->assertOk()->getContent();
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }

    private function assertNoRegistration(): void
    {
        $this->assertDatabaseCount('medical_units', 0);
        $this->assertDatabaseCount('contracted_services', 0);
        $this->assertDatabaseMissing('users', ['role' => 'unit']);
    }

    private function service(string $name, string $status = 'active', ?Institution $owner = null): Service
    {
        return Service::create([
            'name' => $name, 'status' => $status,
            'metadata' => ['institution_ids' => [($owner ?? $this->institution)->id]],
        ]);
    }

    private function registration(): array
    {
        return [
            'institution' => $this->institution->id, 'form_context' => 'unit',
            'clues' => 'MCSSA000001', 'name' => 'Hospital Infantil del Valle', 'short_name' => 'Infantil del Valle',
            'entity' => 'Morelos', 'municipality' => 'Cuernavaca', 'care_level' => 'Segundo Nivel',
            'typology' => 'Hospital General', 'type' => 'Hospital', 'code' => 'HIV-01', 'status' => 'active',
            'address' => 'Calle del Valle 150', 'beds' => 24, 'notes' => 'Ingreso por la puerta norte',
            'unit_username' => 'unidad.'.Str::random(8), 'unit_password' => Str::random(24),
            'legal_name' => 'Hospital Infantil del Valle, S.A. de C.V.', 'rfc' => 'XEXX010101000',
            'tax_regime' => '601', 'cfdi_use' => 'G03', 'billing_email' => 'facturas@example.test',
            'billing_phone' => '7770000101', 'maps_url' => 'https://maps.google.com/?q=18.92,-99.23',
            'contact' => 'María del Valle', 'contact_position' => 'Coordinadora de recepción',
            'phone' => '7770000102', 'email' => 'recepcion@example.test',
            'reception_hours' => '08:00 a 17:00', 'operating_days' => ['mon', 'wed', 'fri'],
        ];
    }
}
