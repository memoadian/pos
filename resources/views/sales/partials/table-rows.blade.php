@php
    $methodLabels = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'mixto' => 'Combinado'];
@endphp
@forelse($sales as $sale)
<tr role="row" class="max-xl:grid max-xl:grid-cols-2 max-xl:gap-x-3 max-xl:gap-y-2 max-xl:p-4 max-xl:items-start hover:bg-slate-50 {{ $sale->isCancelled() ? 'bg-red-50/40' : '' }}">
    <td role="cell" class="xl:px-4 xl:py-3 text-sm font-medium">
        <a href="{{ route('sales.show', $sale) }}" class="text-cyan-700 hover:text-cyan-900 underline underline-offset-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-cyan-600" aria-label="Ver detalle de venta #{{ $sale->id }}">#{{ $sale->id }}</a>
    </td>
    <td role="cell" class="max-xl:text-right xl:px-4 xl:py-3 text-sm text-slate-600 whitespace-nowrap">{{ $sale->created_at->format('d/m/Y H:i') }}</td>
    <td role="cell" class="break-words xl:px-4 xl:py-3 text-sm text-slate-600"><span class="block text-xs font-medium xl:hidden" aria-hidden="true">Sucursal</span>{{ $sale->branch->name ?? '—' }}</td>
    <td role="cell" class="break-words xl:px-4 xl:py-3 text-sm text-slate-600"><span class="block text-xs font-medium xl:hidden" aria-hidden="true">Cajero</span>{{ $sale->user->name ?? $sale->user->username ?? '—' }}</td>
    <td role="cell" class="break-words xl:px-4 xl:py-3 text-sm text-slate-600"><span class="block text-xs font-medium xl:hidden" aria-hidden="true">Cliente</span>{{ $sale->client?->name ?? 'Sin cliente' }}</td>
    <td role="cell" class="xl:px-4 xl:py-3 text-sm text-slate-600"><span class="block text-xs font-medium xl:hidden" aria-hidden="true">Pago</span><span data-payment-label>{{ $methodLabels[$sale->payment_method] ?? ucfirst($sale->payment_method) }}</span></td>
    <td role="cell" class="xl:px-4 xl:py-3 text-sm font-semibold text-slate-900 xl:text-right tabular-nums"><span class="block text-xs font-medium xl:hidden" aria-hidden="true">Total</span>{{ money($sale->total) }}</td>
    <td role="cell" class="xl:px-4 xl:py-3">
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
    <td role="cell" class="max-xl:col-span-2 xl:px-4 xl:py-3">
        <div class="flex flex-wrap items-center xl:justify-end gap-2">
            <a href="{{ route('sales.show', $sale) }}" class="hidden xl:inline-grid size-8 place-items-center text-slate-600 hover:text-cyan-600 hover:bg-cyan-50 rounded transition-colors" title="Ver detalle"><i class="bi bi-eye" aria-hidden="true"></i></a>
            @can('editPayment', $sale)
            <a href="{{ route('sales.payment.edit', $sale) }}" data-edit-payment="{{ $sale->id }}" aria-expanded="false" aria-controls="payment-edit-{{ $sale->id }}" class="inline-flex min-h-11 xl:min-h-8 min-w-11 xl:min-w-8 px-2 justify-center items-center gap-2 text-sm font-medium text-cyan-700 max-xl:bg-cyan-50 hover:bg-cyan-100 rounded-md transition-colors" title="Cambiar método de pago" aria-label="Cambiar método de pago de venta #{{ $sale->id }}"><i class="bi bi-credit-card" aria-hidden="true"></i><span class="xl:hidden">Cambiar pago</span></a>
            @endcan
            @if(!$sale->isCancelled())
            @can('cancel', $sale)
            <a href="{{ route('sales.show', $sale) }}#cancelSaleAction" class="inline-flex min-h-11 xl:min-h-8 min-w-11 xl:min-w-8 px-2 justify-center items-center gap-2 text-sm text-red-700 hover:bg-red-50 rounded-md transition-colors" title="Ir a la opción de cancelar venta"><i class="bi bi-x-circle" aria-hidden="true"></i><span class="xl:hidden">Cancelar venta</span></a>
            @endcan
            @endif
        </div>
    </td>
</tr>
@can('editPayment', $sale)
<tr role="row" id="payment-edit-{{ $sale->id }}" data-payment-row class="max-xl:[&:not([hidden])]:block" hidden>
    <td role="cell" colspan="9" class="max-xl:block px-4 py-4 bg-slate-50">
        @include('sales.partials.inline-payment-form', ['sale' => $sale])
    </td>
</tr>
@endcan
@empty
<tr role="row" class="max-xl:block"><td role="cell" colspan="9" class="max-xl:block px-4 py-12 text-center text-slate-600"><div class="flex flex-col items-center gap-2"><i class="bi bi-receipt text-4xl text-slate-300"></i><p>No se encontraron ventas</p></div></td></tr>
@endforelse
