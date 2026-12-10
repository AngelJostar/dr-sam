<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\MedicationCatalogItem;
use App\Services\NumericBarcode;
use App\Services\MedicationSkuSequence;
use App\Services\MedicationCodeImages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MedicationIdentifierController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'superadmin' && $request->user()->status === 'active', 403);
    }

    public function update(Request $request, MedicationCatalogItem $medication, MedicationCodeImages $codeImages)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'sku' => ['sometimes', 'required', 'string', 'regex:/\A1[0-9]{8}\z/', Rule::unique('medication_catalog_items', 'sku')->ignore($medication->id)],
            'barcode' => ['nullable', 'string', 'regex:/\A[0-9]{8,32}\z/'],
            'barcode_type' => ['nullable', 'required_with:barcode', Rule::in(['internal', 'commercial'])],
        ] + MedicationCodeImages::rules(), [
            'sku.unique' => 'Este SKU ya pertenece a otro medicamento.',
            'sku.regex' => 'El SKU interno debe tener nueve dígitos y comenzar con 1.',
            'barcode.regex' => 'El código de barras debe contener entre 8 y 32 dígitos.',
        ], MedicationCodeImages::attributes());
        $images = $codeImages->storeUploads($request);
        try {
            DB::transaction(function () use ($data, $medication, $images) {
                app(MedicationSkuSequence::class)->lock();
                if (isset($data['sku']) && MedicationCatalogItem::where('sku', $data['sku'])->whereKeyNot($medication->id)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['sku' => 'Este SKU ya pertenece a otro medicamento.']);
                }
                $locked = MedicationCatalogItem::whereKey($medication->id)->lockForUpdate()->firstOrFail();
                if (array_key_exists('barcode', $data)) {
                    $data['barcode_type'] = filled($data['barcode']) ? $data['barcode_type'] : null;
                }
                $metadata = $locked->metadata ?? [];
                if (array_key_exists('qr_code', $data)) $metadata['qr_code'] = $data['qr_code'];
                if ($images) $metadata['code_images'] = array_replace($metadata['code_images'] ?? [], $images);
                unset($data['qr_code'], $data['qr_image'], $data['barcode_image']);
                $locked->update($data + ['metadata' => $metadata]);
            }, 3);
        } catch (\Throwable $exception) {
            $codeImages->discard($images);
            throw $exception;
        }

        return back()->with('status', 'Identificadores actualizados en el catálogo universal y en Farmacia digital.');
    }

    public function codeImage(Request $request, MedicationCatalogItem $medication, string $kind, MedicationCodeImages $codeImages)
    {
        $this->authorizeAdmin($request);

        return $codeImages->response($medication, $kind);
    }

    public function barcode(Request $request, MedicationCatalogItem $medication, NumericBarcode $barcode)
    {
        $this->authorizeAdmin($request);
        abort_unless(preg_match('/\A[0-9]{8,32}\z/', $medication->barcode ?? ''), 404);

        return $this->barcodeResponse($medication->barcode, $barcode);
    }

    public function barcodePreview(Request $request, NumericBarcode $barcode)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[0-9]{8,32}\z/'],
        ]);

        return $this->barcodeResponse($data['code'], $barcode);
    }

    private function barcodeResponse(string $number, NumericBarcode $barcode)
    {
        return response($barcode->svg($number), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
