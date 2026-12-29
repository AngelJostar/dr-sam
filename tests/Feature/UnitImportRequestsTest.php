<?php

namespace Tests\Feature;

use App\Models\ContractedService;
use App\Models\MedicalUnit;
use App\Models\ProviderRequest;
use App\Models\Service;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitImportRequestsTest extends TestCase
{
    use RefreshDatabase;

    private MedicalUnit $unit;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::query()->create([
            'name' => 'Unidad de prueba', 'username' => 'imports.unit', 'role' => 'unit', 'status' => 'active',
        ]);
        $this->actingAs($user);
        $this->unit = MedicalUnit::query()->create(['name' => 'Hospital de prueba', 'unit_username' => $user->username]);
        $this->service = Service::query()->create([
            'external_id' => 'medicamentos-importacion', 'name' => 'Importación de medicamentos', 'category' => 'Farmacéuticos',
        ]);
        ContractedService::query()->create([
            'medical_unit_id' => $this->unit->id, 'service_id' => $this->service->id, 'status' => 'active',
        ]);
    }

    private function dashboard(): DOMXPath
    {
        $response = $this->get(route('unit.dashboard', ['section' => 'services']))->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());

        return new DOMXPath($document);
    }

    public function test_empty_import_board_keeps_the_filters_and_zero_counts(): void
    {
        $page = $this->dashboard();
        $this->assertCount(5, $page->query('//*[@data-import-count and normalize-space(.)="0"]'));
        $this->assertCount(1, $page->query('//*[@data-import-empty and not(@hidden)]'));
        $this->assertCount(1, $page->query('//*[@data-import-filters]'));
        $this->assertCount(0, $page->query('//*[@data-import-row]'));
        $table = '//*[@data-import-table and @data-drsam-table-filter-empty and not(ancestor-or-self::*[@data-drsam-table-filter-skip])]';
        $this->assertCount(7, $page->query($table.'//th[@data-drsam-table-filter-label and not(@data-drsam-table-filter-skip-column)]/button[@data-import-sort]'));
        $this->assertCount(1, $page->query($table.'//th[@data-drsam-table-filter-skip-column and .="Detalle"]'));
    }

    public function test_tabs_and_rows_group_only_imports_for_the_signed_in_unit(): void
    {
        $groups = [
            'pending' => ['documentation', 'requested'],
            'processing' => ['cofepris', 'transit', 'customs', 'in_route', 'preparing'],
            'completed' => ['delivered', 'completed'],
            'history' => ['rejected', 'cancelled'],
        ];
        $all = array_merge(...array_values($groups));
        foreach ($all as $status) {
            ProviderRequest::query()->create([
                'medical_unit_id' => $this->unit->id,
                'external_id' => 'IMP-'.$status,
                'request_type' => match ($status) {
                    'requested' => 'medication_import',
                    'delivered' => 'medicamentos-importacion',
                    default => 'import',
                },
                'status' => $status,
            ]);
        }
        $otherUnit = MedicalUnit::query()->create(['name' => 'Otra unidad']);
        ProviderRequest::query()->create([
            'medical_unit_id' => $otherUnit->id, 'request_type' => 'import', 'status' => 'requested', 'external_id' => 'IMP-OTHER',
        ]);
        ProviderRequest::query()->create([
            'medical_unit_id' => $this->unit->id, 'request_type' => 'pharmacy', 'status' => 'requested', 'external_id' => 'PHARM-1',
        ]);

        $page = $this->dashboard();
        $this->assertCount(1, $page->query('//*[@data-import-requests]'));
        $this->assertStringNotContainsString('IMP-OTHER', $page->document->saveHTML());
        $this->assertStringNotContainsString('PHARM-1', $page->evaluate('string(//*[@data-import-requests])'));
        $rows = '//*[@data-import-table]//tr[@data-import-row]';
        $this->assertCount(count($all), $page->query($rows));
        $this->assertSame((string) count($all), $page->evaluate('normalize-space(//*[@data-import-tab="all"]//*[@data-import-count])'));
        foreach ($groups as $group => $statuses) {
            $counter = $page->evaluate('normalize-space(//*[@data-import-tab="'.$group.'"]//*[@data-import-count])');
            $this->assertSame((string) count($statuses), $counter, $group);
            foreach ($statuses as $status) {
                $this->assertCount(1, $page->query($rows.'[@data-group="'.$group.'" and contains(., "IMP-'.$status.'")]'), $status);
            }
        }
    }

    public function test_import_filters_sortable_table_and_detail_use_only_the_relevant_expedient_fields(): void
    {
        $request = ProviderRequest::query()->create([
            'medical_unit_id' => $this->unit->id,
            'external_id' => 'IMP-2026-000028',
            'request_type' => 'import',
            'status' => 'documentation',
            'requested_at' => '2026-10-12 18:40:00',
            'payload' => [
                'responsible_name' => 'Proveedor de prueba',
                'expedient' => ['priority' => 'Urgente', 'address' => 'DOMICILIO-PRIVADO'],
                'import_details' => ['patient_name' => 'Paciente de prueba'],
                'prescription_items' => [['medication_name' => 'Medicamento A'], ['medication_name' => 'Medicamento B']],
            ],
        ]);

        $page = $this->dashboard();
        foreach (['search', 'priority', 'responsible', 'from', 'to'] as $name) {
            $this->assertCount(1, $page->query('//*[@data-import-filters]//*[@name="'.$name.'"]'), $name);
        }
        $this->assertCount(7, $page->query('//*[@data-import-table]//th//button[@data-import-sort]'));
        $row = $page->query('//*[@data-import-table]//tr[@data-import-row]')->item(0);
        $this->assertNotNull($row);
        $this->assertSame('2026-10-12', $row->getAttribute('data-date'));
        $this->assertSame('Urgente', $row->getAttribute('data-priority'));
        $this->assertSame($request->external_id, $page->evaluate('string(./td[1]/@data-drsam-table-filter-value)', $row));
        foreach (['Paciente de prueba', 'Urgente', 'Proveedor de prueba', 'Documentación'] as $label) {
            $this->assertStringContainsString($label, $row->textContent);
        }
        $this->assertCount(1, $page->query('.//button[@data-import-open and contains(., "Ver")]', $row));
        $this->assertCount(1, $page->query('//dialog[@data-import-detail]'));
        $this->assertStringNotContainsString('DOMICILIO-PRIVADO', $page->document->saveHTML());

        $detail = $page->query('.//template', $row)->item(0);
        $this->assertNotNull($detail);
        $this->assertStringContainsString('Medicamento A', $detail->textContent);
        $this->assertStringContainsString('Medicamento B', $detail->textContent);
        $href = $page->evaluate('string(.//a[contains(@href, "request=")]/@href)', $detail);
        $this->assertSame(parse_url(route('operational.dashboard'), PHP_URL_PATH), parse_url($href, PHP_URL_PATH));
        parse_str(parse_url($href, PHP_URL_QUERY), $params);
        $this->assertEquals([
            'area' => 'inpatient-pharmacy', 'section' => 'pending', 'unit' => $this->unit->id,
            'service' => $this->service->id, 'request' => $request->id, 'search' => $request->external_id,
        ], $params);
    }
}
