@if($pages->hasPages())
    <div class="panel-foot">
        <span>Página {{ $pages->currentPage() }} de {{ $pages->lastPage() }}</span>
        <div class="cluster">
            @if($pages->previousPageUrl())<a class="mini" href="{{ $pages->previousPageUrl() }}">Anterior</a>@endif
            @if($pages->nextPageUrl())<a class="mini" href="{{ $pages->nextPageUrl() }}">Siguiente</a>@endif
        </div>
    </div>
@endif
