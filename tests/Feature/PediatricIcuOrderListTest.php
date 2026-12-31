<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\ProviderRequest;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PediatricIcuOrderListTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = [
        'Tipo', 'ID solicitud', 'No. solicitud', 'Institución', 'Hospital', 'Paciente',
        'Fecha y hora de solicitud', 'Fecha y hora programada de entrega', 'Lote',
        'Ver', 'Mensajes', 'Validación / envío', 'Ajustes', 'Estado de proceso',
    ];

    private const TABLE = '//table[contains(concat(" ",normalize-space(@class)," "), " icu-orders ")]';

    private MedicalUnit $hospital;

    protected function setUp(): void
    {
        parent::setUp();
        $network = Institution::create(['name' => 'Red Pediátrica Horizonte']);
        $this->hospital = MedicalUnit::create(['institution_id' => $network->id, 'name' => 'Hospital Infantil del Lago']);
        $user = User::create(['name' => 'Adriana Ramos', 'username' => 'uci.listado', 'role' => 'operational', 'status' => 'active']);
        PediatricIcuAccess::create(['user_id' => $user->id, 'medical_unit_id' => $this->hospital->id, 'profile' => 'operator', 'active' => true]);
        $this->actingAs($user);
    }

    public function test_empty_hospital_keeps_all_fourteen_headers_and_one_full_width_empty_state(): void
    {
        $xpath = $this->table(0);
        $this->assertSame(1, $xpath->query(self::TABLE.'/tbody/tr/td[@colspan="14"]')->length);
        $this->assertSame(0, $xpath->query(self::TABLE.'/tbody/tr/td/a')->length);
    }

    public function test_live_board_reflects_new_status_with_existing_filters_and_without_contacting_mezclaspro(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $order = $this->order($this->hospital, 'NPT-LIVE', 'Paciente QA', '09:10', '16:30');
        $other = MedicalUnit::create(['name' => 'Otro hospital QA']);
        $this->order($other, 'NPT-HIDDEN', 'Otro paciente QA', '09:10', '16:30');
        $params = ['unit' => $this->hospital->id, 'q' => 'NPT-LIVE'];
        $url = route('pediatric-icu.board-status', $params);
        $this->get(route('pediatric-icu.dashboard', $params))->assertOk()->assertSee('data-icu-live-board', false);
        $this->getJson($url)->assertOk()->assertJsonPath('counts.pending', 1)->assertJsonPath('total', 1);
        $order->update(['status' => 'accepted']);
        $live = $this->getJson($url)->assertOk()->assertJsonPath('total', 1);
        $this->assertStringContainsString('Aprobada', $live->json('rows'));
        $this->assertStringNotContainsString('NPT-HIDDEN', $live->json('rows'));
        $this->getJson(route('pediatric-icu.board-status', ['unit' => $other->id]))->assertForbidden();
        $order->update(['status' => 'preparing']);
        $this->getJson(route('pediatric-icu.board-status', $params + ['state' => 'pending']))
            ->assertOk()->assertJsonPath('counts.preparing', 1)->assertJsonPath('total', 0);
        Http::assertNothingSent();
    }

    public function test_module_opens_on_nitric_oxide_and_keeps_the_selected_service_in_the_order_panel(): void
    {
        $home = $this->get(route('pediatric-icu.dashboard'))->assertOk()
            ->assertViewHas('service', 'nitric')
            ->assertSeeInOrder(['Operación', 'Nutrición parenteral', 'Óxido nítrico', 'Biomédica', 'Laboratorio',
                'Operación hospitalaria', 'Nueva solicitud', 'Pendientes', 'En preparación', 'Entregadas',
                'Solicitudes', 'Aprobaciones', 'Ajustes', 'Seguimiento', 'Entregas', 'Historial',
                'Entrega desde', 'Hasta', 'Buscar solicitud', 'Filtrar', 'Excel', 'Exportar CSV', 'ID solicitud']);
        $menu = '//nav[@aria-label="Servicios de UCI Pediátrica"]/a';
        $xpath = $this->xpath($home->getContent());
        $this->assertCount(4, $xpath->query($menu));
        $this->assertSame('Óxido nítrico', $xpath->evaluate("normalize-space({$menu}[@aria-current])"));
        $lab = $this->get($xpath->evaluate("string({$menu}[4]/@href)"))->assertOk()->assertViewHas('service', 'lab');
        $params = ['unit' => $this->hospital->id, 'service' => 'lab'];
        $lab->assertSee(route('pediatric-icu.service.create', $params + ['local_draft' => 1]))
            ->assertSee(route('pediatric-icu.dashboard', $params + ['state' => 'history']))
            ->assertSee(route('pediatric-icu.export', $params + ['format' => 'xlsx']));
        $this->get(route('pediatric-icu.dashboard', ['service' => 'invalid']))->assertNotFound();
    }

    public function test_operation_submenu_opens_the_corresponding_orders_and_marks_one_active_link(): void
    {
        $this->order($this->hospital, 'SIN-FIRMA', 'Ana', '08:00', '15:00');
        $this->order($this->hospital, 'UNA-FIRMA', 'Luis', '08:05', '15:00')
            ->update(['payload' => ['source' => 'pediatric_icu', 'authorizations' => ['nursing' => 'approved', 'pharmacy' => 'pending']]]);
        $this->order($this->hospital, 'AUTORIZADA', 'Sofía', '08:10', '15:00')
            ->update(['payload' => ['source' => 'pediatric_icu', 'authorizations' => ['operational' => 'approved', 'pharmacy' => 'approved']]]);
        $this->order($this->hospital, 'RETENIDA', 'Mario', '08:15', '15:00')
            ->update(['payload' => ['source' => 'pediatric_icu', 'adjustment_hold' => true]]);
        $this->order($this->hospital, 'PROPUESTA', 'Sara', '08:20', '15:00')
            ->interactions()->create(['type' => 'adjustment', 'status' => 'open', 'body' => 'Revisar']);
        foreach (['preparing', 'in_route', 'delivered', 'cancelled'] as $status) {
            $this->order($this->hospital, $status, 'Paciente', '09:00', '16:00')->update(['status' => $status]);
        }

        $xpath = $this->table(9);
        $this->assertSame('Operación', $xpath->evaluate('normalize-space(//nav[@aria-label="UCI Pediátrica"]/a[@aria-current])'));
        $menu = '//nav[@aria-label="Operación"]/a';
        $active = $menu.'[@aria-current="page"]';
        $this->assertSame('Solicitudes', $xpath->evaluate("normalize-space($active)"));
        $links = $xpath->query($menu);
        $this->assertSame(['Solicitudes', 'Aprobaciones', 'Ajustes', 'Seguimiento', 'Entregas', 'Historial'],
            array_map(fn ($link) => trim($link->textContent), iterator_to_array($links)));
        foreach ([
            1 => ['UNA-FIRMA', 'SIN-FIRMA'],
            2 => ['PROPUESTA', 'RETENIDA'],
            3 => ['in_route', 'preparing', 'AUTORIZADA'],
            4 => ['delivered'],
            5 => ['cancelled', 'delivered'],
        ] as $index => $expected) {
            $link = $links->item($index);
            $response = $this->get($link->getAttribute('href'))->assertOk();
            $this->assertSame($expected, $response->viewData('orders')->pluck('external_id')->all());
            $page = $this->xpath($response->getContent());
            $this->assertCount(1, $page->query($active));
            $this->assertSame(trim($link->textContent), $page->evaluate("normalize-space($active)"));
        }
    }

    public function test_order_navigation_preserves_filters_and_resets_pagination_when_changing_tabs(): void
    {
        $order = $this->order($this->hospital, 'NPT-0021', 'Alicia', '08:00', '16:00');
        $filters = ['unit' => $this->hospital->id, 'q' => 'NPT', 'from' => today()->toDateString(), 'patient' => $order->patient_id];
        $approvals = ['unit' => $this->hospital->id, 'state' => 'approvals'] + $filters;
        $url = route('pediatric-icu.dashboard', $approvals);
        $this->get(route('pediatric-icu.dashboard', $filters + ['page' => 2]))->assertOk()->assertSee($url);

        $detail = route('pediatric-icu.show', ['order' => $order->id] + $approvals);
        $this->get($url)->assertOk()->assertSee($detail)->assertSee(route('pediatric-icu.export', $approvals));
        $this->get($detail)->assertOk()->assertSee('href="'.e($url).'" class="ghost">Volver a solicitudes', false);
    }

    public function test_the_board_lists_only_the_selected_hospitals_icu_orders_newest_first_with_row_actions(): void
    {
        $other = MedicalUnit::create(['name' => 'Hospital Infantil del Centro']);
        // The most recent order was submitted later but has an earlier scheduled delivery.
        $this->order($this->hospital, 'NPT-0017', 'Emiliano Cruz', '09:10', '16:30');
        $newest = $this->order($this->hospital, 'NPT-0018', 'Camila Torres', '10:35', '15:20');
        $newest->mixtureIntegration()->create(['local_external_id' => (string) Str::uuid(), 'cbta_request_id' => '000214']);
        $newest->interactions()->create(['type' => 'message', 'body' => '¿Pueden confirmar el horario de entrega?']);
        $this->order($other, 'NPT-0019', 'Sofía Romero', '11:45', '17:10');
        $this->order($this->hospital, 'NPT-0020', 'Martín Rojas', '12:05', '17:30')
            ->update(['payload' => ['source' => 'doctor']]);

        $xpath = $this->table(2);
        $rows = $xpath->query(self::TABLE.'/tbody/tr');
        $this->assertCount(2, $rows);
        $cells = $xpath->query('./td', $rows->item(0));
        $this->assertCount(14, $cells);
        $this->assertSame([
            'NPT pediátrica', '000214', 'NPT-0018', 'Red Pediátrica Horizonte', 'Hospital Infantil del Lago', 'Camila Torres',
            today()->format('d/m/Y').' 10:35', today()->format('d/m/Y').' 15:20', 'LT-0018',
        ], array_map(fn ($cell) => trim($cell->textContent), array_slice(iterator_to_array($cells), 0, 9)));
        $this->assertSame('NPT-0017', $xpath->evaluate('normalize-space(./td[3])', $rows->item(1)));
        $this->assertSame('Emiliano Cruz', $xpath->evaluate('normalize-space(./td[6])', $rows->item(1)));
        $link = route('pediatric-icu.show', ['unit' => $this->hospital->id, 'order' => $newest->id]);
        $this->assertSame($link, $xpath->evaluate('string(./td[10]//a/@href)', $rows->item(0)));
        $this->assertSame($link.'#mensajes', $xpath->evaluate('string(./td[11]//a/@href)', $rows->item(0)));
        $this->assertSame('Pendiente', trim($cells->item(11)->textContent));
        $this->assertSame('Pendiente', trim($cells->item(13)->textContent));
        foreach (['NPT-0019', 'NPT-0020', 'Sofía Romero', 'Martín Rojas'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $xpath->evaluate('string('.self::TABLE.')'));
        }
        $this->get(route('pediatric-icu.dashboard', ['unit' => $other->id]))->assertForbidden();
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function table(int $expectedCount): DOMXPath
    {
        $response = $this->get(route('pediatric-icu.dashboard', ['unit' => $this->hospital->id]))
            ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === $expectedCount);
        $xpath = $this->xpath($response->getContent());
        $this->assertCount(1, $xpath->query(self::TABLE.'[@aria-label="Solicitudes de nutrición parenteral" and @data-drsam-table-filter-empty]'));
        $headers = $xpath->query(self::TABLE.'/thead/tr/th');
        $this->assertSame(self::HEADERS, array_map(fn ($th) => $xpath->evaluate('normalize-space(.)', $th), iterator_to_array($headers)));
        foreach ($headers as $header) {
            $this->assertSame('col', $header->getAttribute('scope'));
            $this->assertFalse($header->hasAttribute('data-drsam-table-filter-skip-column'));
        }

        return $xpath;
    }

    private function order(MedicalUnit $unit, string $folio, string $name, string $requested, string $delivery): ProviderRequest
    {
        $patient = Patient::create([
            'full_name' => $name, 'birth_date' => today()->subMonths(8), 'platform_number' => 'PAC-'.$folio,
            'metadata' => ['medical_unit_id' => $unit->id],
        ]);

        return ProviderRequest::create([
            'medical_unit_id' => $unit->id, 'patient_id' => $patient->id, 'request_type' => 'npt', 'external_id' => $folio,
            'requested_at' => today()->setTimeFromTimeString($requested), 'required_at' => today()->setTimeFromTimeString($delivery),
            'status' => 'requested', 'payload' => ['source' => 'pediatric_icu', 'lot' => 'LT-'.substr($folio, -4)],
        ]);
    }
}
