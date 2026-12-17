<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\PediatricAgentRun;
use App\Models\PediatricIcuAccess;
use App\Models\ProviderRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PediatricIcuAgentsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create(['name' => 'Usuario '.$role, 'role' => $role, 'status' => 'active', 'username' => fake()->unique()->userName()]);
    }

    private function order(MedicalUnit $unit, string $folio, string $source = 'pediatric_icu'): ProviderRequest
    {
        return ProviderRequest::create([
            'medical_unit_id' => $unit->id, 'external_id' => $folio, 'request_type' => 'npt',
            'requested_at' => now(), 'required_at' => now()->addDay(), 'status' => 'requested',
            'payload' => [
                'source' => $source,
                'authorizations' => ['nursing' => 'approved', 'pharmacy' => 'pending'],
                'clinical_format' => ['registration' => 'REGISTRO-PRIVADO', 'products' => [['name' => 'Componente', 'unit' => 'ml', 'quantity' => 1]]],
            ],
        ]);
    }

    private function period(MedicalUnit $unit, string $agent = 'validations'): array
    {
        return ['unit' => $unit->id, 'agent' => $agent, 'from' => today()->toDateString(), 'to' => today()->toDateString()];
    }

    public function test_manual_review_is_local_read_only_for_orders_and_scoped_to_the_selected_hospital(): void
    {
        Http::fake();
        $one = MedicalUnit::create(['name' => 'Hospital Norte']);
        $two = MedicalUnit::create(['name' => 'Hospital Sur']);
        $target = $this->order($one, 'UCI-NORTE');
        $this->order($two, 'UCI-SUR');
        $this->order($one, 'OTRO-MODULO', 'other');
        $this->order($one, 'FUERA-DEL-PERIODO')->update(['requested_at' => today()->subDay()]);
        $this->actingAs($this->user('superadmin'))->post(route('pediatric-icu.agents.run'), $this->period($one))
            ->assertRedirect()->assertSessionHasNoErrors();
        $run = PediatricAgentRun::sole();
        $this->assertSame(1, $run->orders_count);
        $this->assertEquals([['order_id' => $target->id, 'issues' => ['pharmacy']]], $run->findings);
        $this->assertEquals($target->payload, $target->fresh()->payload);
        $this->assertSame('requested', $target->fresh()->status);
        $this->get(route('pediatric-icu.agents', ['unit' => $one->id, 'run' => $run->id]))
            ->assertOk()->assertSee('UCI-NORTE')->assertSee('Autorización de farmacia pendiente')
            ->assertDontSee('REGISTRO-PRIVADO')->assertDontSee('UCI-SUR')->assertDontSee('OTRO-MODULO');
        $this->get(route('pediatric-icu.agents', ['unit' => $two->id, 'run' => $run->id]))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['event' => 'pediatric_icu.agent.run']);
        Http::assertNothingSent();
    }

    public function test_hospital_grants_control_access_to_runs_and_configuration(): void
    {
        $one = MedicalUnit::create(['name' => 'Hospital Norte']);
        $two = MedicalUnit::create(['name' => 'Hospital Sur']);
        $user = $this->user('operational');
        $grant = PediatricIcuAccess::create(['user_id' => $user->id, 'medical_unit_id' => $one->id, 'profile' => 'read']);
        $url = route('pediatric-icu.agents', ['unit' => $one->id]);
        $run = route('pediatric-icu.agents.run');
        $this->actingAs($user)->get($url)->assertOk()->assertDontSee('Ejecutar revisión')->assertDontSee('Configurar reglas');
        $this->get(route('pediatric-icu.agents', ['unit' => $two->id]))->assertForbidden();
        $this->post($run, $this->period($one))->assertForbidden();
        $grant->update(['profile' => 'operator']);
        $this->post($run, $this->period($two))->assertForbidden();
        $this->post(route('pediatric-icu.agents.configure'), $this->period($one))->assertForbidden();
        $this->post($run, $this->period($one, 'other'))->assertSessionHasErrors('agent');
        $this->post($run, $this->period($one))->assertRedirect()->assertSessionHasNoErrors();
        $grant->update(['active' => false]);
        $this->get($url)->assertForbidden();
    }

    public function test_local_rules_are_versioned_and_findings_cover_open_adjustments_and_delivery_dates(): void
    {
        $unit = MedicalUnit::create(['name' => 'Hospital Norte', 'metadata' => ['other' => 'intact']]);
        $order = $this->order($unit, 'NORTE');
        $order->interactions()->create(['type' => 'adjustment', 'status' => 'open', 'body' => 'Detalle privado']);
        $order->update(['required_at' => now()->subDay()]);
        $settings = ['unit' => $unit->id, 'agent' => 'quality', 'version' => 1, 'checks' => ['adjustment']];
        $url = route('pediatric-icu.agents.configure');
        $this->actingAs($this->user('superadmin'))->post($url, ['checks' => ['pharmacy']] + $settings)
            ->assertSessionHasErrors('checks.0');
        $this->post($url, $settings)->assertSessionHasNoErrors();
        $this->assertSame('intact', $unit->fresh()->metadata['other']);
        $this->post($url, $settings)->assertSessionHasErrors('version');
        $this->post(route('pediatric-icu.agents.run'), $this->period($unit, 'quality'))->assertSessionHasNoErrors();
        $this->assertSame(['adjustment'], PediatricAgentRun::sole()->findings[0]['issues']);
        $this->post(route('pediatric-icu.agents.run'), $this->period($unit, 'purchases'))->assertSessionHasNoErrors();
        $this->assertSame(['late'], PediatricAgentRun::where('agent_key', 'purchases')->sole()->findings[0]['issues']);
    }
}
