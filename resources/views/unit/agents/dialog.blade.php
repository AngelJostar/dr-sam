<dialog id="unit-agents" aria-labelledby="unit-agents-title"
        data-url="{{ route('unit.dashboard', ['unit' => $unit->id, 'section' => 'agents', 'popup' => 1], false) }}"
        @if ($openAgentCenter) data-open-on-load @endif>
  <header>
    <div>
      <h2 id="unit-agents-title">Centro de agentes</h2>
      <p>{{ $unit->name }}</p>
    </div>
    <button type="button" aria-label="Cerrar centro de agentes" data-agents-close autofocus>&times;</button>
  </header>
  <div class="unit-agents-body">
    <div data-agents-status hidden>
      <p role="status"></p>
      <button type="button" data-agents-retry hidden>Reintentar</button>
    </div>
    <div data-agents-content>
      @if ($openAgentCenter)
        @include('unit.agents.workspace')
      @endif
    </div>
  </div>
</dialog>

@unless ($openAgentCenter)
  @push('styles')
    <link rel="stylesheet" href="{{ asset('css/unit-agents.css') }}?v={{ filemtime(public_path('css/unit-agents.css')) }}">
  @endpush
  @push('scripts')
    <script src="{{ asset('js/unit-agents.js') }}?v={{ filemtime(public_path('js/unit-agents.js')) }}" defer></script>
  @endpush
@endunless
