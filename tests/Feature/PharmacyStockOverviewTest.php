<?php

namespace Tests\Feature;

use App\Models\{Institution, InventoryItem, MedicalUnit, MedicationCatalogItem, PharmacyProduct, PharmacyStoreSetting, Provider, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PharmacyStockOverviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'superadmin'): User
    {
        return User::create(['name' => 'Prueba', 'username' => fake()->unique()->userName(), 'role' => $role, 'module' => $role, 'status' => 'active']);
    }

    private function pharmacy(array $attributes = []): Provider
    {
        return Provider::create($attributes + ['user_id' => $this->user('provider')->id, 'name' => 'Farmacia comercial', 'provider_type' => 'medicines', 'status' => 'active', 'digital_pharmacy_enabled' => true, 'pharmacy_address' => 'Sucursal Centro, Ciudad de México']);
    }

    private function url(array $filters = []): string
    {
        return route('superadmin.digital-pharmacy', ['section' => 'inventory'] + $filters);
    }

    public function test_uses_commercial_pharmacy_stock_and_never_hospital_inventory(): void
    {
        $pharmacy = $this->pharmacy();
        $other = $this->pharmacy(['name' => 'Otra farmacia']);
        $institution = Institution::create(['name' => 'Hospital que no es farmacia']);
        $unit = MedicalUnit::create(['institution_id' => $institution->id, 'name' => 'Unidad hospitalaria']);
        $catalog = MedicationCatalogItem::create(['name' => 'Producto canónico', 'sku' => '100000099', 'digital_pharmacy_enabled' => true, 'status' => 'active']);
        $product = PharmacyProduct::create(['provider_id' => $pharmacy->id, 'medication_catalog_item_id' => $catalog->id, 'name' => 'Oferta propia', 'stock' => 21, 'price' => 20, 'status' => 'active']);
        PharmacyProduct::create(['provider_id' => $pharmacy->id, 'name' => 'Oferta inactiva', 'stock' => 4, 'status' => 'inactive']);
        PharmacyProduct::create(['provider_id' => $other->id, 'medication_catalog_item_id' => $catalog->id, 'name' => 'Oferta ajena', 'stock' => 800, 'status' => 'active']);
        InventoryItem::create(['pharmacy_product_id' => $product->id, 'medical_unit_id' => $unit->id, 'warehouse' => 'Hospital', 'quantity' => 500, 'status' => 'available']);
        PharmacyStoreSetting::create(['id' => 1, 'enabled' => true]);

        $response = $this->actingAs($this->user())->get($this->url(['provider_id' => $pharmacy->id]))
            ->assertOk()->assertSee('Farmacia/Almacén')->assertSee('Producto canónico')
            ->assertDontSee('Hospital que no es farmacia')->assertDontSee('Unidad hospitalaria')->assertDontSee('Oferta ajena');
        $this->assertEquals(25, $response->viewData('stockTotals')->total_stock);
        $this->assertEquals(21, $response->viewData('stockTotals')->published_stock);
        $this->assertSame(2, $response->viewData('stockRows')->total());
        $this->assertSame([$product->id], $response->viewData('stockPublishedIds'));
        $response = $this->get($this->url(['provider_id' => $pharmacy->id, 'branch_id' => 'registered', 'stock_search' => '100000099']))->assertOk();
        $this->assertSame(1, $response->viewData('stockRows')->total());
        $this->assertEquals(21, $response->viewData('stockTotals')->total_stock);
        PharmacyStoreSetting::find(1)->update(['enabled' => false]);
        $this->assertEmpty($this->get($this->url(['provider_id' => $pharmacy->id]))->viewData('stockPublishedIds'));
    }

    public function test_only_active_commercial_accounts_can_be_selected_even_before_publication_authorization(): void
    {
        $unpublished = $this->pharmacy(['name' => 'Aún sin publicar', 'digital_pharmacy_enabled' => false]);
        $wrongType = $this->pharmacy(['name' => 'Otro giro', 'provider_type' => 'npt']);
        $inactive = $this->pharmacy(['name' => 'Cuenta inactiva', 'status' => 'inactive']);
        $disabledUser = $this->pharmacy(['name' => 'Usuario inactivo']);
        $disabledUser->user->update(['status' => 'inactive']);
        $this->actingAs($this->user())->get($this->url())->assertOk()->assertSee('Aún sin publicar')
            ->assertDontSee('Otro giro')->assertDontSee('Cuenta inactiva')->assertDontSee('Usuario inactivo');
        foreach ([$wrongType, $inactive, $disabledUser] as $invalid) {
            $this->getJson($this->url(['provider_id' => $invalid->id]))->assertUnprocessable()->assertJsonValidationErrors('provider_id');
        }
        $this->get($this->url(['provider_id' => $unpublished->id]))->assertOk();
    }

    public function test_empty_location_is_honest_and_invalid_filters_are_rejected(): void
    {
        $pharmacy = $this->pharmacy(['pharmacy_address' => null]);
        $this->actingAs($this->user())->get($this->url())->assertSee('Selecciona una farmacia o almacén para consultar sus existencias.');
        $response = $this->get($this->url(['provider_id' => $pharmacy->id, 'branch_id' => 'unassigned']))->assertOk()->assertSee('Sin sucursal asignada');
        $this->assertEquals(0, $response->viewData('stockTotals')->total_stock);
        foreach ([
            [['provider_id' => $pharmacy->id, 'branch_id' => 'registered'], 'branch_id'],
            [['branch_id' => 'unassigned'], 'provider_id'],
            [['provider_id' => [$pharmacy->id]], 'provider_id'],
            [['provider_id' => 99999999], 'provider_id'],
            [['stock_search' => str_repeat('a', 161)], 'stock_search'],
        ] as [$filters, $field]) {
            $this->getJson($this->url($filters))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_totals_cover_all_pages(): void
    {
        $pharmacy = $this->pharmacy();
        $now = now();
        PharmacyProduct::insert(array_map(fn ($n) => ['provider_id' => $pharmacy->id, 'name' => 'Producto '.$n, 'stock' => 2, 'created_at' => $now, 'updated_at' => $now], range(1, 251)));
        $response = $this->actingAs($this->user())->get($this->url(['provider_id' => $pharmacy->id, 'page' => 2]))->assertOk();
        $this->assertSame(251, $response->viewData('stockRows')->total());
        $this->assertCount(1, $response->viewData('stockRows'));
        $this->assertEquals(502, $response->viewData('stockTotals')->total_stock);
    }

    public function test_requires_an_active_superadministrator(): void
    {
        $this->get($this->url())->assertRedirect();
        $user = $this->user('provider');
        foreach (['provider', 'patient', 'admin'] as $role) {
            $user->update(['role' => $role]);
            $this->actingAs($user)->get($this->url())->assertForbidden();
        }
        $user->update(['role' => 'superadmin', 'status' => 'inactive']);
        $this->actingAs($user)->get($this->url())->assertForbidden();
    }
}
