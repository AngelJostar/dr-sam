<fieldset class="npt-quote-group" data-quote-group>
    <legend data-quote-group-title>Mezcla {{ (int) $groupIndex + 1 }}</legend>
    <div class="npt-quote-lines" data-quote-lines>
        @foreach($rows as $rowIndex => $row)
            @include('pediatric-icu.quote-mixture-row')
        @endforeach
    </div>
    <div class="npt-quote-actions">
        <button class="ghost" type="button" data-add-quote-row hidden>+ Agregar medicamento</button>
        <button class="ghost" type="button" data-remove-quote-group hidden>Quitar mezcla</button>
    </div>
</fieldset>
