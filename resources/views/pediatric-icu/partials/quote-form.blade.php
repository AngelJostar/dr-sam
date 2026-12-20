@if(empty($catalog['products']))
    <p class="icu-offline" role="status">{{ $catalogError }}</p>
@else
    <form class="npt-quote-form" method="post" action="{{ route('pediatric-icu.quotes.store', ['unit' => $unit->id]) }}"
          data-npt-quote data-preview-url="{{ route('pediatric-icu.quotes.preview', ['unit' => $unit->id]) }}" data-submission-id="{{ $submissionId }}">
        @csrf
        <div class="npt-quote-header">
            <div><span>Institución</span><strong data-quote-institution>{{ $unit->institution?->name ?? 'Sin institución registrada en Klini' }}</strong></div>
            <div><span>Hospital</span><strong data-quote-hospital>{{ $unit->name }}</strong></div>
            <div><span>Cobro según lista de MezclasPro</span><strong>{{ $billing }}</strong></div>
            <div><span>Vendedor</span><strong>Lo asigna MezclasPro</strong></div>
        </div>
        <ol class="npt-quote-steps" aria-label="Pasos de la cotización">
            <li data-quote-step aria-current="step">1. Receta</li><li data-quote-step>2. Presentaciones</li><li data-quote-step>3. Vista previa</li>
        </ol>
        <section data-quote-capture>
            <h2 tabindex="-1">Captura la receta o solicitud de mezcla</h2>
            <p>Busca el medicamento genérico y captura el volumen indicado en la receta. Elegirás la presentación en el siguiente paso.</p>
            <div data-quote-groups></div>
            <button class="ghost" type="button" data-add-quote-group>+ Agregar mezcla</button>
        </section>
        <section data-quote-detail hidden>
            <h2 tabindex="-1">Desglose de medicamentos y datos del paciente</h2>
            <p>Busca y elige las presentaciones de cada mezcla e indica la cantidad de cada una. Los precios y cargos vienen de MezclasPro.</p>
            <div data-quote-presentations></div>
            <div class="npt-quote-actions"><button class="ghost" type="button" data-add-quote-group-detail>+ Agregar mezcla</button></div>
            <p class="npt-quote-total" data-quote-grand-total hidden></p>
            <h3>Datos del paciente</h3>
            <div class="icu-form-grid">
                <label class="icu-field">Paciente (opcional)
                    <select name="patient_id" data-quote-patient><option value="">Sin paciente asignado</option>
                        @foreach($patients as $patient)
                            <option value="{{ $patient->id }}" data-name="{{ $patient->first_name ?: $patient->full_name }}"
                                    data-surnames="{{ $patient->first_name ? $patient->last_name : '' }}" data-platform="{{ $patient->platform_number }}"
                                    @selected($initialPatientId === $patient->id)>{{ $patient->full_name }}{{ $patient->platform_number ? ' · '.$patient->platform_number : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="icu-field">Nombre<input data-quote-patient-name readonly placeholder="Sin paciente seleccionado"></label>
                <label class="icu-field">Apellidos<input data-quote-patient-surnames readonly placeholder="No registrados por separado"></label>
                <label class="icu-field">ID de la plataforma<input data-quote-patient-platform readonly></label>
                <label class="icu-field">Observaciones (opcionales)<textarea name="observations" maxlength="500" rows="2" data-quote-observations></textarea></label>
            </div>
            <p class="npt-quote-note">Los datos del paciente y las observaciones se guardan en Klini y se envían con la cotización a MezclasPro.</p>
        </section>
        <section data-quote-preview hidden>
            <h2 tabindex="-1">Vista previa de la cotización</h2>
            <article class="npt-quote-document" aria-label="Cotización preliminar">
                <header><div><p class="kicker">Cotización NPT · MezclasPro</p><h3>{{ $unit->name }}</h3><p>{{ $unit->institution?->name }}</p></div>
                    <div><time data-quote-date></time><p>Moneda: MXN</p></div></header>
                <p data-quote-recipient hidden></p>
                <div data-quote-preview-lines></div>
                <dl class="npt-quote-totals">
                    <div><dt>Subtotal</dt><dd data-quote-subtotal></dd></div>
                    <div><dt>IVA</dt><dd data-quote-iva></dd></div>
                    <div><dt>Total cotizado</dt><dd data-quote-total></dd></div>
                </dl>
                <p data-quote-words hidden></p>
                <p data-quote-preview-observations hidden></p>
                <p class="npt-quote-note">Vigencia, condiciones de pago y entrega: por confirmar en MezclasPro. Al enviar no se autoriza la cotización ni se genera un pedido.</p>
            </article>
        </section>
        <p role="alert" class="icu-offline" data-quote-error hidden></p>
        <p role="status" aria-live="polite" class="npt-quote-note" data-quote-status></p>
        <div class="npt-quote-footer">
            <button class="ghost" type="button" data-quote-back hidden>Atrás</button>
            <button class="primary" type="button" data-quote-next disabled>Continuar</button>
            <button class="primary" type="submit" data-quote-send hidden disabled>Enviar a MezclasPro</button>
        </div>
        <script type="application/json" data-quote-catalog>@json($catalog['products'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)</script>
        <noscript><p>Activa JavaScript para revisar y enviar la cotización.</p></noscript>
    </form>
@endif
