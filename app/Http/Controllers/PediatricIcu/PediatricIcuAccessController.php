<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MedicalUnit;
use App\Models\PediatricIcuAccess;
use App\Models\User;
use App\Services\PediatricIcu\PediatricIcuAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PediatricIcuAccessController extends Controller
{
    public function index(Request $request, PediatricIcuAccessService $access): Response
    {
        $this->authorizeAdmin($request);
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'hospital' => 'nullable|string|max:150']);
        $account = $filters['q'] ?? '';
        $hospital = $filters['hospital'] ?? '';
        $matchAccount = fn (Builder $users) => $users->where(fn (Builder $query) => $query
            ->where('name', 'like', '%'.$account.'%')
            ->orWhere('username', 'like', '%'.$account.'%')
            ->orWhere('email', 'like', '%'.$account.'%'));
        $matchHospital = fn (Builder $units) => $units->where(fn (Builder $query) => $query
            ->where('name', 'like', '%'.$hospital.'%')
            ->orWhere('clues', 'like', '%'.$hospital.'%')
            ->orWhere('code', 'like', '%'.$hospital.'%'));

        return response()->view('pediatric-icu.access', [
            'canOpen' => $access->canAccess($request->user()),
            'candidates' => User::query()->where('status', 'active')
                ->whereNotIn('role', PediatricIcuAccess::BUILT_IN_ROLES)
                ->when($account !== '', $matchAccount)
                ->orderBy('name')->limit(50)->get(['id', 'name', 'username']),
            'hospitals' => MedicalUnit::query()->where('status', 'active')
                ->when($hospital !== '', $matchHospital)
                ->orderBy('name')->limit(50)->get(['id', 'name', 'clues', 'code']),
            'accesses' => PediatricIcuAccess::query()
                ->with(['user:id,name,username,status,role', 'medicalUnit:id,name,clues,code,status'])
                ->when($account !== '', fn (Builder $query) => $query->whereHas('user', $matchAccount))
                ->when($hospital !== '', fn (Builder $query) => $query->whereHas('medicalUnit', $matchHospital))
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'profiles' => PediatricIcuAccess::PROFILES,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $active = $request->boolean('active');
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')
                ->when($active, fn ($rule) => $rule->where('status', 'active')->whereNotIn('role', PediatricIcuAccess::BUILT_IN_ROLES))],
            'medical_unit_id' => ['required', 'integer', Rule::exists('medical_units', 'id')
                ->when($active, fn ($rule) => $rule->where('status', 'active'))],
            'profile' => [Rule::requiredIf($active), 'string', Rule::in(array_keys(PediatricIcuAccess::PROFILES))],
            'active' => ['required', 'boolean'],
        ], [
            'user_id.exists' => 'Selecciona una cuenta activa que requiera autorización.',
            'medical_unit_id.exists' => 'Selecciona un hospital activo.',
            'profile.in' => 'Selecciona Consulta u Operación.',
        ]);

        DB::transaction(function () use ($request, $data, $active) {
            $keys = ['user_id' => $data['user_id'], 'medical_unit_id' => $data['medical_unit_id']];
            $changes = ['active' => $active, 'granted_by' => $request->user()->id];
            if ($active) {
                $access = PediatricIcuAccess::query()->updateOrCreate($keys, $changes + ['profile' => $data['profile']]);
            } else {
                $access = PediatricIcuAccess::query()->where($keys)->lockForUpdate()->first();
                if (! $access) {
                    throw ValidationException::withMessages(['user_id' => 'Esta cuenta no tiene acceso asignado al hospital.']);
                }
                $access->update($changes);
            }

            AuditLog::create([
                'user_id' => $request->user()->id,
                'event' => 'pediatric_icu.access.updated',
                'auditable_type' => PediatricIcuAccess::class,
                'auditable_id' => $access->id,
                'ip_address' => $request->ip(),
                'payload' => $access->only('user_id', 'medical_unit_id', 'profile', 'active'),
            ]);
        }, 3);

        return back()->with('status', $active ? 'Acceso a UCI Pediátrica actualizado.' : 'Acceso al hospital revocado.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'superadmin' && $request->user()->status === 'active', 403);
    }
}
