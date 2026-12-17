@extends('pediatric-icu.layout')
@section('content')
@php
    $format = $quote?->payload['clinical_format'] ?? $draft?->payload ?? [];
    $field = fn ($key, $default = '') => old($key, $format[$key] ?? $default);
    $patientId = old('patient_id', $quote?->patient_id ?? $draft?->patient_id ?? request('patient'));
    $return = route('pediatric-icu.'.($quotation || $quote ? 'quotes' : 'dashboard'), ['unit' => $unit->id]);
    $title = $offline ? 'Borrador de '.($quotation ? 'cotización' : 'solicitud') : ($quotation ? 'Nueva cotización' : 'Nueva solicitud');
    $changed = $draft && $catalog['version'] !== ($format['catalog_version'] ?? null);
    $rows = $changed ? old('products', [[]]) : $field('products', [[]]);
    $minimum = now()->addMinutes(210)->ceilMinute()->format('Y-m-d\TH:i');
@endphp
<header class="hero">
    <div><p class="kicker">Operación hospitalaria</p><h1>Nutrición parenteral<i>.</i></h1><p class="sub">{{ $unit->name }}</p></div>
    <a class="ghost" href="{{ $return }}">Volver al listado</a>
</header>
<button type="button" class="primary" data-icu-open="nutrition-form">{{ $title }}</button>
<dialog class="icu-dialog icu-large" id="nutrition-form" data-icu-auto aria-labelledby="new-title">
    <div class="dialog-head">
        <div><h2 id="new-title">{{ $title }} · NPT pediátrica</h2><p>{{ $unit->name }} @if($quote) · {{ $quote->folio }} @endif</p></div>
        <a class="icon-button" href="{{ $return }}" aria-label="Cerrar">×</a>
    </div>
    <form class="dialog-body" method="post" action="{{ route('pediatric-icu.store', ['unit' => $unit->id]) }}" data-icu-form>
        @csrf
        <input type="hidden" name="mode" value="{{ $quotation ? 'quote' : 'order' }}">
        <input type="hidden" name="catalog_version" value="{{ $catalog['version'] }}">
        @if($draft)
            <input type="hidden" name="draft" value="{{ $draft->id }}">
            <input type="hidden" name="version" value="{{ $draft->version }}">
        @endif
        @if($offline)
            <p class="icu-offline" role="status">{{ request()->boolean('local_draft') ? 'Captura sin conexión a la central.' : 'La central no devolvió un catálogo disponible.' }} Puedes guardar un borrador privado con el catálogo local. Para enviarlo, vuelve a abrirlo cuando haya conexión y verifica cada componente.</p>
        @endif
        @if($quote)
            <input type="hidden" name="quote" value="{{ $quote->id }}">
            <p>La cotización está autorizada. Solo puedes cambiar la entrega programada.</p>
        @endif
        <div class="sectionhead">
            <h2>Paciente y servicio</h2>
            @unless($quote || $draft)<button type="button" class="mini" data-icu-open="new-patient">+ Nuevo paciente</button>@endunless
        </div>
        <div class="icu-form-grid">
            <label class="icu-field icu-wide">Paciente *
                <select name="patient_id" required data-icu-patient>
                    <option value="">Seleccionar paciente del hospital</option>
                    @foreach($patients as $patient)
                        <option value="{{ $patient->id }}" @selected((string) $patientId === (string) $patient->id)
                            data-registration="{{ data_get($patient->metadata, 'registration') }}"
                            data-birth="{{ $patient->birth_date->format('d/m/Y') }}"
                            data-sex="{{ ['female'=>'Femenino', 'male'=>'Masculino', 'other'=>'Otro'][$patient->sex] ?? $patient->sex }}">
                            {{ $patient->full_name }} · {{ $patient->birth_date->format('d/m/Y') }} · {{ $patient->platform_number }}
                        </option>
                    @endforeach
                </select>
                <small data-icu-demographics></small>
            </label>
            <label class="icu-field">Servicio *<input required name="clinical_service" value="{{ $field('clinical_service', 'UCI Pediátrica') }}" maxlength="180"></label>
            <label class="icu-field">Registro hospitalario<input name="registration" value="{{ $field('registration') }}" maxlength="120"></label>
            <label class="icu-field">Cama o cuna<input name="bed" value="{{ $field('bed') }}" maxlength="80"></label>
            <label class="icu-field">Piso<input name="floor" value="{{ $field('floor') }}" maxlength="80"></label>
            <label class="icu-field">Peso en kg *<input type="number" required name="weight" min="0.001" step="0.001" max="500" value="{{ $field('weight') }}"></label>
            <label class="icu-field">Diagnóstico<input name="diagnosis" maxlength="255" value="{{ $field('diagnosis') }}"></label>
        </div>
        <h3>Administración de la mezcla</h3>
        <div class="icu-form-grid">
            <label class="icu-field">Vía de administración *
                <select name="route" required><option value="">Seleccionar</option>
                    <option value="Central" @selected($field('route') === 'Central')>Central</option>
                    <option value="Periferica" @selected($field('route') === 'Periferica')>Periférica</option>
                </select>
            </label>
            <label class="icu-field">Equipo de infusión *
                <select name="infusion_set" required><option value="">Seleccionar</option>
                    <option value="Si" @selected($field('infusion_set') === 'Si')>Sí</option>
                    <option value="No" @selected($field('infusion_set') === 'No')>No</option>
                </select>
            </label>
            <label class="icu-field">Tiempo de infusión (h)<input type="number" name="infusion_hours" step="0.0001" min="0.0001" value="{{ $field('infusion_hours') }}"></label>
            <label class="icu-field">Velocidad (mL/h)<input type="number" name="infusion_rate" step="0.0001" min="0.0001" value="{{ $field('infusion_rate') }}"></label>
            <label class="icu-field">Sobrellenado (mL)<input type="number" name="overfill" min="0" step="0.0001" value="{{ $field('overfill') }}"></label>
            <label class="icu-field">Volumen total (mL) *<input type="number" name="total_volume" required min="0.0001" step="0.0001" value="{{ $field('total_volume') }}"></label>
        </div>
        <p>Indica el tiempo de infusión o la velocidad. Captura las cantidades de la prescripción médica. El equipo clínico debe verificar la indicación pediátrica y los volúmenes. El sistema no convierte cantidades por kg a mL.</p>
        <div class="sectionhead"><h2>Componentes</h2>
            @if($catalog['items'] && ! $quote)<button type="button" class="mini" data-add-line>+ Agregar componente</button>@endif
        </div>
        @if($changed)
            <p>El catálogo cambió. Selecciona de nuevo los componentes de la prescripción. El borrador anterior indicaba</p>
            <ul>@foreach($format['products'] as $product)
                <li>{{ $product['name'] }} · {{ $product['quantity'] }} {{ $product['unit'] }}</li>
            @endforeach</ul>
        @endif
        @if(!$catalog['items'])
            <p role="alert">El catálogo de la central no está disponible para este hospital. No es posible continuar.</p>
        @else
            @unless($unit->cbta_external_code)
                <p>Catálogo local de Klini. Esta unidad aún no está vinculada a una central externa. La solicitud quedará registrada únicamente en Klini.</p>
            @endunless
            <div data-products>
                @foreach($rows as $row)
                    <div class="icu-component">
                        <label class="icu-field">Componente *
                            <select required name="products[{{ $loop->index }}][key]" data-component>
                                <option value="">Seleccionar componente</option>
                                @foreach(collect($catalog['items'])->groupBy('group', true) as $group => $options)
                                    <optgroup label="{{ $group }}">
                                        @foreach($options as $key => $item)
                                            <option value="{{ $key }}" data-units="{{ implode('|', $item['units']) }}" @selected(($row['key'] ?? '') === $key)>{{ $item['name'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </label>
                        <label class="icu-field">Cantidad *<input type="number" required min="0.0001" step="0.0001" name="products[{{ $loop->index }}][quantity]" value="{{ $row['quantity'] ?? '' }}"></label>
                        <label class="icu-field">Unidad *<select name="products[{{ $loop->index }}][unit]" data-measure required><option value="{{ $row['unit'] ?? 'ml' }}">{{ $row['unit'] ?? 'mL' }}</option></select></label>
                        @unless($quote)<button class="icon-button" type="button" data-remove-line aria-label="Quitar componente">×</button>@endunless
                    </div>
                @endforeach
            </div>
        @endif
        <h3>Responsable y entrega</h3>
        <div class="icu-form-grid">
            <label class="icu-field">Médico responsable *<input name="doctor_name" required maxlength="150" value="{{ $field('doctor_name') }}"></label>
            <label class="icu-field">Cédula profesional *<input name="professional_license" required maxlength="50" value="{{ $field('professional_license') }}"></label>
            <label class="icu-field">Entrega programada *<input type="datetime-local" name="delivery_at" required min="{{ $minimum }}" value="{{ $field('delivery_at') }}"><small>Anticipación mínima de 3 h 30 min.</small></label>
            <label class="icu-field">Observaciones<textarea name="notes" rows="2" maxlength="500">{{ $field('notes') }}</textarea></label>
        </div>
        @error('duplicate')
            <label class="check"><input type="checkbox" name="confirm_duplicate" value="1" required> Revisé el historial y confirmo otra nutrición para la misma fecha.</label>
        @enderror
        <div class="actions">
            <a class="ghost" href="{{ $return }}">Cancelar</a>
            @unless($quote)
                <button class="{{ $offline ? 'primary' : 'soft' }}" name="save_draft" value="1" @disabled(!$patients->count())>Guardar borrador</button>
            @endunless
            @unless($offline)
                <button class="primary" @disabled(!$catalog['items'] || !$patients->count())>{{ $quotation ? 'Solicitar cotización' : 'Registrar solicitud' }}</button>
            @endunless
        </div>
    </form>
</dialog>
@unless($quote)@include('pediatric-icu.patient-form')@endunless
@endsection
