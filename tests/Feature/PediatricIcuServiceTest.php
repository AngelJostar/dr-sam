<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Models\PediatricIcuAccess;
use App\Models\PediatricNutritionDraft;
use App\Models\ProviderRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PediatricIcuServiceTest extends TestCase
{
    use RefreshDatabase;

    private MedicalUnit $unit;
    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->unit = MedicalUnit::create(['name' => 'Hospital del Sur']);
        $patient = Patient::create([
            'full_name' => 'Paciente de prueba', 'birth_date' => today()->subMonths(6),
            'metadata' => ['medical_unit_id' => $this->unit->id],
        ]);
        $this->data = ['patient_id' => $patient->id, 'reason' => 'Solicitud de prueba', 'delivery_at' => now()->addDay()->format('Y-m-d\TH:i')];
    }

    private function account(string $name, string $profile = 'operator'): User
    {
        $user = User::create(['name' => $name, 'username' => $name, 'role' => 'operational', 'status' => 'active']);
        PediatricIcuAccess::create(['user_id' => $user->id, 'medical_unit_id' => $this->unit->id, 'profile' => $profile, 'active' => true]);

        return $user;
    }

    public function test_private_service_draft_resumes_only_for_its_owner_and_creates_a_local_order(): void
    {
        $owner = $this->account('owner');
        $params = ['unit' => $this->unit->id, 'service' => 'nitric'];
        $store = route('pediatric-icu.service.store', $params);
        $this->actingAs($owner)->post($store, $this->data + ['save_draft' => 1])
            ->assertSessionHasNoErrors()->assertRedirect(route('pediatric-icu.dashboard', $params));
        $this->assertDatabaseCount('provider_requests', 0);
        $draft = PediatricNutritionDraft::sole();
        $this->assertSame('nitric', $draft->mode);
        $resume = $params + ['draft' => $draft->id];
        $create = route('pediatric-icu.service.create', $resume);
        $this->get(route('pediatric-icu.dashboard', $params))->assertOk()->assertViewHas('drafts', fn ($drafts) => $drafts->sole()->is($draft));
        $this->get(route('pediatric-icu.dashboard', ['unit' => $this->unit->id]))->assertOk()->assertViewHas('drafts', fn ($drafts) => $drafts->isEmpty());
        $this->get(route('pediatric-icu.create', ['unit' => $this->unit->id, 'draft' => $draft->id]))->assertNotFound();
        $this->get(route('pediatric-icu.service.create', ['service' => 'lab'] + $resume))->assertNotFound();
        $this->actingAs($this->account('other'))->get($create)->assertNotFound();
        $this->get(route('pediatric-icu.dashboard', $params))->assertOk()->assertViewHas('drafts', fn ($drafts) => $drafts->isEmpty());
        $this->actingAs($owner)->get($create)->assertOk()->assertSee('Óxido nítrico')->assertSee($this->data['reason']);
        $response = $this->post($store, $this->data + ['draft' => $draft->id, 'version' => $draft->version])->assertSessionHasNoErrors();

        $order = ProviderRequest::sole();
        $detail = route('pediatric-icu.service.show', $params + ['order' => $order->id]);
        $response->assertRedirect($detail);
        $this->assertSame('nitric', $order->request_type);
        $this->assertSame('requested', $order->status);
        $this->assertSame('pediatric_icu', $order->payload['source']);
        $this->assertSame($this->data['delivery_at'], $order->required_at->format('Y-m-d\TH:i'));
        $this->assertNull($order->mixtureIntegration);
        $this->assertNotNull($draft->fresh()->submitted_at);
        $this->get($create)->assertNotFound();
        $this->get($detail)->assertOk()->assertSee($this->data['reason']);
        $this->get(route('pediatric-icu.show', ['unit' => $this->unit->id, 'order' => $order->id]))->assertNotFound();
    }

    public function test_readers_see_and_export_only_the_selected_service_and_hospital(): void
    {
        $other = MedicalUnit::create(['name' => 'Hospital del Norte']);
        $this->actingAs($this->account('reader', 'read'));
        $data = [
            'medical_unit_id' => $this->unit->id, 'request_type' => 'biomed', 'status' => 'requested',
            'payload' => ['source' => 'pediatric_icu'],
        ];
        $order = ProviderRequest::create(['external_id' => 'BIOMED-01'] + $data);
        ProviderRequest::create(['external_id' => 'NPT-02', 'request_type' => 'npt'] + $data);
        ProviderRequest::create(['external_id' => 'LAB-03', 'request_type' => 'lab'] + $data);
        ProviderRequest::create(['external_id' => 'OTRO-04', 'medical_unit_id' => $other->id] + $data);
        ProviderRequest::create(['external_id' => 'EXTERNA-05', 'payload' => ['source' => 'doctor']] + $data);
        $params = ['unit' => $this->unit->id, 'service' => 'biomed'];
        $this->get(route('pediatric-icu.dashboard', $params))->assertOk()->assertDontSee('Nueva solicitud')
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('external_id')->all() === ['BIOMED-01']);
        $csv = $this->get(route('pediatric-icu.export', $params))->assertOk()->streamedContent();
        $this->assertStringContainsString('BIOMED-01', $csv);
        $this->assertStringContainsString('Biomédica', $csv);
        foreach (['NPT-02', 'LAB-03', 'OTRO-04', 'EXTERNA-05'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $csv);
        }
        $this->get(route('pediatric-icu.service.show', $params + ['order' => $order->id]))->assertOk();
        $this->get(route('pediatric-icu.service.show', ['service' => 'lab', 'order' => $order->id] + $params))->assertNotFound();
        $this->get(route('pediatric-icu.export', ['unit' => $other->id] + $params))->assertForbidden();
        $this->get(route('pediatric-icu.service.create', $params))->assertForbidden();
        $this->post(route('pediatric-icu.service.store', $params), $this->data)->assertForbidden();
    }
}
