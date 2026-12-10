<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\CnisSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class CnisSearchController extends Controller
{
    public function __invoke(Request $request, CnisSearch $search): JsonResponse
    {
        abort_unless($request->user()?->role === 'superadmin' && $request->user()->status === 'active', 403);
        $data = $request->validate([
            'generic_name' => ['required', 'string', 'min:3', 'max:255'],
            'presentation' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:6000'],
            'product_type' => ['required', Rule::in(['medicine', 'supply'])],
        ], [
            'generic_name.required' => 'Captura el nombre genérico para buscar su clave CNIS.',
            'generic_name.min' => 'El nombre genérico debe tener al menos 3 caracteres.',
        ]);
        // Leave enough time for the bounded outbound search on Windows/PHP web workers.
        set_time_limit(100);
        try {
            return response()->json(['results' => $search->search($data)]);
        } catch (RuntimeException $exception) {
            // Only controlled, public errors from the service; never return provider payloads.
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }
}
