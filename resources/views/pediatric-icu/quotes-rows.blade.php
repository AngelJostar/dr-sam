@forelse ($quotes as $quote)
  <tr>
    <td>{{ $quote->folio }}</td>
    <td class="name">{{ $quote->patient?->full_name ?? 'Sin registro' }}</td>
    <td>{{ $quote->created_at->format('d/m/Y H:i') }}</td>
    <td><span @class(['status', 's1' => $quote->status === 'pending', 's2' => $quote->status === 'rejected'])>{{ $states[$quote->status] }}</span></td>
    <td class="range">{{ $quote->amountLabel() }}</td>
    <td data-drsam-table-filter-value="{{ $quote->folio }}">
      <a class="textbtn" href="{{ route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $quote]) }}"
         aria-label="Ver cotización {{ $quote->folio }}">Ver detalle →</a>
    </td>
  </tr>
@empty
  <tr><td class="empty" colspan="6">{{ array_filter($filters) ? 'No hay cotizaciones con estos filtros.' : 'Todavía no hay cotizaciones en este hospital.' }}</td></tr>
@endforelse
