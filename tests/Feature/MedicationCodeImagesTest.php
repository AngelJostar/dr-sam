<?php

namespace Tests\Feature;

use App\Models\MedicationCatalogItem;
use App\Models\User;
use App\Services\MedicationSkuSequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MedicationCodeImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::create(['name' => 'Admin códigos', 'username' => 'code-admin', 'email' => 'codes@example.test', 'role' => 'superadmin', 'status' => 'active']));
    }

    private function product(array $changes = []): array
    {
        return array_replace([
            'name' => 'Producto con códigos', 'description' => 'Producto de prueba', 'presentation' => 'Caja',
            'mobile_units' => 'No especificado', 'basic_units' => 'No especificado', 'cessa' => 'No especificado',
            'status' => 'active', 'catalog_context' => 'pharmacy',
        ], $changes);
    }

    public function test_create_persists_code_contents_and_images_and_the_shared_editor_can_read_them(): void
    {
        $this->post(route('superadmin.medications.store'), $this->product([
            'barcode' => '0001234567890', 'barcode_type' => 'commercial', 'qr_code' => 'https://example.test/producto/001',
            'qr_image' => UploadedFile::fake()->image('qr.png', 200, 200),
            'barcode_image' => UploadedFile::fake()->image('barras.jpg', 400, 80),
        ]))->assertSessionHasNoErrors()->assertRedirect(route('superadmin.digital-pharmacy', ['section' => 'catalog', 'q' => '100000001']));
        $item = MedicationCatalogItem::firstOrFail();
        $this->assertSame('0001234567890', $item->barcode);
        $this->assertSame('https://example.test/producto/001', $item->metadata['qr_code']);
        foreach (['qr' => 'image/png', 'barcode' => 'image/jpeg'] as $kind => $mime) {
            $path = $item->metadata['code_images'][$kind]['path'];
            Storage::disk('local')->assertExists($path);
            $url = route('superadmin.medications.code-image', [$item, $kind]);
            $this->get($url)->assertOk()->assertHeader('Content-Type', $mime)->assertHeader('X-Content-Type-Options', 'nosniff');
            foreach ([route('superadmin.digital-pharmacy'), route('superadmin.catalog', 'medications')] as $catalog) {
                $response = $this->get($catalog)->assertOk()->assertSee('Código QR (contenido o enlace)')->assertSee('name="qr_image"', false)
                    ->assertSee('name="barcode_image"', false)->assertSee('multipart/form-data', false)
                    ->assertSee('Escanear código de barras')->assertSee('id="medication-barcode-scanner"', false)->assertSee('Usar código');
                $dom = new \DOMDocument;
                $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
                $button = (new \DOMXPath($dom))->query('//button[@data-medication]')->item(0);
                $data = json_decode($button->getAttribute('data-medication'), true, 512, JSON_THROW_ON_ERROR);
                $this->assertSame('https://example.test/producto/001', $data['qr_code']);
                $this->assertSame($url, $data[$kind.'_image_url']);
            }
        }
        $this->assertDatabaseCount('pharmacy_products', 0);
    }

    public function test_images_and_contents_are_optional_and_edits_preserve_other_metadata_and_unreplaced_images(): void
    {
        $this->post(route('superadmin.medications.store'), $this->product())->assertSessionHasNoErrors();
        $item = MedicationCatalogItem::firstOrFail();
        $this->assertNull($item->metadata['qr_code']);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $url = route('superadmin.medications.identifiers', $item);
        $this->patch($url, ['qr_code' => '000123', 'qr_image' => UploadedFile::fake()->image('qr.webp', 200, 200)])
            ->assertSessionHasNoErrors();
        $metadata = $item->fresh()->metadata;
        $this->patch($url, ['barcode' => '00012345', 'barcode_type' => 'commercial'])->assertSessionHasNoErrors();
        $this->assertSame($metadata, $item->fresh()->metadata);
        $this->patch($url, ['qr_code' => null, 'barcode_image' => UploadedFile::fake()->image('barcode.png', 300, 60)])
            ->assertSessionHasNoErrors();
        $updated = $item->fresh()->metadata;
        $this->assertNull($updated['qr_code']);
        $this->assertSame($metadata['code_images']['qr'], $updated['code_images']['qr']);
        $this->assertSame('Captura manual', $updated['catalog']);
        Storage::disk('local')->assertExists($updated['code_images']['barcode']['path']);
    }

    public function test_invalid_uploads_do_not_create_a_product_or_store_files_and_editing_rejects_them_too(): void
    {
        $invalid = [
            'qr_image' => UploadedFile::fake()->createWithContent('forged.png', '<script>alert(1)</script>'),
            'barcode_image' => UploadedFile::fake()->image('large.png', 100, 100)->size(5121),
            'qr_code' => str_repeat('a', 2049),
            'barcode' => '12x',
        ];
        $this->post(route('superadmin.medications.store'), $this->product($invalid))
            ->assertSessionHasErrorsIn('newMedication', array_keys($invalid));
        $this->assertDatabaseCount('medication_catalog_items', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $item = MedicationCatalogItem::create(['name' => 'Existente', 'status' => 'active']);
        $this->patch(route('superadmin.medications.identifiers', $item), [
            'qr_image' => UploadedFile::fake()->createWithContent('qr.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            'barcode_image' => UploadedFile::fake()->image('wide.png', 4097, 100),
        ])->assertSessionHasErrors(['qr_image', 'barcode_image']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_code_images_require_active_superadmin_and_unknown_images_return_not_found(): void
    {
        $this->post(route('superadmin.medications.store'), $this->product(['qr_image' => UploadedFile::fake()->image('qr.png')]))->assertSessionHasNoErrors();
        $item = MedicationCatalogItem::firstOrFail();
        $this->get(route('superadmin.medications.code-image', [$item, 'barcode']))->assertNotFound();
        $this->get(route('superadmin.medications.code-image', [$item, 'other']))->assertNotFound();
        $user = auth()->user();
        foreach (['provider', 'patient'] as $role) {
            $user->update(['role' => $role]);
            $this->actingAs($user)->get(route('superadmin.medications.code-image', [$item, 'qr']))->assertForbidden();
            $this->patch(route('superadmin.medications.identifiers', $item), ['qr_code' => 'No permitido'])->assertForbidden();
        }
        $user->update(['role' => 'superadmin', 'status' => 'inactive']);
        $this->actingAs($user)->get(route('superadmin.medications.code-image', [$item, 'qr']))->assertForbidden();
        $this->assertNull($item->fresh()->metadata['qr_code']);
    }

    public function test_a_failed_database_write_removes_only_the_new_uploads(): void
    {
        Storage::disk('local')->put('keep.txt', 'Conservar');
        $this->mock(MedicationSkuSequence::class)->shouldReceive('next')->once()->andThrow(new \RuntimeException('Fallo simulado'));
        $this->post(route('superadmin.medications.store'), $this->product(['qr_image' => UploadedFile::fake()->image('qr.png')]))->assertServerError();
        $this->assertDatabaseCount('medication_catalog_items', 0);
        $this->assertSame(['keep.txt'], Storage::disk('local')->allFiles());
    }
}
