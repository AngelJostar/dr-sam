@php
 $draftId = $draft ? 'draft-edit-'.$draft->id : 'draft-'.$kind;
 $content = $draft?->content ?? [];
 $value = fn($key,$default='') => data_get($content,$key,$default);
@endphp
<dialog id="{{ $draftId }}" class="office-dialog wide"><form method="post" enctype="multipart/form-data" action="{{ $draft ? route('doctor.office.drafts.update',$draft) : route('doctor.office.drafts.store') }}" data-office-draft>
@csrf @if($draft)@method('PATCH')<input type="hidden" name="version" value="{{ $draft->version }}">@endif<input type="hidden" name="kind" value="{{ $kind }}">
<header><div><small>BORRADOR PRIVADO DEL EQUIPO</small><h2>{{ ['clinical'=>'Preparar nota clínica','prescriptions'=>'Preparar receta','services'=>'Solicitar servicio'][$kind] }}</h2></div><button type="button" data-office-close aria-label="Cerrar">×</button></header>
<div class="office-dialog-body"><div class="office-form-grid"><label>Consultorio<select name="clinic_id" required>@foreach($clinics as $clinic)<option value="{{ $clinic->id }}" @selected(($draft?->doctor_clinic_id ?? $office->clinic?->id)===$clinic->id)>{{ $clinic->name }}</option>@endforeach</select></label><label>Paciente<select name="patient_id" required><option value="">Seleccionar</option>@foreach($patients as $patient)<option value="{{ $patient->id }}" @selected($draft?->patient_id===$patient->id)>{{ $patient->full_name }}</option>@endforeach</select></label><label class="full">Título<input name="title" required maxlength="180" value="{{ $draft?->title }}"></label>
@if($kind==='services')
<label>Servicio integral<select name="service_id" required data-office-service><option value="">Seleccionar</option>@foreach($services as $service)<option value="{{ $service->id }}" @selected($draft?->service_id===$service->id)>{{ $service->name }}</option>@endforeach</select></label><label>Formato<select name="service_format_id" required data-office-format><option value="">Seleccionar</option>@foreach($services as $service)@foreach($service->formats as $format)<option value="{{ $format->id }}" data-service="{{ $service->id }}" data-type="{{ $format->key==='npt-request'?'npt':($format->key==='oncology-request'?'chemo':'clinical_labs') }}" @selected($draft?->service_format_id===$format->id)>{{ $format->name }}</option>@endforeach
@endforeach</select></label>
<label>Proveedor<select name="content[provider_id]"><option value="">Asignación operativa habitual</option>@foreach($providers ?? [] as $provider)<option value="{{ $provider->id }}" data-provider-type="{{ $provider->provider_type }}" @selected((string)$value('provider_id')===(string)$provider->id)>{{ $provider->name }}</option>@endforeach</select></label><label>Fecha requerida<input type="datetime-local" name="content[required_at]" value="{{ $value('required_at') }}"></label>
@endif
@if($kind==='prescriptions')<label>Fecha de emisión<input type="date" name="content[issued_at]" value="{{ $value('issued_at',now()->toDateString()) }}" required></label>@endif
@if($kind!=='clinical')<label class="full">Diagnóstico<textarea name="content[diagnosis]" maxlength="2000" required>{{ $value('diagnosis') }}</textarea></label>@endif
<label class="full">{{ $kind==='clinical'?'Nota clínica / signos vitales':'Indicaciones y observaciones' }}<textarea name="content[{{ $kind==='clinical'?'summary':'notes' }}]" maxlength="5000" rows="4" @required($kind==='clinical')>{{ $value($kind==='clinical'?'summary':'notes') }}</textarea></label>
</div>
@if($kind==='prescriptions')<fieldset><legend>Medicamentos</legend><div data-office-rx-items>@foreach($value('items',[[]]) as $i=>$item)<div class="office-rx-item office-form-grid" data-office-rx-item>@foreach(['medication_name'=>'Medicamento','dose'=>'Dosis','route'=>'Vía','frequency'=>'Frecuencia','duration'=>'Duración','quantity'=>'Cantidad','instructions'=>'Indicaciones'] as $key=>$label)<label>{{ $label }}<input name="content[items][{{ $i }}][{{ $key }}]" value="{{ $item[$key] ?? ($key==='quantity'?1:'') }}" @required(in_array($key,['medication_name','quantity'])) @if($key==='quantity')type="number" min="1" max="999"@endif></label>@endforeach<button type="button" class="office-link" data-office-remove-rx>Quitar medicamento</button></div>@endforeach</div><button type="button" class="office-button" data-office-add-rx>＋ Agregar medicamento</button></fieldset>@endif
@if($kind==='services')
<fieldset data-office-specialized="npt" disabled hidden>
@include('doctor.partials.specialized-request-fields',['requestType'=>'npt'])
</fieldset>
<fieldset data-office-specialized="chemo" disabled hidden><legend>Solicitud de mezcla oncológica</legend><div class="office-form-grid">
@foreach(['floor'=>'Piso','bed'=>'Cama','patient_identifier'=>'Registro del paciente','weight'=>'Peso (kg)','height'=>'Talla (cm)','birth_date'=>'Fecha de nacimiento','allergies'=>'Alergias'] as $key=>$label)<label>{{ $label }}<input name="oncology[{{ $key }}]" value="{{ $value('oncology.'.$key) }}" @if($key==='birth_date')type="date"@endif @required($key!=='allergies')></label>@endforeach
<label>Sexo<select name="oncology[sex]"><option>Femenino</option><option @selected($value('oncology.sex')==='Masculino')>Masculino</option></select></label>
<input type="hidden" name="oncology[doctor_name]" value="{{ $doctor->full_name }}"><input type="hidden" name="oncology[professional_license]" value="{{ $doctor->professional_license }}"><input type="hidden" name="integration_catalog_version" value="{{ $cbtaCatalogVersions['oncology'] ?? '' }}">
</div>@if($cbtaCatalogError ?? null)<p role="alert">{{ $cbtaCatalogError }}</p>@endif
@include('doctor.partials.oncology-mixtures-fields',['catalogItems'=>$cbtaCatalogs['oncology'] ?? [],'infusors'=>$cbtaCatalogOptions['oncology_infusors'] ?? [],'existingClinicalFormat'=>$value('oncology',[])])
</fieldset>
@endif
<label>Documento adjunto<input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png"><small>PDF, JPG o PNG; máximo 5 MB. {{ $draft?->attachment ? 'Adjunto actual: '.$draft->attachment['name'] : '' }}</small></label>
<p class="office-hint">Guardar cambios invalida cualquier autorización anterior. El paciente no verá este borrador.</p>
<script type="application/json" data-office-saved-content>{!! json_encode($content, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
</div><footer><button type="button" class="office-button" data-office-close>Cancelar</button><button class="office-button" name="submit" value="0">Guardar borrador</button><button class="office-button primary" name="submit" value="1">Solicitar autorización</button></footer>
</form></dialog>
