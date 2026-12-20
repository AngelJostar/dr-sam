<strong>Revisión de MezclasPro: {{ ! $review['agent_completed'] ? 'No se pudo completar' : ([
    'blocked' => 'Hallazgos bloqueantes',
    'needs_review' => 'Requiere revisión profesional',
    'authorization_required' => 'Requiere autorización médica',
    'no_blockers' => 'Sin bloqueos reportados',
    'advisory' => 'Advertencias no bloqueantes',
][$review['status']] ?? 'Pendiente') }}</strong>
@foreach($review['findings'] as $finding)
    @continue(($finding['severity'] ?? null) === 'information' || ($finding['category'] ?? null) === 'compatibility_limitation')
    @if(filled($finding['message'] ?? null))<p>{{ $finding['message'] }}</p>@endif
    @if(filled($finding['suggestion'] ?? null))<p><strong>Recomendación:</strong> {{ $finding['suggestion'] }}</p>@endif
@endforeach
