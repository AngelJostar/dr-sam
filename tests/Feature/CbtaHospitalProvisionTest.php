<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\MedicalUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CbtaHospitalProvisionTest extends TestCase
{
    use RefreshDatabase;

    private bool $npt = false;

    private int $status = 200;

    private function fakeMezclasPro(): void
    {
        config(['cbta.base_url' => 'http://central.test', 'cbta.npt_link_token' => 'orders',
            'cbta.npt_link_admin_token' => 'admin', 'cbta.auto_provision' => true]);
        Http::preventStrayRequests();
        Http::fake(['*/provision' => fn ($r) => $this->status !== 200
            ? Http::response(['message' => 'error'], $this->status)
            : Http::response(['data' => [
                'id' => $r['id'], 'hospital_id' => 500 + (int) $r['klini_unit_reference'], 'status' => 'accepted',
                'scope' => 'hospital', 'npt_enabled' => $this->npt,
                'external_code' => $this->npt ? 'KL-NPT-'.strtoupper($r['id']) : null,
            ]])]);
    }

    private function unit(): MedicalUnit
    {
        $institution = Institution::create(['name' => 'IMSS Bienestar', 'status' => 'active']);

        return MedicalUnit::create(['institution_id' => $institution->id, 'name' => 'Hospital nuevo', 'status' => 'active']);
    }

    public function test_the_command_links_a_unit_without_clues_and_enables_npt_later(): void
    {
        $this->fakeMezclasPro();
        $unit = $this->unit();

        $this->artisan('cbta:provision-hospitals')->assertSuccessful();
        $this->assertDatabaseHas('cbta_hospital_links', ['medical_unit_id' => $unit->id, 'remote_hospital_id' => 500 + $unit->id]);
        $this->assertDatabaseHas('cbta_npt_invitations', ['medical_unit_id' => $unit->id, 'status' => 'accepted', 'enable_npt' => false]);
        $this->assertNull($unit->fresh()->cbta_npt_external_code);
        Http::assertSent(fn ($r) => $r['institution']['name'] === 'IMSS Bienestar' && $r['unit']['clues'] === null
            && $r->hasHeader('Authorization', 'Bearer admin'));

        $this->npt = true;
        $this->travel(6)->minutes();
        $this->artisan('cbta:provision-hospitals')->assertSuccessful();
        $unit->refresh();
        $this->assertNotNull($unit->cbta_npt_external_code);
        $this->assertSame(DB::table('cbta_hospital_links')->value('id'), $unit->cbta_npt_link_id);
        $this->assertDatabaseCount('cbta_hospital_links', 1);
        $this->assertDatabaseCount('cbta_npt_invitations', 1);
    }

    public function test_a_failure_is_retried_with_the_same_identifier(): void
    {
        $this->fakeMezclasPro();
        $unit = $this->unit();

        $this->status = 500;
        $this->artisan('cbta:provision-hospitals')->assertFailed();
        $this->assertDatabaseCount('cbta_hospital_links', 0);
        $id = data_get($unit->fresh()->metadata, 'cbta_link_id');

        $this->status = 200;
        $this->travel(6)->minutes();
        $this->artisan('cbta:provision-hospitals')->assertSuccessful();
        $this->assertSame($id, DB::table('cbta_hospital_links')->value('id'));
    }

    public function test_nothing_is_sent_while_disabled_or_for_a_revoked_link(): void
    {
        $this->fakeMezclasPro();
        $unit = $this->unit();

        config(['cbta.auto_provision' => false]);
        $this->artisan('cbta:provision-hospitals')->assertSuccessful();
        Http::assertNothingSent();

        config(['cbta.auto_provision' => true]);
        DB::table('cbta_npt_invitations')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'medical_unit_id' => $unit->id,
            'external_code' => 'X', 'clues' => '', 'unit_name' => $unit->name, 'status' => 'revoked']);
        $this->artisan('cbta:provision-hospitals')->assertSuccessful();
        Http::assertNothingSent();
    }
}
