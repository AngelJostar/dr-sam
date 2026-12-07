<?php

namespace App\Services\DoctorOffice;

use App\Models\{Doctor, DoctorClinic, DoctorTeamMember, Patient, Service};
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;

/** Request-scoped authorization; membership is re-read on every operation. */
class OfficeContext
{
    public Doctor $doctor;
    public ?DoctorClinic $clinic = null;
    public ?DoctorTeamMember $member = null;
    public bool $owner = false;

    public static function resolve(Request $request): self
    {
        abort_unless($request->user()?->status === 'active', 403);
        $self = new self;
        $user = $request->user();
        $doctorId = $request->integer('doctor_id') ?: ($request->hasSession() ? $request->session()->get('office.doctor_id') : null);
        if ($user->role === 'doctor' && $user->doctor && (! $doctorId || (int) $doctorId === (int) $user->doctor->id)) {
            $doctorId = $user->doctor->id;
            $self->owner = true;
        } elseif (in_array($user->role, ['superadmin', 'admin'], true)) {
            $doctorId ??= Doctor::query()->latest('id')->value('id');
            $self->owner = true;
        } else {
            abort_unless($doctorId, 409, 'Selecciona el médico y consultorio en el que deseas trabajar.');
            $self->member = DoctorTeamMember::query()->where('user_id', $user->id)->where('doctor_id', $doctorId)
                ->where('status', 'active')->whereNotNull('accepted_at')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->when(\Illuminate\Support\Facades\DB::transactionLevel() > 0, fn ($q) => $q->lockForUpdate())->firstOrFail();
        }
        $self->doctor = Doctor::query()->where('status', 'active')->findOrFail($doctorId);
        $clinicId = $request->has('clinic_id') ? $request->integer('clinic_id') : ($request->hasSession() ? $request->session()->get('office.clinic_id') : null);
        if ($clinicId) {
            $self->clinic = $self->clinics()->whereKey($clinicId)->firstOrFail();
        } elseif (! $self->owner) {
            abort(409, 'Selecciona un consultorio autorizado.');
        }
        if ($request->hasSession()) {
            $request->session()->put(['office.doctor_id' => $self->doctor->id, 'office.clinic_id' => $self->clinic?->id]);
        }
        return $self;
    }

    public function clinics(): Builder
    {
        return DoctorClinic::query()->where('doctor_id', $this->doctor->id)->where('status', 'active')
            ->when(! $this->owner, fn ($q) => $q->whereIn('id', $this->member->clinic_ids));
    }

    public function can(string $permission): bool
    {
        return $this->owner || in_array($permission, $this->member?->permissions ?? [], true);
    }

    public function assert(string $permission): void { abort_unless($this->can($permission), 403); }
    public function assertOwner(): void { abort_unless($this->owner, 403); }

    public function scope(Builder $query, string $doctorColumn = 'doctor_id', string $clinicColumn = 'metadata->doctor_clinic_id'): Builder
    {
        return $query->where($doctorColumn, $this->doctor->id)
            ->when($this->clinic, fn ($q) => $q->where($clinicColumn, $this->clinic->id));
    }

    public function patients(): Builder
    {
        return Patient::query()->where(function ($q): void {
            $q->whereHas('appointments', fn ($a) => $this->scope($a));
            if (! $this->clinic) {
                $q->orWhere('primary_doctor_id', $this->doctor->id)
                    ->orWhereHas('prescriptions', fn ($p) => $this->scope($p));
            } else {
                $q->orWhere(fn ($p) => $p->where('primary_doctor_id', $this->doctor->id)->where('metadata->doctor_clinic_id', $this->clinic->id));
            }
        });
    }

    public function services(): Builder
    {
        $unitId = $this->clinic?->medical_unit_id ?? $this->doctor->medical_unit_id;
        $names = collect(data_get($this->doctor->metadata, 'service_assignments', []))->filter(fn ($s) => ($s['status'] ?? 'active') === 'active')->pluck('name');
        return Service::query()->where('status', 'active')->where(function ($q) use ($names, $unitId): void {
            $q->whereIn('name', $names);
            if ($unitId) {
                $q->orWhereHas('contractedServices', fn ($c) => $c->where('medical_unit_id', $unitId)->where('status', 'active'));
            }
        })->when(! $this->owner, fn ($q) => $q->whereIn('id', $this->member->service_ids));
    }

    public function auditContext(): array
    {
        return ['doctor_id' => $this->doctor->id, 'doctor_clinic_id' => $this->clinic?->id, 'membership_id' => $this->member?->id];
    }
}
