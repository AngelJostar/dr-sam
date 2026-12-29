@forelse ($quotes as $quote)
  <tr>
    <td>{{ $quote->folio }}</td>
    <td class="name">{{ $quote->patient?->full_name ?? 'Sin registro' }}</td>
    <td>{{ $quote->created_at->format('d/m/Y H:i') }}</td>
    <td><span @class(['icu-order-badge', 'is-pending' => $quote->status === 'pending',
        'is-approved' => $quote->status === 'approved', 'is-rejected' => $quote->status === 'rejected',
        'is-progress' => $quote->status === 'converted'])>{{ $states[$quote->status] }}</span></td>
    <td class="range">{{ $quote->amountLabel() }}</td>
    <td data-drsam-table-filter-value="{{ $quote->folio }}">
      <a class="icu-order-view" href="{{ route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $quote]) }}"
         aria-label="Ver cotización {{ $quote->folio }}">Ver detalle</a>
    </td>
  </tr>
@empty
  <tr><td colspan="6">
    <div class="icu-orders-empty">
      <x-klini-icon name="admin-subscription"/>
      <strong>{{ array_filter($filters) ? 'No hay cotizaciones con estos filtros.' : 'Todavía no hay cotizaciones en este hospital.' }}</strong>
    </div>
  </td></tr>
@endforelse
