@php
    $directories = [
        'doctors' => ['Buscar médico', 'Administrar médicos', 'Sin médicos adscritos.'],
        'specialties' => ['Buscar especialidad', 'Ver catálogo institucional', 'Sin especialidades disponibles.'],
        'patients' => ['Buscar por nombre o expediente', 'Ver catálogo de pacientes', 'Sin pacientes vinculados a esta unidad.'],
    ];
    $initials = function (?string $name): string {
        $words = preg_split('/\s+/u', trim(preg_replace('/^Dra?\.?\s+/iu', '', trim($name ?? ''))), -1, PREG_SPLIT_NO_EMPTY);
        $surname = count($words) >= 4 ? $words[count($words) - 2] : ($words[1] ?? '');
        return mb_strtoupper(mb_substr($words[0] ?? '', 0, 1).mb_substr($surname, 0, 1)) ?: '–';
    };
    $statusTone = fn (?string $status) => match ($status) {
        'active', 'available', 'completed', 'delivered' => 'mint',
        'pending', 'requested' => 'amber',
        'cancelled', 'canceled', 'rejected' => 'red',
        default => 'gray',
    };
    $shortDate = fn ($date) => $date?->copy()->locale('es')->isoFormat('D MMM YYYY · HH:mm');
@endphp

@foreach (array_intersect_key($directories, $consultationMenu) as $key => [$searchLabel, $action, $emptyMessage])
    @php
        $catalogUrl = route('unit.dashboard', ['unit' => $unit->id, 'section' => $key]);
    @endphp
    <section class="ce-view ce-directory" data-unit-consultation-view="{{ $key }}" data-ce-directory hidden>
        <header class="ce-toolbar">
            <h2>{{ $consultationMenu[$key][0] }}</h2>
            <div class="ce-tools">
                <label class="ce-search">
                    @include('unit.consultation.icon', ['icon' => 'search'])
                    <input type="search" placeholder="{{ $searchLabel }}" aria-label="{{ $searchLabel }}" data-ce-search>
                </label>
                @if ($key === 'patients')
                    <button type="button" class="ce-pill" data-ce-filters aria-controls="ce-patient-filters-{{ $contract->id }}" aria-expanded="false">
                        @include('unit.consultation.icon', ['icon' => 'filters'])
                        Filtros <span data-ce-count hidden></span>
                    </button>
                @endif
                <a class="ce-link" href="{{ $catalogUrl }}">
                    {{ $action }} @include('unit.consultation.icon', ['icon' => 'external'])
                </a>
            </div>
        </header>
        @include('unit.consultation.'.$key)
        <p class="ce-empty" role="status" data-ce-empty hidden>{{ $emptyMessage }}</p>
    </section>
@endforeach
