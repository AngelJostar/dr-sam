@extends('pediatric-icu.layout')
@section('content')
@if($unit)
    <div class="hero">
        <div><p class="kicker">Operación hospitalaria</p><h1>Pacientes<i>.</i></h1>
            <p class="sub">Pacientes activos menores de 18 años con fecha de nacimiento registrada en {{ $unit->name }}.</p>
        </div>
        @if($canWrite)<button class="primary" data-icu-open="new-patient">+ Nuevo paciente</button>@endif
    </div>
    <section class="box">
        <div class="sectionhead"><h2>Directorio pediátrico</h2>
            <form class="icu-filters">
                <input type="hidden" name="unit" value="{{ $unit->id }}">
                <input type="search" name="q" value="{{ request('q') }}" aria-label="Buscar paciente por nombre, registro o usuario Klini" placeholder="Nombre, registro o ID Klini">
                <button class="soft">Buscar</button>
            </form>
        </div>
        <div class="tablewrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Paciente</th>
                        <th scope="col">Registro</th>
                        <th scope="col">Nacimiento</th>
                        <th scope="col">Solicitudes</th>
                        <th scope="col">Usuario Klini</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($patients as $patient)
                    <tr><td>{{ $patient->full_name }}</td><td>{{ data_get($patient->metadata, 'registration') ?: $patient->platform_number }}</td>
                        <td>{{ $patient->birth_date->format('d/m/Y') }}</td>
                        <td class="cluster" data-drsam-table-filter-value="{{ data_get($patient->metadata, 'registration') ?: $patient->platform_number }}">
                            <a class="mini" href="{{ route('pediatric-icu.dashboard', ['unit' => $unit->id, 'patient' => $patient->id]) }}">Historial</a>
                            @if($canWrite)<a class="mini" href="{{ route('pediatric-icu.create', ['unit' => $unit->id, 'patient' => $patient->id]) }}">+ Solicitar nutrición</a>@endif
                            @if($canWrite && $unit->nptLinkId())<a class="mini" href="{{ route('pediatric-icu.quotes.create', ['unit' => $unit->id, 'patient' => $patient->id]) }}">+ Cotizar NPT</a>@endif
                        </td>
                        <td>{{ $patient->user?->klini_member_id ?? '—' }}</td>
                    </tr>
                @empty<tr><td colspan="5" class="icu-empty">No hay pacientes para esta selección.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        @include('pediatric-icu.pager', ['pages' => $patients])
    </section>
    @if($canWrite)@include('pediatric-icu.patient-form')@endif
@endif
@endsection
