@php($nutrition = $payload['clinical_format'] ?? [])
<section class="operational-request-detail-section">
    <h3>Nutrición parenteral pediátrica</h3>
    @if(!empty($payload['adjustment_hold']))
        <p role="alert">La solicitud está retenida por un ajuste. Las autorizaciones están bloqueadas.</p>
    @endif
    <dl class="operational-request-detail-grid">
        @foreach(['birth_date' => 'Nacimiento', 'weight' => 'Peso (kg)', 'route' => 'Vía', 'infusion_hours' => 'Duración (h)',
            'infusion_rate' => 'Velocidad (mL/h)', 'infusion_set' => 'Equipo de infusión', 'overfill' => 'Sobrellenado (mL)',
            'professional_license' => 'Cédula', 'delivery_at' => 'Entrega', 'bed' => 'Cama o cuna', 'floor' => 'Piso'] as $name => $label)
            @if(filled($nutrition[$name] ?? null))<div><dt>{{ $label }}</dt><dd>{{ $nutrition[$name] }}</dd></div>@endif
        @endforeach
    </dl>
    <div class="operational-native-table-scroll">
        <table class="operational-native-table"><thead><tr><th>Componente</th><th>Cantidad</th><th>Unidad</th></tr></thead>
            <tbody>
                @foreach($nutrition['products'] ?? [] as $component)
                    <tr><td>{{ $component['name'] }}</td><td>{{ $component['quantity'] }}</td><td>{{ $component['unit'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
