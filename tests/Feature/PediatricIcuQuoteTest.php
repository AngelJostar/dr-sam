<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\PediatricIcuQuote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PediatricIcuQuoteTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, ?MedicalUnit $unit = null, string $profile = 'operator'): User
    {
        $user = User::create([
            'name' => 'Usuario '.$profile, 'username' => 'icu.'.$role.'.'.$profile,
            'role' => $role, 'status' => 'active',
        ]);
        if ($unit) {
            PediatricIcuAccess::create(['medical_unit_id' => $unit->id, 'user_id' => $user->id, 'profile' => $profile]);
        }

        return $user;
    }

    private function quote(MedicalUnit $unit, string $name = 'Paciente de prueba'): PediatricIcuQuote
    {
        $patient = Patient::create([
            'full_name' => $name, 'birth_date' => today()->subYears(3), 'status' => 'active',
            'metadata' => ['medical_unit_id' => $unit->id],
        ]);

        return PediatricIcuQuote::create([
            'patient_id' => $patient->id, 'medical_unit_id' => $unit->id, 'folio' => 'COT-'.$patient->id,
            'payload' => ['clinical_format' => ['products' => [['name' => 'Componente de prueba', 'quantity' => 1, 'unit' => 'ml']]]],
            'status' => 'pending',
        ]);
    }

    public function test_quotes_and_search_remain_scoped_to_the_selected_hospital(): void
    {
        $this->actingAs($this->account('superadmin'))->get(route('pediatric-icu.quotes'))->assertOk();
        $unit = MedicalUnit::create(['name' => 'Hospital norte']);
        $other = MedicalUnit::create(['name' => 'Hospital sur']);
        $first = $this->quote($unit, 'Paciente local');
        $this->quote($unit, 'Paciente secundario');
        $foreign = $this->quote($other, 'Paciente externo');

        $this->actingAs($this->account('operational', $unit, 'read'));
        $this->get(route('pediatric-icu.quotes', ['unit' => $unit->id, 'q' => 'local', 'status' => 'pending']))
            ->assertOk()->assertSee('Paciente local')->assertDontSee('Paciente secundario')->assertDontSee('Nueva cotización');
        $this->get(route('pediatric-icu.quotes', ['unit' => $unit->id]))->assertOk()->assertDontSee('Paciente externo');
        $this->get(route('pediatric-icu.quotes', ['unit' => $other->id]))->assertForbidden();
        $this->get(route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $foreign]))->assertNotFound();
        $params = ['unit' => $unit->id, 'quote' => $first];
        $this->get(route('pediatric-icu.quotes.show', $params))->assertOk()->assertSee('Componente de prueba')
            ->assertSee('Imprimir / Guardar PDF')->assertDontSee('Adjuntar documento')->assertDontSee('Rechazar');
        $this->patch(route('pediatric-icu.quotes.decide', $params), ['decision' => 'rejected', 'note' => 'Sin permiso'])->assertForbidden();
        $this->post(route('pediatric-icu.quotes.attach', $params))->assertForbidden();
    }

    public function test_quote_counts_follow_date_and_search_filters_before_status_and_pagination(): void
    {
        $this->freezeTime();
        $unit = MedicalUnit::create(['name' => 'Hospital norte']);
        $this->actingAs($this->account('operational', $unit, 'read'));
        $this->quote(MedicalUnit::create(['name' => 'Hospital sur']));
        $this->quote($unit, 'Paciente distinto');
        $this->quote($unit)->update(['created_at' => today()->subDay()]);
        $this->quote($unit)->update(['created_at' => today()->addDay()]);
        $this->quote($unit)->update(['status' => 'approved', 'created_at' => today()->endOfDay()]);
        for ($i = 0; $i < 26; $i++) {
            $this->quote($unit);
        }

        $params = ['unit' => $unit->id, 'q' => 'prueba', 'from' => today()->toDateString(), 'to' => today()->toDateString()];
        $this->get(route('pediatric-icu.quotes', $params + ['status' => 'pending', 'page' => 2]))
            ->assertOk()->assertViewHas('counts', ['pending' => 26, 'approved' => 1, 'rejected' => 0, 'converted' => 0])
            ->assertViewHas('quotes', fn ($rows) => $rows->total() === 26 && $rows->sole()->status === 'pending');
        $this->get(route('pediatric-icu.quotes', ['q' => 'sin coincidencias'] + $params))
            ->assertOk()->assertViewHas('counts', fn ($counts) => array_sum($counts) === 0)
            ->assertViewHas('quotes', fn ($rows) => $rows->total() === 0);
        $this->get(route('pediatric-icu.quotes', ['to' => today()->subDay()->toDateString()] + $params))
            ->assertSessionHasErrors('to');
    }

    public function test_only_superadmin_sets_the_price_and_operators_must_confirm_the_current_amount(): void
    {
        $unit = MedicalUnit::create(['name' => 'Hospital principal']);
        $quote = $this->quote($unit);
        $operator = $this->account('operational', $unit);
        $params = ['unit' => $unit->id, 'quote' => $quote];
        $price = route('pediatric-icu.quotes.price', $params);
        $decision = route('pediatric-icu.quotes.decide', $params);
        $approve = ['decision' => 'approved', 'expected_cents' => 12005];
        $this->actingAs($operator)->patch($price, ['amount' => '120.05'])->assertForbidden();
        $this->patch($decision, $approve)->assertSessionHasErrors('amount');

        $central = $this->account('superadmin');
        $this->actingAs($central)->patch($price, ['amount' => '120.055'])->assertSessionHasErrors('amount');
        $this->patch($price, ['amount' => '120.05'])->assertSessionHasNoErrors()->assertRedirect(route('pediatric-icu.quotes.show', $params));
        $this->assertSame(12005, $quote->fresh()->total_cents);
        $this->actingAs($operator)->get(route('pediatric-icu.quotes.show', $params))
            ->assertOk()->assertSee('$120.05 MXN')->assertDontSee('Editar importe')->assertSee('Autorizar cotización');
        $this->patch($decision, ['expected_cents' => 10000] + $approve)->assertSessionHasErrors('amount');
        $this->patch($decision, $approve)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pediatric_icu_quotes', ['id' => $quote->id, 'status' => 'approved', 'decided_by' => $operator->id]);
        $this->get(route('pediatric-icu.quotes.show', $params))->assertSee(route('pediatric-icu.create', $params));
        $this->patch($decision, ['decision' => 'rejected', 'note' => 'Cambio tardío'])->assertSessionHasErrors('quote');
        $this->actingAs($central)->patch($price, ['amount' => '1'])->assertSessionHasErrors('quote');
        $this->assertSame(12005, $quote->fresh()->total_cents);
    }

    public function test_rejection_requires_a_reason_and_does_not_generate_an_order(): void
    {
        $unit = MedicalUnit::create(['name' => 'Hospital principal']);
        $params = ['unit' => $unit->id, 'quote' => $this->quote($unit)];
        $decision = route('pediatric-icu.quotes.decide', $params);
        $this->actingAs($this->account('operational', $unit))->patch($decision, ['decision' => 'rejected'])
            ->assertSessionHasErrors('note');
        $this->patch($decision, ['decision' => 'rejected', 'note' => 'Revisar documentación'])->assertSessionHasNoErrors();
        $this->get(route('pediatric-icu.quotes.show', $params))->assertOk()->assertSee('Rechazada')
            ->assertSee('Revisar documentación')->assertDontSee('Crear solicitud');
        $this->assertDatabaseCount('provider_requests', 0);
    }

    public function test_private_document_requires_permission_on_the_hospital_and_cannot_be_overwritten(): void
    {
        Storage::fake('local');
        $unit = MedicalUnit::create(['name' => 'Hospital asignado']);
        $other = MedicalUnit::create(['name' => 'Hospital externo']);
        $quote = $this->quote($unit);
        $params = ['unit' => $unit->id, 'quote' => $quote];
        $upload = route('pediatric-icu.quotes.attach', $params);
        $download = route('pediatric-icu.quotes.download', $params);
        $this->actingAs($this->account('operational', $unit))->get($download)->assertNotFound();
        $this->post($upload, ['attachment' => UploadedFile::fake()->create('archivo.txt', 10, 'text/plain')])
            ->assertSessionHasErrors('attachment');
        $this->post($upload, ['attachment' => UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $path = $quote->fresh()->attachment_path;
        Storage::disk('local')->assertExists($path);
        $this->get(route('pediatric-icu.quotes.show', $params))->assertDontSee($path)->assertSee('Descargar adjunto');
        $this->post($upload, ['attachment' => UploadedFile::fake()->create('otro.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('attachment');
        $this->assertSame($path, $quote->fresh()->attachment_path);
        $this->get($download)->assertDownload($quote->folio.'.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->account('operational', $other, 'read'))->get($download)->assertForbidden();
        $this->get(route('pediatric-icu.quotes.download', ['unit' => $other->id, 'quote' => $quote]))->assertNotFound();
    }
}
