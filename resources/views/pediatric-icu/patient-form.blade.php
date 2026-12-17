<dialog class="icu-dialog" id="new-patient" aria-labelledby="new-patient-title" @if(old('patient_form')) data-icu-auto @endif>
    <div class="dialog-head"><div><h2 id="new-patient-title">Nuevo paciente</h2><p>{{ $unit->name }}</p></div>
        <button class="icon-button" type="button" data-icu-close aria-label="Cerrar">×</button>
    </div>
    <form class="dialog-body" action="{{ route('pediatric-icu.patients.store', ['unit' => $unit->id]) }}" method="post">
        @csrf
        <input type="hidden" name="patient_form" value="1">
        @if($offline ?? false)<input type="hidden" name="local_draft" value="1">@endif
        <input type="hidden" name="mode" value="{{ ($quotation ?? false) ? 'quote' : 'order' }}">
        <div class="icu-form-grid">
            <label class="icu-field">Nombre(s) *<input name="first_name" required maxlength="90" value="{{ old('first_name') }}"></label>
            <label class="icu-field">Apellidos *<input name="last_name" required maxlength="120" value="{{ old('last_name') }}"></label>
            <label class="icu-field">Fecha de nacimiento *<input type="date" required name="birth_date" min="{{ today()->subYears(18)->addDay()->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('birth_date') }}"></label>
            <label class="icu-field">Sexo<select name="sex"><option value="">Sin especificar</option>
                @foreach(['female' => 'Femenino', 'male' => 'Masculino', 'other' => 'Otro'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('sex') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label class="icu-field">Registro hospitalario<input name="registration" maxlength="100" value="{{ old('registration') }}"></label>
        </div>
        <div class="actions"><button class="ghost" type="button" data-icu-close>Cancelar</button><button class="primary">Guardar y continuar</button></div>
    </form>
</dialog>
