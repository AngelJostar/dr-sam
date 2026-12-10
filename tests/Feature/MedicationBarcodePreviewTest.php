<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NumericBarcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicationBarcodePreviewTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin vista previa', 'username' => 'barcode-preview', 'email' => 'barcode-preview@example.test', 'role' => 'superadmin', 'status' => 'active']);
    }

    public function test_scanned_numbers_render_as_images_before_the_product_is_saved(): void
    {
        $this->actingAs($this->admin());
        foreach (['4580193651273', '0001234567890', '00000000', str_repeat('9', 32)] as $number) {
            $response = $this->get(route('superadmin.medications.barcode-preview', ['code' => $number]))
                ->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertSee('Código de barras '.$number)->assertSee('<rect x="10"', false);
            $this->assertSame(app(NumericBarcode::class)->svg($number), $response->getContent());
        }
        $this->assertDatabaseCount('medication_catalog_items', 0);
        $this->assertDatabaseCount('pharmacy_products', 0);
        foreach ([route('superadmin.digital-pharmacy'), route('superadmin.catalog', 'medications')] as $page) {
            $this->get($page)->assertOk()->assertSee('data-generated-barcode-preview', false)
                ->assertSee(route('superadmin.medications.barcode-preview'), false);
        }
    }

    public function test_preview_rejects_invalid_codes_and_requires_an_active_superadmin(): void
    {
        $url = route('superadmin.medications.barcode-preview');
        $this->getJson($url.'?code=00012345')->assertUnauthorized();
        $admin = $this->admin();
        $this->actingAs($admin);
        foreach (['', '1234567', str_repeat('1', 33), '<script>1</script>', '1234567a'] as $invalid) {
            $this->getJson($url.'?'.http_build_query(['code' => $invalid]))->assertUnprocessable()->assertJsonValidationErrors('code');
        }
        foreach (['provider', 'patient'] as $role) {
            $admin->update(['role' => $role]);
            $this->actingAs($admin)->getJson($url.'?code=00012345')->assertForbidden();
        }
        $admin->update(['role' => 'superadmin', 'status' => 'inactive']);
        $this->actingAs($admin)->getJson($url.'?code=00012345')->assertForbidden();
    }
}
