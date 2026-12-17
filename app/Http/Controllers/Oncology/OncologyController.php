<?php

namespace App\Http\Controllers\Oncology;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, OncologyAccess, OncologyRecord, User};
use App\Services\Oncology\{OncologyAccessService, OncologyRecordValidator};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OncologyController extends Controller
{
    public function index(Request $request, OncologyAccessService $access)
    {
        $access->authorize($request->user());

        return response()->view('oncology.index', [
            'user' => $request->user(),
            'bootstrap' => [
                'canEdit' => $access->canAccess($request->user(), true),
                'accessUrl' => $request->user()->role === 'superadmin' ? route('superadmin.oncology.access') : null,
                'saveUrl' => route('oncology.records.store'),
                'csrf' => csrf_token(),
                'records' => OncologyRecord::all()->mapWithKeys(fn ($record) => [$record->key => ['value' => $record->value, 'version' => $record->version]])->all(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function save(Request $request, OncologyAccessService $access, OncologyRecordValidator $validator)
    {
        $access->authorize($request->user(), true);
        $data = $request->validate(['key' => 'required|string|max:180', 'version' => 'required|integer|min:0', 'value' => 'required|array']);
        $value = $validator->validate($data['key'], $data['value']);
        $record = DB::transaction(function () use ($request, $data, $value) {
            // The unique key plus a row lock serializes first and subsequent writes.
            OncologyRecord::query()->insertOrIgnore([
                'key' => $data['key'], 'value' => '{}', 'version' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $record = OncologyRecord::where('key', $data['key'])->lockForUpdate()->firstOrFail();
            abort_if($record->version !== (int) $data['version'], 409, 'Los datos cambiaron en otra sesión. Recarga la página antes de guardar.');
            if (str_starts_with($data['key'], OncologyRecordValidator::PRICE_LIST_PREFIX)) {
                // Existing demo lists have no recorded creation date. New dates are server-owned.
                $value['createdAt'] = $record->version > 0 ? ($record->value['createdAt'] ?? null)
                    : (in_array($value['id'], OncologyRecordValidator::DEFAULT_PRICE_LIST_IDS, true) ? null : now()->toDateString());
            }
            $record->update(['value' => $value, 'version' => $record->version + 1, 'updated_by' => $request->user()->id]);
            AuditLog::create(['user_id' => $request->user()->id, 'event' => 'oncology.demo.updated', 'auditable_type' => OncologyRecord::class, 'auditable_id' => $record->id, 'ip_address' => $request->ip(), 'payload' => ['key' => $record->key, 'version' => $record->version]]);

            return $record;
        }, 3);

        return response()->json(['value' => $record->value, 'version' => $record->version]);
    }

    public function access(Request $request)
    {
        $this->authorizeAdmin($request);
        $query = $request->validate(['q' => 'nullable|string|max:150'])['q'] ?? '';

        return response()->view('oncology.access', [
            'candidates' => User::where('role', '!=', 'superadmin')->where('status', 'active')
                ->when($query !== '', fn ($users) => $users->where(fn ($users) => $users->where('name', 'like', '%'.$query.'%')->orWhere('username', 'like', '%'.$query.'%')->orWhere('email', 'like', '%'.$query.'%')))
                ->orderBy('name')->limit(50)->get(['id', 'name', 'username']),
            'accesses' => OncologyAccess::with('user:id,name,username,status')->orderByDesc('id')->paginate(25)->withQueryString(),
            'profiles' => OncologyAccess::PROFILES,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function grant(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', '!=', 'superadmin'))],
            'profile' => ['required', Rule::in(array_keys(OncologyAccess::PROFILES))],
            'active' => 'required|boolean',
        ]);
        DB::transaction(function () use ($request, $data) {
            $access = OncologyAccess::updateOrCreate(['user_id' => $data['user_id']], $data + ['granted_by' => $request->user()->id]);
            AuditLog::create(['user_id' => $request->user()->id, 'event' => 'oncology.access.updated', 'auditable_type' => OncologyAccess::class, 'auditable_id' => $access->id, 'ip_address' => $request->ip(), 'payload' => $data]);
        });

        return back()->with('status', 'Acceso al Centro oncológico actualizado.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'superadmin' && $request->user()->status === 'active', 403);
    }
}
