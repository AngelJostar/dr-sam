<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\ProviderRequest;
use App\Models\User;
use App\Services\PediatricIcu\OrderSpreadsheet;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class PediatricIcuSpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_excel_uses_the_filtered_hospital_query_and_literal_text_even_for_identifiers_and_formulas(): void
    {
        $institution = Institution::create(['name' => 'Institución & Red']);
        $unit = MedicalUnit::create(['name' => 'Hospital <Norte>', 'institution_id' => $institution->id]);
        $other = MedicalUnit::create(['name' => 'Hospital Sur']);
        $user = User::create(['name' => 'Lectura', 'username' => 'pediatric-sheet', 'role' => 'operational', 'module' => 'operational', 'status' => 'active']);
        PediatricIcuAccess::create(['medical_unit_id' => $unit->id, 'user_id' => $user->id, 'profile' => 'read', 'active' => true]);
        $patient = Patient::create(['platform_number' => 'UCI-XLSX', 'full_name' => '=1+2', 'status' => 'active']);
        $data = [
            'medical_unit_id' => $unit->id, 'patient_id' => $patient->id, 'status' => 'delivered', 'request_type' => 'npt',
            'requested_at' => today()->setTime(8, 30), 'required_at' => today()->setTime(14, 15),
            'payload' => ['source' => 'pediatric_icu', 'lot' => '000043'],
        ];
        $order = ProviderRequest::create(['external_id' => '0001234567890123456789'] + $data);
        $order->mixtureIntegration()->create(['local_external_id' => (string) Str::uuid(), 'cbta_request_id' => '000017']);
        ProviderRequest::create(['external_id' => '000OTRA', 'medical_unit_id' => $other->id] + $data);
        ProviderRequest::create(['external_id' => '000FECHA', 'required_at' => today()->subDay()] + $data);
        ProviderRequest::create(['external_id' => '000ESTADO', 'status' => 'requested'] + $data);
        ProviderRequest::create(['external_id' => '000FUENTE', 'payload' => ['source' => 'doctor']] + $data);
        ProviderRequest::create(['external_id' => 'NO-COINCIDE'] + $data);

        $this->actingAs($user);
        $this->get(route('pediatric-icu.export', ['unit' => $other->id, 'format' => 'xlsx']))->assertForbidden();
        $response = $this->get(route('pediatric-icu.export', [
            'unit' => $unit->id, 'format' => 'xlsx', 'from' => today()->toDateString(),
            'to' => today()->toDateString(), 'state' => 'delivered', 'q' => '000',
        ]))->assertOk()->assertDownload('nutriciones-pediatricas-'.today()->format('Ymd').'.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $sheet = $this->worksheet($response->streamedContent());
        $rows = $sheet->getElementsByTagName('row');
        $this->assertCount(2, $rows);
        $this->assertSame(0, $sheet->getElementsByTagName('f')->length);
        $this->assertSame('A1:K2', $sheet->getElementsByTagName('autoFilter')->item(0)->getAttribute('ref'));
        $this->assertSame(OrderSpreadsheet::HEADERS, array_map(fn ($cell) => $cell->textContent, iterator_to_array($rows->item(0)->getElementsByTagName('c'))));
        $cells = [];
        foreach ($rows->item(1)->getElementsByTagName('c') as $cell) {
            $this->assertSame('inlineStr', $cell->getAttribute('t'));
            $cells[] = $cell->textContent;
        }
        $this->assertSame([
            'NPT pediátrica', '000017', '0001234567890123456789', 'Institución & Red', 'Hospital <Norte>', '=1+2',
            today()->format('d/m/Y').' 08:30', today()->format('d/m/Y').' 14:15', '000043', 'Pendiente', 'Entregada',
        ], $cells);
    }

    private function worksheet(string $contents): DOMDocument
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            file_put_contents($path, $contents);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
            try {
                foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'] as $part) {
                    $xml = $zip->getFromName($part);
                    $this->assertIsString($xml, $part);
                    $document = new DOMDocument();
                    $this->assertTrue($document->loadXML($xml, LIBXML_NONET), $part);
                }

                return $document;
            } finally {
                $zip->close();
            }
        } finally {
            unlink($path);
        }
    }
}
