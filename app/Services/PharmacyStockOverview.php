<?php

namespace App\Services;

use App\Models\PharmacyProduct;
use App\Models\PharmacyStoreSetting;
use App\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PharmacyStockOverview
{
    public function data(Request $request): array
    {
        $providers = Provider::query()->whereIn('provider_type', ['medicines', 'medication', 'distributor'])
            ->where('status', 'active')
            ->whereHas('user', fn ($user) => $user->where('role', 'provider')->where('status', 'active'))
            ->orderBy('name')->get(['id', 'name', 'pharmacy_address', 'digital_pharmacy_enabled']);
        $filters = $request->validate([
            'provider_id' => ['nullable', 'required_with:branch_id', 'integer', Rule::in($providers->modelKeys())],
            'branch_id' => ['nullable', 'string', Rule::in(['registered', 'unassigned'])],
            'stock_search' => ['nullable', 'string', 'max:160'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $provider = $providers->firstWhere('id', (int) ($filters['provider_id'] ?? 0));
        // Distributor accounts currently have one location and one stock balance per offer.
        // Hospital units and their inventory lots are a separate source of inventory.
        $locationKey = filled($provider?->pharmacy_address) ? 'registered' : 'unassigned';
        $location = filled($provider?->pharmacy_address) ? $provider->pharmacy_address : 'Sin sucursal asignada';
        if ($provider && filled($filters['branch_id'] ?? null)) {
            validator($filters, ['branch_id' => [Rule::in([$locationKey])]])->validate();
        }
        $products = PharmacyProduct::query()->where('provider_id', $provider?->id ?? 0);
        if (filled($filters['stock_search'] ?? null)) {
            $term = '%'.trim($filters['stock_search']).'%';
            $products->where(function ($search) use ($term) {
                foreach (['sku', 'name', 'generic_name', 'presentation', 'barcode', 'cnis'] as $column) {
                    $search->orWhere($column, 'like', $term);
                }
                $search->orWhereHas('catalogItem', function ($catalog) use ($term) {
                    $catalog->where(function ($fields) use ($term) {
                        foreach (['sku', 'name', 'description', 'presentation', 'barcode', 'cnis'] as $column) {
                            $fields->orWhere($column, 'like', $term);
                        }
                    });
                });
            });
        }
        $published = (clone $products)->publiclyAvailable();
        if (!PharmacyStoreSetting::current()->enabled) {
            $published->whereRaw('1 = 0');
        }
        $totalProducts = (clone $products)->count();
        $totalStock = (clone $products)->sum('stock');

        return [
            'stockFilters' => $filters,
            'stockProviders' => $providers,
            'stockProvider' => $provider,
            'stockLocation' => $location,
            'stockBranches' => $provider ? collect([['id' => $locationKey, 'name' => $location]]) : collect(),
            'stockRows' => $products->with('catalogItem')->orderBy('name')->orderBy('id')->paginate(250)->withQueryString(),
            'stockPublishedIds' => (clone $published)->pluck('id')->all(),
            'stockTotals' => (object) [
                'total_stock' => $totalStock,
                'published_stock' => (clone $published)->sum('stock'),
                'products' => $totalProducts,
                'branches' => $totalProducts && $locationKey === 'registered' ? 1 : 0,
            ],
        ];
    }
}
