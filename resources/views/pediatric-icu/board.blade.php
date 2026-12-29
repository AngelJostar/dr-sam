@extends('pediatric-icu.layout')

@section('content')
@if($unit)
    @php
        $icons = [
            'clock' => 'M12 6v6l4 2 M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0',
            'flask' => 'M9 3h6M10 3v6l-7 10q-1 2 2 2h14q3 0 2-2L14 9V3 M7 14h10',
            'check' => 'M8 12l3 3 5-6 M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0',
            'cross' => 'M9 9l6 6m0-6-6 6 M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0',
            'user-check' => 'M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M16 9l2 2 4-4',
            'user-minus' => 'M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M16 9h6',
        ];
    @endphp
    <header class="hero">
        <div>
            <p class="kicker">Operación hospitalaria</p>
            <h1>{{ $title }}<i>.</i></h1>
            <p class="sub">{{ $subtitle }}</p>
        </div>
        @hasSection('board-actions')
            <div class="cluster">@yield('board-actions')</div>
        @endif
    </header>
    <div class="cards">
        @foreach($stats as $stat)
            @if(isset($stat['url']))
                <a class="sitecard icu-stat" href="{{ $stat['url'] }}" @if($stat['active'] ?? false) aria-current="true" @endif>
            @else
                <article class="sitecard icu-stat">
            @endif
                @if(isset($icons[$stat['icon']]))
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$stat['icon']] }}"/></svg>
                @else
                    <x-klini-icon :name="$stat['icon']"/>
                @endif
                <span>{{ $stat['label'] }}<strong @if(isset($stat['liveKey'])) data-icu-live-count="{{ $stat['liveKey'] }}" @endif>{{ $stat['value'] }}</strong></span>
            @if(isset($stat['url']))</a>@else</article>@endif
        @endforeach
    </div>
    @yield('before-tabs')
    <nav class="icu-order-tabs no-print" aria-label="{{ $tabLabel }}">
        @foreach($tabs as $key => $label)
            <a href="{{ route('pediatric-icu.'.$section, $base + [$tabParam => $key] + ($tabFilters ?? [])) }}"
               @if($activeTab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="box icu-order-panel" aria-labelledby="icu-board-title" @isset($liveUrl) data-icu-live-board="{{ $liveUrl }}" @endisset>
        <div class="icu-order-toolbar">
            <h2 id="icu-board-title">{{ $panelTitle }} <small @isset($liveUrl) data-icu-live-total @endisset>{{ $liveTotal ?? $rows->total() }}</small></h2>
            @yield('board-filters')
            @yield('board-export')
        </div>
        <div class="tablewrap icu-orders-wrap">
            <table @class(['icu-orders', 'icu-requests' => $section === 'dashboard']) aria-label="{{ $tableLabel ?? $panelTitle }}" data-drsam-table-filter-empty>
                <thead>
                    <tr>
                        @foreach($columns as $column)<th scope="col">{{ $column }}</th>@endforeach
                    </tr>
                </thead>
                <tbody @isset($liveUrl) data-icu-live-rows @endisset>
                @if(isset($liveUrl))
                    @yield('board-rows')
                @elseif($rows->isEmpty())
                    <tr>
                        <td colspan="{{ count($columns) }}">
                            <div class="icu-orders-empty">
                                <x-klini-icon :name="$emptyIcon"/>
                                <strong>{{ $emptyMessage }}</strong>
                            </div>
                        </td>
                    </tr>
                @else
                    @yield('board-rows')
                @endif
                </tbody>
            </table>
        </div>
        @isset($liveUrl)
            <div data-icu-live-pager>@include('pediatric-icu.pager', ['pages' => $rows])</div>
        @else
            @include('pediatric-icu.pager', ['pages' => $rows])
        @endisset
        @yield('board-footer')
    </section>
    @yield('after-board')
@endif
@endsection
