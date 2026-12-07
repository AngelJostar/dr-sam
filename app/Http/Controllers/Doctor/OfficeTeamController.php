<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\{DoctorTeamMember, User};
use App\Services\DoctorOffice\OfficeContext;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash, Auth};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OfficeTeamController extends Controller
{
    public function save(Request $request, ?DoctorTeamMember $member = null)
    {
        $context = OfficeContext::resolve($request);
        $context->assertOwner();
        $request->merge(['permissions' => $request->input('permissions', [])]);
        abort_if($member?->exists && $member->doctor_id !== $context->doctor->id, 404);
        $abilities = collect(config('doctor-office.modules'))->flatMap(fn ($module, $key) => collect($module['actions'])->map(fn ($action) => "$key.$action"))->all();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'], 'email' => ['required', 'email', 'max:180', Rule::unique('doctor_team_members')->where('doctor_id', $context->doctor->id)->ignore($member?->id)],
            'profile' => ['required', Rule::in(array_keys(config('doctor-office.profiles')))],
            'clinic_ids' => ['required', 'array', 'min:1'], 'clinic_ids.*' => ['integer', Rule::in($context->clinics()->pluck('id')->all())],
            'permissions' => ['present', 'array'], 'permissions.*' => [Rule::in($abilities)],
            'service_ids' => ['sometimes', 'array'], 'service_ids.*' => ['integer', Rule::in($context->services()->pluck('id')->all())],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'status' => ['sometimes', Rule::in(['active', 'suspended', 'revoked'])],
            'confirmed' => ['accepted'], 'version' => [$member?->exists ? 'required' : 'nullable', 'integer'],
        ]);
        return DB::transaction(function () use ($request, $context, $data, $member) {
            $existing = $member?->exists;
            $record = $existing ? DoctorTeamMember::query()->lockForUpdate()->findOrFail($member->id) : new DoctorTeamMember;
            abort_if($existing && $record->version !== (int) $data['version'], 409, 'Los permisos cambiaron. Actualiza antes de guardar.');
            abort_if($existing && $record->email !== $data['email'], 422, 'La cuenta de una invitación no puede cambiarse.');
            $record->fill(collect($data)->except(['confirmed', 'version', 'status'])->all());
            $record->service_ids = array_map('intval', $data['service_ids'] ?? []);
            $record->clinic_ids = array_map('intval', $data['clinic_ids']);
            $record->doctor_id = $context->doctor->id;
            $record->status = $existing ? ($record->accepted_at ? ($data['status'] ?? $record->status) : (($data['status'] ?? '') === 'revoked' ? 'revoked' : 'pending')) : 'pending';
            $record->version = $existing ? $record->version + 1 : 1;
            $token = null;
            if (! $existing) {
                $token = Str::random(64);
                $record->invitation_hash = hash('sha256', $token);
                $record->invitation_expires_at = now()->addDays(7);
            }
            $record->save();
            app(PlatformAuditService::class)->record($request, $existing ? 'doctor.team.permissions_updated' : 'doctor.team.invited', $record, 'doctor', $context->auditContext());
            return back()->with('status', $existing ? 'Permisos actualizados.' : 'Invitación preparada. Comparte el enlace con el colaborador.')
                ->with('office_invitation', $token ? route('doctor.invitation', ['token' => $token]) : null);
        });
    }

    public function invitation(Request $request, string $token)
    {
        $member = $this->invited($token)->firstOrFail();
        return view('doctor.office.invitation', compact('member', 'token'));
    }

    public function accept(Request $request, string $token)
    {
        $data = $request->validate(['password' => ['required', 'string', 'min:12', 'confirmed'], 'accept' => ['accepted']]);
        $user = DB::transaction(function () use ($request, $token, $data) {
            $member = $this->invited($token)->lockForUpdate()->firstOrFail();
            abort_if($member->expires_at?->isPast(), 410);
            $user = User::query()->where('email', $member->email)->lockForUpdate()->first();
            if ($user) {
                abort_unless($user->status === 'active' && Hash::check($data['password'], $user->password ?? ''), 422, 'La contraseña de tu cuenta no es correcta.');
            } else {
                $user = User::create(['name' => $member->name, 'email' => $member->email, 'username' => 'equipo.'.Str::lower(Str::random(14)),
                    'password' => Hash::make($data['password']), 'role' => 'doctor_collaborator', 'module' => 'doctor', 'status' => 'active', 'passwordless_review' => false]);
            }
            $member->update(['user_id' => $user->id, 'accepted_at' => now(), 'status' => 'active', 'invitation_hash' => null, 'version' => $member->version + 1]);
            app(PlatformAuditService::class)->record($request, 'doctor.team.accepted', $member, 'doctor', ['doctor_id' => $member->doctor_id, 'accepted_by' => $user->id]);
            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('office');
        return redirect()->route('doctor.dashboard');
    }

    private function invited(string $token)
    {
        return DoctorTeamMember::query()->where('invitation_hash', hash('sha256', $token))->where('status', 'pending')->where('invitation_expires_at', '>', now());
    }
}
