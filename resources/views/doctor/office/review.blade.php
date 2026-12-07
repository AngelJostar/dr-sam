<dialog id="review-{{ $draft->id }}" class="office-dialog wide"><header><div><small>{{ $labels[$draft->status] }} · Versión {{ $draft->version }}</small><h2>{{ $draft->title }}</h2></div><button type="button" data-office-close aria-label="Cerrar">×</button></header><div class="office-dialog-body">
<p><strong>Paciente:</strong> {{ $draft->patient?->full_name }}<br><strong>Preparó:</strong> {{ $draft->author?->name }}<br><strong>Médico responsable:</strong> {{ $doctor->full_name }}</p>
@if($draft->format)<p><strong>Formato:</strong> {{ $draft->format->name }}</p>@endif
<dl class="office-document">@foreach(\Illuminate\Support\Arr::dot($draft->content) as $key=>$value)<div><dt>{{ str_replace(['_', '.'], ' ', $key) }}</dt><dd>{{ is_scalar($value) ? $value : '' }}</dd></div>@endforeach</dl>
@if($draft->corrections)<p class="office-hint"><strong>Correcciones:</strong> {{ $draft->corrections }}</p>@endif
@if($draft->attachment && $office->can($draft->kind.'.download'))<a class="office-button" href="{{ route('doctor.office.drafts.attachment',$draft) }}">Descargar adjunto</a>@endif
</div><footer>
@if($draft->status!=='sent' && $office->can($draft->kind.'.prepare'))<button type="button" class="office-button" data-office-open="draft-edit-{{ $draft->id }}">Editar borrador</button>@endif
@if(in_array($draft->status,['draft','returned']) && $office->can($draft->kind.'.prepare'))<form method="post" action="{{ route('doctor.office.drafts.transition',$draft) }}">@csrf<input type="hidden" name="version" value="{{ $draft->version }}"><button class="office-button primary" name="action" value="submit">Solicitar autorización</button></form>@endif
@if((int)$doctor->user_id===(int)auth()->id() && in_array($draft->status,['submitted','approved']))
<form method="post" action="{{ route('doctor.office.drafts.transition',$draft) }}">@csrf<input type="hidden" name="version" value="{{ $draft->version }}"><label>Correcciones<input name="corrections" required maxlength="3000"></label><button class="office-button" name="action" value="return">Devolver</button></form>
@if($draft->status==='submitted')<form method="post" action="{{ route('doctor.office.drafts.transition',$draft) }}">@csrf<input type="hidden" name="version" value="{{ $draft->version }}"><button class="office-button primary" name="action" value="approve">Autorizar esta versión</button></form>@endif
@endif
@if($draft->status==='approved' && $office->can($draft->kind.'.send'))<form method="post" action="{{ route('doctor.office.drafts.transition',$draft) }}">@csrf<input type="hidden" name="version" value="{{ $draft->version }}"><button class="office-button primary" name="action" value="send">Publicar / enviar</button></form>@endif
</footer></dialog>
