<?php

namespace App\Services;

use App\Models\MedicationCatalogItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MedicationCodeImages
{
    public static function rules(): array
    {
        $image = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'];

        return ['qr_code' => 'nullable|string|max:2048', 'qr_image' => $image, 'barcode_image' => $image];
    }

    public static function attributes(): array
    {
        return ['qr_code' => 'contenido del código QR', 'qr_image' => 'imagen del código QR', 'barcode_image' => 'imagen del código de barras'];
    }

    // Called only after validating the complete form. Paths never come from the client.
    public function storeUploads(Request $request): array
    {
        $images = [];
        try {
            foreach (['qr', 'barcode'] as $kind) {
                if (!$request->hasFile($kind.'_image')) continue;
                $file = $request->file($kind.'_image');
                $mime = $file->getMimeType();
                $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
                $path = Storage::disk('local')->putFileAs('medication-code-images', $file, bin2hex(random_bytes(16)).'.'.$extension);
                if ($path === false) throw new \RuntimeException('No se pudo guardar la imagen del código.');
                $images[$kind] = ['path' => $path, 'mime' => $mime];
            }
        } catch (Throwable $exception) {
            $this->discard($images);
            throw $exception;
        }

        return $images;
    }

    public function discard(array $images): void
    {
        foreach ($images as $image) Storage::disk('local')->delete($image['path']);
    }

    public function response(MedicationCatalogItem $medication, string $kind): StreamedResponse
    {
        $image = data_get($medication->metadata, 'code_images.'.$kind);
        abort_unless(is_array($image) && preg_match('#\Amedication-code-images/[a-f0-9]{32}\.(png|jpg|webp)\z#', $image['path'] ?? ''), 404);
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($image['path'], PATHINFO_EXTENSION)];
        abort_unless(Storage::disk('local')->exists($image['path']), 404);

        return Storage::disk('local')->response($image['path'], null, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'inline');
    }
}
