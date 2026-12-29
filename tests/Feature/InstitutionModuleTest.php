<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ContractedService;
use App\Models\Doctor;
use App\Models\Institution;
use App\Models\InventoryItem;
use App\Models\MedicalUnit;
use App\Models\MedicationCatalogItem;
use App\Models\OperationalArea;
use App\Models\OperationalProfile;
use App\Models\Patient;
use App\Models\PharmacyProduct;
use App\Models\Provider;
use App\Models\ProviderRequest;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstitutionModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_institution_user_can_open_native_dashboard(): void
    {
        $user = User::query()->create([
            'name' => 'Institucion Test',
            'username' => 'institucion.test',
            'email' => 'institucion@test.local',
            'role' => 'institution',
            'module' => 'institution',
            'status' => 'active',
        ]);

        $institution = Institution::query()->create([
            'owner_user_id' => $user->id,
            'external_id' => 'inst-test',
            'name' => 'Institucion Nativa Test',
            'status' => 'active',
        ]);

        $unit = MedicalUnit::query()->create([
            'institution_id' => $institution->id,
            'name' => 'Unidad Institucional',
            'code' => 'UI',
            'beds' => 40,
            'status' => 'active',
        ]);

        $doctor = Doctor::query()->create([
            'medical_unit_id' => $unit->id,
            'full_name' => 'Dr Institucional',
            'status' => 'active',
        ]);

        $patient = Patient::query()->create([
            'full_name' => 'Paciente Institucional',
            'status' => 'active',
        ]);

        Appointment::query()->create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'medical_unit_id' => $unit->id,
            'status' => 'scheduled',
            'starts_at' => now()->addDay(),
        ]);

        $service = Service::query()->create([
            'name' => 'Servicio Institucional',
            'status' => 'active',
        ]);

        ContractedService::query()->create([
            'institution_id' => $institution->id,
            'medical_unit_id' => $unit->id,
            'service_id' => $service->id,
            'contract_number' => 'INST-001',
            'status' => 'active',
        ]);

        $area = OperationalArea::query()->create([
            'key' => 'area-inst',
            'label' => 'Area Institucional',
        ]);

        OperationalProfile::query()->create([
            'user_id' => $user->id,
            'medical_unit_id' => $unit->id,
            'operational_area_id' => $area->id,
            'status' => 'active',
        ]);

        MedicationCatalogItem::query()->create([
            'institution_id' => $institution->id,
            'name' => 'Catalogo Institucional',
            'status' => 'active',
        ]);

        $product = PharmacyProduct::query()->create([
            'name' => 'Producto Institucional',
            'price' => 80,
            'status' => 'active',
        ]);

        InventoryItem::query()->create([
            'pharmacy_product_id' => $product->id,
            'medical_unit_id' => $unit->id,
            'quantity' => 25,
            'status' => 'available',
        ]);

        $provider = Provider::query()->create([
            'name' => 'Proveedor Institucional',
            'provider_type' => 'npt',
            'status' => 'active',
        ]);

        ProviderRequest::query()->create([
            'provider_id' => $provider->id,
            'patient_id' => $patient->id,
            'medical_unit_id' => $unit->id,
            'external_id' => 'REQ-INST-001',
            'request_type' => 'npt',
            'status' => 'requested',
            'requested_at' => now(),
        ]);

        $unitsResponse = $this->actingAs($user)
            ->get(route('institution.dashboard'))
            ->assertOk()
            ->assertSee('institution-native-screen')
            ->assertSee('institution-navigation')
            ->assertDontSee('institution-native-sidebar')
            ->assertSee('institution-native-table')
            ->assertSee('Institucion Nativa Test')
            ->assertSee('Unidad Institucional')
            ->assertSee('Catálogo de Hospitales')
            ->assertSee('aria-controls="institution-unit-dialog"', false)
            ->assertDontSeeText('Operación institucional')
            ->assertDontSeeText('Administra las unidades médicas de tu institución')
            ->assertSee('data-institution-catalog-row="units"', false)
            ->assertSee('data-drsam-table-filter-value="No registrada"', false)
            ->assertSee('data-drsam-table-filter-value="Editar y eliminar"', false)
            ->assertDontSee('<iframe', false);

        foreach (['all', 'active', 'maintenance', 'inactive'] as $status) {
            $unitsResponse->assertSee('data-institution-toolbar-filter="'.$status.'"', false);
        }

        $xpath = $this->catalogXPath($unitsResponse->getContent());
        $filters = [];
        foreach ($xpath->query('//button[@data-institution-carousel-filter]') as $filter) {
            $filters[$filter->getAttribute('data-institution-carousel-filter')] = trim($filter->textContent);
        }
        $this->assertSame([
            'all' => 'Catálogo',
            'third-level' => 'Hospitales de tercer nivel',
            'second-level' => 'Hospitales de segundo nivel',
            'first-level' => 'Hospitales de primer nivel',
        ], $filters);

        $subunitResponse = $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'subunits']))
            ->assertOk()
            ->assertSee('Catálogo de centros de atención y servicios')
            ->assertDontSee('Catálogo de subunidades')
            ->assertDontSeeText('Operación institucional')
            ->assertDontSeeText('Consultorios, salas y áreas asistenciales de las unidades adscritas')
            ->assertSee('data-institution-catalog-shell="subunits"', false)
            ->assertDontSee('data-institution-carousel-filter=', false)
            ->assertSee('data-institution-toolbar-filter="maintenance"', false)
            ->assertSee('data-institution-toolbar-filter="inactive"', false)
            ->assertSee('Unidad Institucional')
            ->assertSeeInOrder([
                'institution-list-heading', 'data-subunit-unit-filter', 'data-institution-catalog-search',
                'data-operational-table-scroll', 'institution-subunit-catalog-table',
            ], false)
            ->assertSee('js/operational-table-scroll.js')
            ->assertSee('Espacios que puede incluir')
            ->assertSee('Equipamiento asociado')
            ->assertSee('Espacios registrados')
            ->assertSee('Equipos asignados')
            ->assertSeeInOrder(['>Ver</th>', '>Editar</th>', '>Espacios</th>', '>Equipos</th>'], false)
            ->assertSee('Hospitalización general')
            ->assertSee('Mortuorio')
            ->assertSee('data-subunit-action="view"', false)
            ->assertSee('data-subunit-action="spaces"', false)
            ->assertSee('Mostrando 36 de 36 subunidades')
            ->assertDontSee('Paginacion de subunidades')
            ->assertDontSee('Subunidades por pagina');

        $this->assertSame(36, substr_count($subunitResponse->getContent(), 'data-subunit-catalog-index='));
        $this->assertSame(3, substr_count($subunitResponse->getContent(), 'data-drsam-table-filter-skip-column'));

        $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'pharmacies']))
            ->assertOk()
            ->assertSee('Catálogo de farmacias institucionales')
            ->assertSee('Farmacias')
            ->assertSee('Farmacia institucional Unidad Institucional')
            ->assertSee('Unidad Institucional');

        $servicesResponse = $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'services']))
            ->assertOk()
            ->assertSeeInOrder(['<h1>Servicios', 'data-service-create-open', 'data-service-create-dialog', 'data-service-carousel'], false)
            ->assertDontSee('Catálogo de servicios')
            ->assertDontSeeText('Operación institucional')
            ->assertDontSeeText('Administra los servicios y las unidades donde están habilitados')
            ->assertSee('Consulta externa')
            ->assertSee('Habilitar servicio a unidades')
            ->assertSee('Información del contrato')
            ->assertSee('data-service-empty', false)
            ->assertSee('data-drsam-table-filter-empty', false)
            ->assertDontSee('data-service-tab=', false)
            ->assertDontSee('data-service-tab-panel=', false)
            ->assertDontSee('data-service-units-panel', false)
            ->assertSee('Condiciones particulares')
            ->assertSee('Seleccionar visibles')
            ->assertDontSee('Guardar unidades')
            ->assertDontSee('Guardar resumen')
            ->assertSee('Unidad Institucional');

        $xpath = $this->catalogXPath($servicesResponse->getContent());
        foreach ($servicesResponse->viewData('servicesCatalog') as $listedService) {
            foreach (['units', 'edit', 'contract'] as $mode) {
                $id = "institution-service-{$mode}-{$listedService->id}";
                $this->assertCount(1, $xpath->query('//button[@aria-controls="'.$id.'"]'), $id);
                $dialogs = $xpath->query('//dialog[@id="'.$id.'"]');
                $this->assertCount(1, $dialogs, $id);
                $dialog = $dialogs->item(0);
                $this->assertCount(1, $xpath->query('.//button[@aria-label="Cerrar"]', $dialog), $id);
                $this->assertCount(1, $xpath->query('.//button[@type="submit" and normalize-space(.)="Guardar cambios"]', $dialog), $id);
                $unitInputs = $xpath->query('.//*[@name="unit_ids[]"]', $dialog);
                if ($mode === 'units') {
                    $this->assertCount(1, $unitInputs, $id);
                    $this->assertSame((string) $unit->id, $unitInputs->item(0)->getAttribute('value'), $id);
                    $this->assertSame(route('institution.services.units.sync', $listedService), $xpath->evaluate('string(.//form[@method="post"]/@action)', $dialog), $id);
                } else {
                    $this->assertCount(0, $unitInputs, $id);
                }
            }
        }

        $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'medications']))
            ->assertOk()
            ->assertSee('Catálogo institucional de medicamentos')
            ->assertDontSeeText('Operación institucional')
            ->assertDontSeeText('Medicamentos institucionales disponibles para las unidades adscritas')
            ->assertDontSeeText('Fuente oficial: listado esencial de primer nivel 2026')
            ->assertSee('data-institution-catalog-shell="medications"', false)
            ->assertSee('data-institution-catalog-row="medications"', false)
            ->assertSee('<th>Activo</th>', false)
            ->assertSee('data-institution-medication-toggle', false)
            ->assertSee('role="switch"', false)
            ->assertSee('Nuevo medicamento')
            ->assertSee('aria-controls="institution-medication-dialog"', false)
            ->assertSee('Buscar clave')
            ->assertSee('data-institution-toolbar-filter="inactive"', false);

        $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'doctors']))
            ->assertOk()
            ->assertSee('Catálogo de médicos')
            ->assertDontSeeText('Operación institucional')
            ->assertDontSeeText('Personal médico adscrito a las unidades de')
            ->assertSee('data-institution-catalog-row="doctors"', false)
            ->assertSee($doctor->full_name);

        $specialtiesResponse = $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'specialties']))
            ->assertOk()
            ->assertSee('Catálogo institucional de especialidades')
            ->assertDontSeeText('Operación institucional')
            ->assertDontSeeText('Especialidades institucionales disponibles para las unidades de')
            ->assertSee('Nueva especialidad')
            ->assertSee('Editar')
            ->assertSee('Eliminar');

        $xpath = $this->catalogXPath($specialtiesResponse->getContent());
        $rows = $xpath->query('//tr[@data-specialty-row]');
        $this->assertGreaterThan(0, $rows->length);
        foreach ($rows as $row) {
            $toggle = $row->getAttribute('data-status') === 'active' ? 'Inactivar' : 'Activar';
            foreach (['Editar', $toggle, 'Eliminar'] as $label) {
                $this->assertCount(1, $xpath->query(
                    './/button[contains(concat(" ", normalize-space(@class), " "), " institution-specialty-action ") and normalize-space(.)="'.$label.'"]',
                    $row
                ), $label);
            }
        }

        $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'create-unit']))
            ->assertOk()
            ->assertSee('Catálogo de Hospitales')
            ->assertSee('Nueva unidad')
            ->assertSee('CLUES')
            ->assertSee('Usuario de unidad')
            ->assertSee('Guardar cambios');

        $this->actingAs($user)
            ->get(route('institution.dashboard', ['section' => 'create-service']))
            ->assertOk()
            ->assertSee('Alta de servicios')
            ->assertSee('Nuevo servicio')
            ->assertSee('Unidades con servicio contratado')
            ->assertSee('Datos del Servicio')
            ->assertSee('Guardar servicio');

        $this->actingAs($user)
            ->post(route('institution.services.store'), [
                'unit_ids' => [$unit->id],
                'category' => 'Asistenciales',
                'specialty' => 'Nefrologia',
                'name' => 'Hemodialisis Institucional',
                'starts_at' => '2026-07-20',
                'ends_at' => '2027-07-20',
                'sla' => '24 h',
                'form_context' => 'service',
            ])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'services']));

        $createdService = Service::query()->where('name', 'Hemodialisis Institucional')->firstOrFail();
        $this->assertDatabaseHas('services', [
            'id' => $createdService->id,
            'category' => 'Asistenciales',
            'specialty' => 'Nefrologia',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('contracted_services', [
            'institution_id' => $institution->id,
            'medical_unit_id' => $unit->id,
            'service_id' => $createdService->id,
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->post(route('institution.units.store'), [
                'clues' => 'UTM-001',
                'name' => 'Unidad Test Morelos',
                'entity' => 'Morelos',
                'municipality' => 'Cuernavaca',
                'care_level' => 'Segundo Nivel',
                'typology' => 'Hospital general',
                'address' => 'Calle Institucional 100',
                'latitude' => '18.9218',
                'longitude' => '-99.2340',
                'partida' => 'Partida 1',
                'subpartida' => 'Subpartida 1',
                'beds' => 20,
                'unit_username' => 'unidad.test.morelos',
                'unit_password' => 'Demo2026',
                'form_context' => 'unit',
            ])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id]));

        $this->assertDatabaseHas('medical_units', [
            'institution_id' => $institution->id,
            'clues' => 'UTM-001',
            'name' => 'Unidad Test Morelos',
            'unit_username' => 'unidad.test.morelos',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('users', [
            'username' => 'unidad.test.morelos',
            'role' => 'unit',
            'module' => 'unit',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->post(route('institution.specialties.store'), [
                'name' => 'Especialidad Institucional Nueva',
                'status' => 'active',
                'form_context' => 'specialty',
            ])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties']));

        $this->assertDatabaseHas('services', [
            'name' => 'Especialidad Institucional Nueva',
            'specialty' => 'Especialidad Institucional Nueva',
            'category' => 'Especialidades',
            'status' => 'active',
        ]);

        $createdSpecialty = Service::query()->where('name', 'Especialidad Institucional Nueva')->firstOrFail();
        $this->actingAs($user)
            ->patch(route('institution.specialties.update', $createdSpecialty), [
                'name' => 'Especialidad Institucional Editada',
                'status' => 'inactive',
                'form_context' => 'specialty',
                'form_mode' => 'edit',
            ])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties']));

        $this->assertDatabaseHas('services', [
            'id' => $createdSpecialty->id,
            'name' => 'Especialidad Institucional Editada',
            'specialty' => 'Especialidad Institucional Editada',
            'status' => 'inactive',
        ]);

        $this->actingAs($user)
            ->patch(route('institution.specialties.status', $createdSpecialty), ['status' => 'active'])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties']));

        $this->assertDatabaseHas('services', [
            'id' => $createdSpecialty->id,
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->delete(route('institution.specialties.destroy', $createdSpecialty))
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'specialties']));

        $this->assertDatabaseMissing('services', ['id' => $createdSpecialty->id]);

        $this->actingAs($user)
            ->post(route('institution.medications.store'), [
                'cnis' => '010.000.9999.00',
                'therapeutic_group' => 'Grupo prueba institucional',
                'name' => 'Medicamento Institucional Nuevo',
                'description' => 'Descripcion del medicamento institucional nuevo',
                'mobile_units' => 'no',
                'basic_units' => 'yes',
                'cessa' => 'undefined',
                'status' => 'active',
            ])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'medications']));

        $this->assertDatabaseHas('medication_catalog_items', [
            'institution_id' => $institution->id,
            'cnis' => '010.000.9999.00',
            'name' => 'Medicamento Institucional Nuevo',
            'status' => 'active',
        ]);

        $createdMedication = MedicationCatalogItem::query()->where('cnis', '010.000.9999.00')->firstOrFail();
        $catalog = route('institution.dashboard', ['institution' => $institution->id, 'section' => 'medications']);
        $updateUrl = route('institution.medications.update', $createdMedication);
        $this->from($catalog)->patch($updateUrl, [
            'institution' => $institution->id,
            'form_context' => 'medication',
            'form_mode' => 'edit',
            'medication_id' => $createdMedication->id,
            'name' => 'Edición incompleta',
        ])->assertRedirect($catalog)->assertSessionHasErrors('cnis');
        $retry = $this->get($catalog)->assertOk();
        $xpath = $this->catalogXPath($retry->getContent());
        $form = '//dialog[@id="institution-medication-dialog" and @data-retry]//form[@action="'.$updateUrl.'"]';
        $this->assertCount(1, $xpath->query($form.'//input[@name="_method" and @value="PATCH" and not(@disabled)]'));
        $this->assertSame('Edición incompleta', $xpath->evaluate('string('.$form.'//input[@name="name"]/@value)'));

        $this->actingAs($user)
            ->patch(route('institution.medications.update', $createdMedication), [
                'cnis' => '010.000.9999.01',
                'therapeutic_group' => 'Grupo actualizado',
                'name' => 'Medicamento Institucional Editado',
                'description' => 'Descripcion institucional actualizada',
                'mobile_units' => 'yes',
                'basic_units' => 'no',
                'cessa' => 'yes',
                'status' => 'inactive',
            ])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'medications']));

        $this->assertDatabaseHas('medication_catalog_items', [
            'id' => $createdMedication->id,
            'institution_id' => $institution->id,
            'cnis' => '010.000.9999.01',
            'name' => 'Medicamento Institucional Editado',
            'status' => 'inactive',
        ]);

        $this->actingAs($user)
            ->post(route('institution.services.units.sync', $service), [])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'services']));

        $this->assertDatabaseHas('contracted_services', [
            'institution_id' => $institution->id,
            'medical_unit_id' => $unit->id,
            'service_id' => $service->id,
            'status' => 'inactive',
        ]);

        $this->actingAs($user)
            ->post(route('institution.services.units.sync', $service), ['unit_ids' => [$unit->id]])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id, 'section' => 'services']));

        $this->assertDatabaseHas('contracted_services', [
            'institution_id' => $institution->id,
            'medical_unit_id' => $unit->id,
            'service_id' => $service->id,
            'status' => 'active',
        ]);
    }

    public function test_service_dialogs_save_only_their_fields_and_keep_the_selected_service_on_return(): void
    {
        $user = User::create([
            'name' => 'Administración de servicios', 'username' => 'institucion.servicios',
            'role' => 'institution', 'module' => 'institution', 'status' => 'active',
        ]);
        $institution = Institution::create(['owner_user_id' => $user->id, 'name' => 'Red Hospitalaria del Valle']);
        $north = $institution->medicalUnits()->create(['name' => 'Hospital Norte']);
        $south = $institution->medicalUnits()->create(['name' => 'Hospital Sur']);
        $dashboard = route('institution.dashboard', ['institution' => $institution->id, 'section' => 'services']);
        $this->actingAs($user)->get($dashboard)->assertOk();
        $service = Service::where('external_id', 'laboratorio')->firstOrFail();
        $service->update(['metadata' => [
            'summary' => 'Estudios de laboratorio', 'conditions' => 'Atención continua', 'sla' => '12 h',
        ]]);
        $contract = $service->contractedServices()->create([
            'institution_id' => $institution->id, 'medical_unit_id' => $north->id, 'status' => 'active',
            'starts_at' => '2026-01-01', 'ends_at' => '2026-12-31',
            'metadata' => ['sla' => '4 h', 'conditions' => 'Entrega en la unidad'],
        ]);
        $update = route('institution.services.update', $service);
        $context = ['institution' => $institution->id, 'service_id' => $service->id];
        $details = ['contract_provider' => 'Laboratorio Horizonte', 'contract_validity' => 'Enero a diciembre de 2026'];

        $this->patch($update, $context + ['service_dialog' => 'contract'] + $details)
            ->assertSessionHasNoErrors()->assertRedirect($dashboard)->assertSessionHas('service_id', $service->id);
        $service->refresh();
        $this->assertSame('active', $service->status);
        $this->assertSame('Estudios de laboratorio', $service->metadata['summary']);
        $this->assertSame('Atención continua', $service->metadata['conditions']);
        $this->assertSame('12 h', $service->metadata['sla']);
        $this->assertSame($details['contract_provider'], $service->metadata['contract_provider']);
        $this->assertSame($details['contract_validity'], $service->metadata['contract_validity']);
        $this->assertSame('active', $contract->refresh()->status);
        $this->assertSame('4 h', $contract->metadata['sla']);
        $this->assertSame(1, $service->contractedServices()->count());

        $southContract = [
            'service_id' => $service->id, 'institution_id' => $institution->id, 'medical_unit_id' => $south->id,
        ];
        foreach ([[], ['unit_ids' => [$south->id]]] as $extra) {
            $this->patch($update, $context + ['service_dialog' => 'edit', 'status' => 'inactive'] + $extra)
                ->assertSessionHasNoErrors()->assertRedirect($dashboard)->assertSessionHas('service_id', $service->id);
            $this->assertSame('active', $contract->refresh()->status);
            $this->assertDatabaseMissing('contracted_services', $southContract);
        }
        $this->get($dashboard)->assertOk()->assertSee($details['contract_provider'])->assertSee($details['contract_validity']);
        $service->refresh();
        $this->assertSame('inactive', $service->status, 'Volver al catálogo no debe reactivar servicios predeterminados.');
        foreach ($details as $field => $value) {
            $this->assertSame($value, $service->metadata[$field]);
        }

        $this->post(route('institution.services.units.sync', $service), ['unit_ids' => [$north->id, $south->id]])
            ->assertSessionHasNoErrors()->assertRedirect($dashboard)->assertSessionHas('service_id', $service->id);
        $this->assertDatabaseHas('contracted_services', $southContract + ['status' => 'active']);
        $this->assertSame('active', $contract->refresh()->status);
        $this->assertSame('2026-01-01', $contract->starts_at->toDateString());
        $this->assertSame('2026-12-31', $contract->ends_at->toDateString());
        $this->assertSame('4 h', $contract->metadata['sla']);
        $this->assertSame('Entrega en la unidad', $contract->metadata['conditions']);

        $this->from($dashboard)->post(route('institution.services.units.sync', $service), $context + [
            'service_dialog' => 'units',
            'unit_ids' => [$north->id],
            'apply_terms' => '1',
            'starts_at' => '2026-12-03',
            'ends_at' => '2026-12-01',
        ])->assertRedirect($dashboard)->assertSessionHasErrors('ends_at');

        $retry = $this->get($dashboard)->assertOk()->assertSeeText('Revisa los datos antes de guardar.');
        $xpath = $this->catalogXPath($retry->getContent());
        $this->assertCount(1, $xpath->query('//dialog[@data-retry]'));
        $this->assertSame('institution-service-units-'.$service->id, $xpath->evaluate('string(//dialog[@data-retry]/@id)'));
        $this->assertSame((string) $north->id, $xpath->evaluate('string(//dialog[@data-retry]//input[@name="unit_ids[]" and @checked]/@value)'));
        $this->assertDatabaseHas('contracted_services', $southContract + ['status' => 'active']);
    }

    public function test_empty_unit_catalog_preserves_the_selected_institution_in_navigation_and_actions(): void
    {
        $admin = User::query()->create([
            'name' => 'Administración',
            'username' => 'catalogo.admin',
            'role' => 'superadmin',
            'status' => 'active',
        ]);
        $other = Institution::query()->create(['name' => 'Institución A']);
        MedicalUnit::query()->create(['institution_id' => $other->id, 'name' => 'Unidad de otra institución']);
        $selected = Institution::query()->create(['name' => 'Institución B']);

        $response = $this->actingAs($admin)
            ->get(route('institution.dashboard', ['institution' => $selected->id, 'section' => 'units']))
            ->assertOk()
            ->assertSee('Institución B')
            ->assertSee('Aún no hay unidades registradas')
            ->assertSeeInOrder([
                'Unidades registradas', 'data-operational-table-scroll', 'institution-units-table',
                'data-drsam-table-filter-empty', 'CLUES', 'Servicios activos', 'Acciones',
            ], false)
            ->assertSee('js/operational-table-scroll.js')
            ->assertDontSee('Unidad de otra institución')
            ->assertSeeInOrder(['institution-footer', 'Centro de ayuda', 'Centro de agentes']);

        $xpath = $this->catalogXPath($response->getContent());
        foreach (['units' => 'Hospitales', 'subunits' => 'Centros de Atención y Servicios', 'services' => 'Servicios integrales'] as $section => $label) {
            $url = route('institution.dashboard', ['institution' => $selected->id, 'section' => $section]);
            $this->assertSame($label, $xpath->evaluate('normalize-space(//nav[@class="institution-navigation"]/a[@href="'.$url.'"])'));
        }
        foreach (['medications', 'doctors', 'specialties', 'agents'] as $section) {
            $response->assertSee(route('institution.dashboard', ['institution' => $selected->id, 'section' => $section]));
        }
    }

    private function catalogXPath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($document);
    }

    public function test_unit_and_medication_creation_dialogs_reopen_in_the_selected_institution_after_validation_errors(): void
    {
        $admin = User::query()->create([
            'name' => 'Administración de catálogos',
            'username' => 'catalogos.dialogos',
            'role' => 'superadmin',
            'status' => 'active',
        ]);
        Institution::query()->create(['name' => 'Institución A']);
        $institution = Institution::query()->create(['name' => 'Institución B']);
        $this->actingAs($admin);

        foreach ([
            ['unit', 'units', 'Nueva unidad', 'clues', 'Hospital Infantil del Valle'],
            ['medication', 'medications', 'Nuevo medicamento', 'cnis', 'Medicamento de prueba'],
        ] as [$context, $section, $label, $missing, $name]) {
            $dashboard = route('institution.dashboard', ['institution' => $institution->id, 'section' => $section]);
            $store = route("institution.{$section}.store");
            $id = "institution-{$context}-dialog";
            $response = $this->get($dashboard)->assertOk();
            $xpath = $this->catalogXPath($response->getContent());
            $this->assertCount(1, $xpath->query('//button[@aria-controls="'.$id.'" and contains(normalize-space(.), "'.$label.'")]'), $label);
            $dialogs = $xpath->query('//dialog[@id="'.$id.'"]');
            $this->assertCount(1, $dialogs, $label);
            $dialog = $dialogs->item(0);
            $this->assertFalse($dialog->hasAttribute('data-retry'));
            $this->assertCount(1, $xpath->query('.//button[@aria-label="Cerrar"]', $dialog), $label);
            $forms = $xpath->query('.//form[@method="post" and @action="'.$store.'"]', $dialog);
            $this->assertCount(1, $forms, $label);
            $form = $forms->item(0);
            $this->assertCount(0, $xpath->query('.//input[@name="_method" and not(@disabled)]', $form));
            $this->assertCount(1, $xpath->query('.//button[@type="submit" and normalize-space(.)="Guardar cambios"]', $form), $label);
            $fields = ['institution' => (string) $institution->id, 'form_context' => $context];
            foreach ($fields as $field => $value) {
                $this->assertSame($value, $xpath->evaluate('string(.//input[@type="hidden" and @name="'.$field.'"]/@value)', $form));
            }

            $input = $fields + ['name' => $name];
            if ($context === 'medication') {
                $input['form_mode'] = 'create';
            }
            $this->from($dashboard)->post($store, $input)
                ->assertRedirect($dashboard)->assertSessionHasErrors($missing)->assertSessionHasInput($input);

            $retry = $this->get($dashboard)->assertOk()->assertViewHas('institution', fn ($selected) => $selected->is($institution));
            $xpath = $this->catalogXPath($retry->getContent());
            $this->assertCount(1, $xpath->query('//dialog[@data-retry]'));
            $this->assertSame($id, $xpath->evaluate('string(//dialog[@data-retry]/@id)'));
            $retryForm = '//dialog[@data-retry]//form[@action="'.$store.'"]';
            $this->assertSame((string) $institution->id, $xpath->evaluate('string('.$retryForm.'//input[@name="institution"]/@value)'));
            $this->assertSame($name, $xpath->evaluate('normalize-space('.$retryForm.'//input[@name="name"]/@value | '.$retryForm.'//textarea[@name="name"])'));
        }
    }

    public function test_institution_user_can_open_grouped_unit_registration_form(): void
    {
        $user = User::query()->create([
            'name' => 'Institucion Alta Unidad',
            'username' => 'institucion.alta.unidad',
            'email' => 'institucion.alta.unidad@test.local',
            'role' => 'institution',
            'module' => 'institution',
            'status' => 'active',
        ]);

        $institution = Institution::query()->create([
            'owner_user_id' => $user->id,
            'external_id' => 'inst-unit-form',
            'name' => 'Institucion Formulario Unidad',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)
            ->get(route('institution.dashboard', [
                'institution' => $institution->id,
                'section' => 'create-unit',
            ]))
            ->assertOk()
            ->assertSee('Catálogo de Hospitales')
            ->assertSee('data-unit-create-form', false)
            ->assertSee('Datos generales')
            ->assertSee('Ubicación')
            ->assertSee('Acceso al sistema')
            ->assertSee('data-unit-address-count', false)
            ->assertSee('data-unit-password-toggle', false)
            ->assertSee('Cancelar')
            ->assertSee('Guardar cambios');

        $xpath = $this->catalogXPath($response->getContent());
        $this->assertCount(1, $xpath->query('//dialog[@id="institution-unit-dialog" and @data-open-on-load]//form[@data-unit-create-form]'));
    }

    public function test_institution_user_can_view_and_update_a_unit_password(): void
    {
        $institutionUser = User::query()->create([
            'name' => 'Institucion Credenciales',
            'username' => 'institucion.credenciales',
            'email' => 'institucion.credenciales@test.local',
            'role' => 'institution',
            'module' => 'institution',
            'status' => 'active',
        ]);

        $institution = Institution::query()->create([
            'owner_user_id' => $institutionUser->id,
            'external_id' => 'inst-credentials',
            'name' => 'Institucion Credenciales',
            'status' => 'active',
        ]);

        $unitUser = User::query()->create([
            'name' => 'Unidad Credenciales',
            'username' => 'unidad.credenciales',
            'email' => 'unidad.credenciales@test.local',
            'password' => Hash::make('Demo2026'),
            'role' => 'unit',
            'module' => 'unit',
            'status' => 'active',
        ]);

        $unit = MedicalUnit::query()->create([
            'institution_id' => $institution->id,
            'name' => 'Unidad Credenciales',
            'unit_username' => $unitUser->username,
            'status' => 'active',
            'metadata' => [
                'demo_password' => 'Demo2026',
                'user_id' => $unitUser->id,
            ],
        ]);

        $this->actingAs($institutionUser)
            ->get(route('institution.dashboard', ['institution' => $institution->id]))
            ->assertOk()
            ->assertSeeInOrder(['<th>Usuario</th>', '<th>Contraseña</th>'], false)
            ->assertSee('unidad.credenciales')
            ->assertSee('Demo2026')
            ->assertSee('data-unit-password-open="'.$unit->id.'"', false)
            ->assertSee('Editar contraseña');

        $this->actingAs($institutionUser)
            ->patch(route('institution.units.password', $unit), [
                'institution' => $institution->id,
                'form_context' => 'unit-password',
                'unit_id' => $unit->id,
                'unit_password' => 'NuevaClave2026',
            ])
            ->assertRedirect(route('institution.dashboard', ['institution' => $institution->id]));

        $this->assertSame('NuevaClave2026', data_get($unit->fresh()->metadata, 'demo_password'));
        $this->assertTrue(Hash::check('NuevaClave2026', $unitUser->fresh()->password));
    }

    public function test_institution_user_can_update_unit_status(): void
    {
        $user = User::query()->create([
            'name' => 'Institucion Status',
            'username' => 'institucion.status',
            'email' => 'institucion.status@test.local',
            'role' => 'institution',
            'module' => 'institution',
            'status' => 'active',
        ]);

        $institution = Institution::query()->create([
            'owner_user_id' => $user->id,
            'name' => 'Institucion Status',
            'status' => 'active',
        ]);

        $unit = MedicalUnit::query()->create([
            'institution_id' => $institution->id,
            'name' => 'Unidad Status',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->patch(route('institution.units.status', $unit), [
                'status' => 'maintenance',
                'notes' => 'Revision programada',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('medical_units', [
            'id' => $unit->id,
            'status' => 'maintenance',
        ]);

        $this->assertSame(
            'Revision programada',
            $unit->fresh()->metadata['last_status_note'] ?? null,
        );
    }
}
