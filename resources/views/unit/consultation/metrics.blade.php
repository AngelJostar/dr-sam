<div class="ce-stats" style="--cols:{{ count($metrics) }}" @isset($metricsLabel) role="group" aria-label="{{ $metricsLabel }}" @endisset>
    @foreach ($metrics as $index => [$tone, $symbol, $label, $value])
        <div class="ce-stat" data-tone="{{ $tone }}">
            @include('unit.consultation.icon', ['icon' => $symbol])
            <div>
                <small>{{ $label }}</small>
                <strong>{{ $value }}</strong>
                @isset($metrics[$index][4])
                    <span>{{ $metrics[$index][4] }}</span>
                @endisset
            </div>
        </div>
    @endforeach
</div>
