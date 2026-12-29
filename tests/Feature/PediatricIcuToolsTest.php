<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\PediatricIcuAccess;
use App\Models\PediatricPaymentReport;
use App\Models\PediatricStatement;
use App\Models\ProviderRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PediatricIcuToolsTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, ?MedicalUnit $unit = null): User
    {
        $user = User::create([
            'name' => 'Cuenta '.$role, 'username' => fake()->unique()->userName(), 'role' => $role,
            'module' => 'operational', 'status' => 'active',
        ]);
        if ($unit) {
            PediatricIcuAccess::create(['medical_unit_id' => $unit->id, 'user_id' => $user->id, 'profile' => 'operator', 'active' => true]);
        }

        return $user;
    }

    private function order(MedicalUnit $unit, string $folio, ?int $amount = 12525): ProviderRequest
    {
        return ProviderRequest::create([
            'medical_unit_id' => $unit->id, 'external_id' => $folio, 'request_type' => 'npt', 'status' => 'delivered',
            'requested_at' => now(), 'required_at' => now()->addDay(),
            'payload' => [
                'source' => 'pediatric_icu', 'quotation' => $amount === null ? null : ['folio' => 'COT-'.$folio, 'total_cents' => $amount],
            ],
        ]);
    }

    public function test_reports_are_scoped_and_export_only_filtered_rows_as_safe_text(): void
    {
        $unit = MedicalUnit::create(['name' => 'Unidad A']);
        $other = MedicalUnit::create(['name' => 'Unidad B']);
        $this->order($unit, 'NPT-LOCAL')->interactions()->create(['type' => 'adjustment', 'status' => 'open', 'body' => '=2+3']);
        $this->order($unit, 'NPT-AUSENTE', null);
        $this->order($other, 'NPT-EXTERNA')->interactions()->create(['type' => 'adjustment', 'status' => 'open', 'body' => 'Registro externo']);
        $this->order($unit, 'NPT-OTRA')->update(['payload' => ['source' => 'doctor']]);
        $this->order($unit, 'OTRO-SERVICIO')->update(['request_type' => 'lab']);
        $this->order($unit, 'NPT-ANTERIOR')->update(['requested_at' => now()->subDays(7)]);
        $params = ['unit' => $unit->id, 'from' => today()->toDateString()];

        $this->actingAs($this->account('operational', $unit));
        $this->get(route('pediatric-icu.tools', $params))->assertOk()->assertSee('NPT-LOCAL')
            ->assertViewHas('counts', ['reports' => 3, 'statements' => 0, 'invoices' => 0])
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 2)
            ->assertSee('Sin cotizar')->assertDontSee('NPT-ANTERIOR')->assertDontSee('NPT-EXTERNA')->assertDontSee('NPT-OTRA');
        $this->get(route('pediatric-icu.tools', ['unit' => $other->id, 'export' => 1]))->assertForbidden();

        $csv = $this->get(route('pediatric-icu.tools', $params + ['tab' => 'adjustments', 'export' => 1]))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString("'=2+3", $csv);
        $this->assertStringNotContainsString('Registro externo', $csv);
    }

    public function test_missing_prices_unconfirmed_amounts_and_cross_hospital_mixtures_cannot_be_billed(): void
    {
        $unit = MedicalUnit::create(['name' => 'Unidad']);
        $other = MedicalUnit::create(['name' => 'Otra']);
        $unquoted = $this->order($unit, 'NPT-A', null);
        $free = $this->order($unit, 'NPT-B', 0);
        $external = $this->order($other, 'NPT-C');
        $url = route('pediatric-icu.tools.submit', ['unit' => $unit->id]);

        $this->actingAs($this->account('operational', $unit))->post($url, ['orders' => [$free->id => 0]])->assertForbidden();
        $this->actingAs($this->account('superadmin'));
        $this->post($url, ['orders' => [$external->id => 12525]])->assertNotFound();
        $this->post($url, ['orders' => [$unquoted->id => 0]])->assertSessionHasErrors('orders');
        $this->post($url, ['orders' => [$free->id => 100]])->assertSessionHasErrors('orders');
        $this->assertDatabaseCount('pediatric_statements', 0);
        $this->post($url, ['orders' => [$free->id => 0]])->assertSessionHasNoErrors();
        $this->assertSame(0, PediatricStatement::sole()->total_cents);
        $this->post($url, ['orders' => [$free->id => 0]])->assertSessionHasErrors('orders');
        $this->assertDatabaseCount('pediatric_statements', 1);
    }

    public function test_review_invoice_and_payment_keep_audit_history_and_only_validation_changes_the_balance(): void
    {
        Storage::fake('local');
        $unit = MedicalUnit::create(['name' => 'Unidad']);
        $other = MedicalUnit::create(['name' => 'Otra']);
        $manager = $this->account('superadmin');
        $operator = $this->account('operational', $unit);
        $order = $this->order($unit, 'NPT-1');
        $second = $this->order($unit, 'NPT-2', 100);
        $this->actingAs($manager)->post(route('pediatric-icu.tools.submit', ['unit' => $unit->id]), [
            'orders' => [$order->id => 12525, $second->id => 100],
        ])->assertSessionHasNoErrors();

        $statement = PediatricStatement::sole();
        $this->assertSame(12625, $statement->total_cents);
        $params = ['unit' => $unit->id, 'statement' => $statement->id];
        $review = route('pediatric-icu.tools.review', $params);
        $this->actingAs($operator)->get(route('pediatric-icu.tools', ['unit' => $unit->id, 'tab' => 'statements']))
            ->assertOk()->assertSee('COT-NPT-1')->assertSee('126.25')->assertSee('Aceptar conciliación')
            ->assertViewHas('counts', ['reports' => 2, 'statements' => 1, 'invoices' => 0])
            ->assertSee('js/pediatric-table-filters.js')->assertSee('css/pediatric-table-filters.css')
            ->assertSee('Seleccionar todo')->assertSee('Buscar (Todos)')
            ->assertSeeInOrder(['Folio', 'Fecha de envío', 'Solicitudes', 'Total MXN', 'Estado', 'Factura', 'Detalle'])
            ->assertSee('data-drsam-table-filter-value="C-'.$statement->id.'"', false);
        $this->post($review, ['version' => 1, 'action' => 'changes', 'note' => 'Revisar referencias'])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post($review, [
            'version' => 2, 'action' => 'review', 'note' => 'Se retira una entrega', 'exclude' => [$second->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame(12525, $statement->fresh()->total_cents);
        $this->assertDatabaseMissing('pediatric_statement_items', ['provider_request_id' => $second->id]);
        $this->actingAs($operator)->post($review, ['version' => 1, 'action' => 'accepted'])->assertSessionHasErrors('version');
        $this->post($review, ['version' => 3, 'action' => 'accepted'])->assertSessionHasNoErrors();
        $this->post(route('pediatric-icu.tools.invoice', $params))->assertForbidden();
        $this->actingAs($manager)->post(route('pediatric-icu.tools.invoice', $params), [
            'invoice_number' => 'F-21', 'invoice_date' => today()->toDateString(), 'due_date' => today()->addDay()->toDateString(),
            'document' => UploadedFile::fake()->create('factura.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertCount(5, $statement->fresh()->history);
        $this->get(route('pediatric-icu.tools.document', ['unit' => $other->id] + $params))->assertNotFound();
        $this->get(route('pediatric-icu.tools', ['unit' => $other->id]))
            ->assertOk()->assertViewHas('counts', ['reports' => 0, 'statements' => 0, 'invoices' => 0]);
        $this->actingAs($operator)->get(route('pediatric-icu.tools.document', $params))->assertDownload();
        $this->get(route('pediatric-icu.tools', ['unit' => $unit->id, 'tab' => 'invoices']))->assertOk()->assertSee('F-21')
            ->assertViewHas('counts', ['reports' => 2, 'statements' => 1, 'invoices' => 1]);
        $report = route('pediatric-icu.tools.report', $params);
        $payment = ['reference' => 'REF-12', 'amount' => '100.15', 'payment_date' => today()->toDateString()];
        $this->post($report, $payment)->assertSessionHasNoErrors();
        $this->post($report, ['reference' => 'REF-13'] + $payment)->assertSessionHasErrors('amount');
        $this->assertSame(12525, $statement->fresh()->balance());
        $reviewPayment = route('pediatric-icu.tools.validate', $params + ['payment' => PediatricPaymentReport::sole()->id]);
        $this->post($reviewPayment, ['status' => 'approved'])->assertForbidden();
        $this->actingAs($manager)->get(route('pediatric-icu.tools', ['unit' => $unit->id, 'tab' => 'payments']))
            ->assertOk()->assertSee('REF-12')->assertSee('Validar reporte');
        $this->post($reviewPayment, ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->post($reviewPayment, ['status' => 'approved'])->assertSessionHasErrors('payment');
        $this->assertSame(2510, $statement->fresh()->balance());
        $this->assertDatabaseHas('audit_logs', ['event' => 'pediatric_icu.payment.approved']);
    }
}
