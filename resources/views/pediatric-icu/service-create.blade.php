@extends('pediatric-icu.layout')
@use('App\Services\PediatricIcu\OrderBoard')
@section('content')
@php
    $params = ['unit' => $unit->id, 'service' => $service];
    $return = route('pediatric-icu.dashboard', $params + request()->only(OrderBoard::FILTER_KEYS));
    $draftOnly = request()->boolean('local_draft');
    $patientId = $draft?->patient_id ?? old('patient_id', request('patient'));
    $saved = $draft?->payload ?? [];
@endphp
<header class="hero">
    <div>
        <p class="kicker">Operación hospitalaria</p>
        <h1>{{ OrderBoard::SERVICES[$service] }}<i>.</i></h1>
        <p class="sub">{{ $unit->name }}</p>
    </div>
    <a class="ghost" href="{{ $return }}">Volver al listado</a>
</header>
<section class="box icu-pad">
    <h2>{{ $draftOnly ? 'Borrador local' : ($draft ? 'Continuar solicitud' : 'Nueva solicitud') }}</h2>
    @if($patients->isEmpty())
        <p class="subtle">{{ $draft ? 'El paciente del borrador ya no está disponible en este hospital.' : 'Registra un paciente en el hospital para crear una solicitud.' }}</p>
        <a class="primary" href="{{ route('pediatric-icu.patients', ['unit' => $unit->id]) }}">Ir a pacientes</a>
    @else
        <p class="subtle">Registro interno del hospital. No se envía a proveedores externos.</p>
        <form method="post" action="{{ route('pediatric-icu.service.store', $params) }}">
            @csrf
            @if($draft)
                <input type="hidden" name="draft" value="{{ $draft->id }}">
                <input type="hidden" name="version" value="{{ old('version', $draft->version) }}">
            @endif
            <div class="icu-form-grid">
                <label class="icu-field">Paciente
                    <select name="patient_id" required>
                        @unless($draft)<option value="">Selecciona un paciente</option>@endunless
                        @foreach($patients as $patient)
                            <option value="{{ $patient->id }}" @selected($patientId == $patient->id)>
                                {{ $patient->full_name }} · {{ $patient->birth_date->format('d/m/Y') }}
                                @if($patient->platform_number) · {{ $patient->platform_number }} @endif
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="icu-field">Fecha y hora programadas
                    <input type="datetime-local" name="delivery_at" @required(!$draftOnly)
                           value="{{ old('delivery_at', $saved['delivery_at'] ?? '') }}">
                </label>
                <label class="icu-field icu-wide">Motivo de la solicitud
                    <textarea name="reason" rows="4" maxlength="1000" @required(!$draftOnly)
                              placeholder="Describe el servicio que necesitas">{{ old('reason', $saved['reason'] ?? '') }}</textarea>
                </label>
            </div>
            <div class="actions">
                <a href="{{ $return }}" class="ghost">Cancelar</a>
                @if($draftOnly)
                    <input type="hidden" name="save_draft" value="1">
                    <button class="primary" type="submit">Guardar borrador</button>
                @else
                    <button class="soft" type="submit" name="save_draft" value="1" formnovalidate>Guardar borrador</button>
                    <button class="primary" type="submit">Registrar solicitud</button>
                @endif
            </div>
        </form>
    @endif
</section>
@endsection
