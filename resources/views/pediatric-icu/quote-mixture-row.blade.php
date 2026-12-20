<div class="npt-quote-line" data-quote-line>
    <label class="icu-field" data-quote-native>Medicamento / presentación
        <select name="mixtures[{{ $groupIndex }}][items][{{ $rowIndex }}][key]" data-quote-key required>
            <option value="">Selecciona una presentación</option>
            @foreach($catalog['items'] as $key => $item)
                <option value="{{ $key }}" data-charge-by="{{ $item['charge_by'] }}" @selected(($row['key'] ?? null) === $key)>{{ $item['name'] }}</option>
            @endforeach
        </select>
    </label>
    <label class="icu-field" data-quote-search-label hidden>Buscar medicamento / presentación
        <input type="search" list="npt-quote-catalog" data-quote-search autocomplete="off" disabled>
        <small data-quote-charge></small>
    </label>
    <label class="icu-field">Cantidad indicada (mL)
        <input type="number" step="0.0001" min="0.0001" max="1000000" name="mixtures[{{ $groupIndex }}][items][{{ $rowIndex }}][quantity]" value="{{ $row['quantity'] ?? '' }}" data-quote-quantity required>
    </label>
    <button class="ghost" type="button" data-remove-quote-row hidden>Quitar</button>
</div>
