@php
    $methodLabels = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'mixto' => 'Mixto'];
@endphp
@forelse($sales as $sale)
<tr class="hover:bg-slate-50 {{ $sale->isCancelled() ? 'bg-red-50/40' : '' }}">
    <td class="px-4 py-3 text-sm font-medium">
        <a href="{{ route('sales.show', $sale) }}" class="text-cyan-700 hover:text-cyan-900 underline underline-offset-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-cyan-600" aria-label="Ver detalle de venta #{{ $sale->id }}">#{{ $sale->id }}</a>
    </td>
    <td class="px-4 py-3 text-sm text-slate-600 whitespace-nowrap">{{ $sale->created_at->format('d/m/Y H:i') }}</td>
    <td class="px-4 py-3 text-sm text-slate-600">{{ $sale->branch->name ?? '—' }}</td>
    <td class="px-4 py-3 text-sm text-slate-600">{{ $sale->user->name ?? $sale->user->username ?? '—' }}</td>
    <td class="px-4 py-3 text-sm text-slate-600">{{ $sale->client?->name ?? '— Sin cliente' }}</td>
    <td class="px-4 py-3 text-sm text-slate-600" data-payment-label>{{ $methodLabels[$sale->payment_method] ?? ucfirst($sale->payment_method) }}</td>
    <td class="px-4 py-3 text-sm font-semibold text-slate-900 text-right tabular-nums">{{ money($sale->total) }}</td>
    <td class="px-4 py-3">
        <div class="flex flex-wrap items-center gap-1">
            @if($sale->isCancelled())
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700"><i class="bi bi-x-circle mr-1"></i>Cancelada</span>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-700"><i class="bi bi-check-circle mr-1"></i>Completada</span>
            @endif
            @if($sale->offline_ref)
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600" title="Cobrada sin conexion, folio {{ $sale->offline_ref }}"><i class="bi bi-wifi-off mr-1"></i>Offline</span>
            @endif
            @if($sale->stock_issue)
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700" title="Se acepto sin stock suficiente, revisar inventario"><i class="bi bi-exclamation-triangle mr-1"></i>Revisar stock</span>
            @endif
        </div>
    </td>
    <td class="px-4 py-3">
        <div class="flex items-center justify-end gap-2">
            <a href="{{ route('sales.show', $sale) }}" class="p-1.5 text-slate-600 hover:text-cyan-600 hover:bg-cyan-50 rounded transition-colors" title="Ver detalle"><i class="bi bi-eye"></i></a>
            @can('editPayment', $sale)
            <a href="{{ route('sales.payment.edit', $sale) }}" data-edit-payment="{{ $sale->id }}" aria-expanded="false" aria-controls="payment-edit-{{ $sale->id }}" class="p-1.5 text-slate-600 hover:text-cyan-600 hover:bg-cyan-50 rounded transition-colors" title="Cambiar método de pago" aria-label="Cambiar método de pago de venta #{{ $sale->id }}"><i class="bi bi-credit-card"></i></a>
            @endcan
            @if(!$sale->isCancelled())
            @can('cancel', $sale)
            <a href="{{ route('sales.show', $sale) }}" class="p-1.5 text-slate-600 hover:text-red-600 hover:bg-red-50 rounded transition-colors" title="Cancelar venta"><i class="bi bi-x-circle"></i></a>
            @endcan
            @endif
        </div>
    </td>
</tr>
@can('editPayment', $sale)
<tr id="payment-edit-{{ $sale->id }}" data-payment-row hidden>
    <td colspan="9" class="px-4 py-4 bg-slate-50">
        @include('sales.partials.inline-payment-form', ['sale' => $sale])
    </td>
</tr>
@endcan
@empty
<tr><td colspan="9" class="px-4 py-12 text-center text-slate-600"><div class="flex flex-col items-center gap-2"><i class="bi bi-receipt text-4xl text-slate-300"></i><p>No se encontraron ventas</p></div></td></tr>
@endforelse
