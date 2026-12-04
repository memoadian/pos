@php
    $paymentAmounts = $sale->payment_method === 'mixto'
        ? $sale->payments->pluck('amount', 'method')->all()
        : [$sale->payment_method => $sale->total];
@endphp
<form method="POST" action="{{ route('sales.payment.update', $sale) }}" data-payment-form data-total="{{ $sale->total }}" class="space-y-3">
    @csrf
    @method('PUT')
    <div class="flex flex-wrap items-end gap-3">
        <div>
            <label for="payment-method-{{ $sale->id }}" class="block text-xs font-medium text-slate-700 mb-1">Pago de venta #{{ $sale->id }}</label>
            <select id="payment-method-{{ $sale->id }}" name="payment_method" data-method class="px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500">
                @foreach(['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'mixto' => 'Pago combinado'] as $value => $label)
                <option value="{{ $value }}" @selected($sale->payment_method === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div data-mixed-amounts @if($sale->payment_method !== 'mixto') hidden @endif>
            <div class="flex flex-wrap items-end gap-2">
                @foreach(['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'] as $value => $label)
                <div>
                    <label for="amount-{{ $sale->id }}-{{ $value }}" class="block text-xs font-medium text-slate-700 mb-1">{{ $label }}</label>
                    <input id="amount-{{ $sale->id }}-{{ $value }}" name="amounts[{{ $value }}]" data-amount="{{ $value }}" type="number" inputmode="decimal" min="0" step="0.01"
                        value="{{ $paymentAmounts[$value] ?? '' }}" class="w-28 px-2 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500">
                </div>
                @endforeach
            </div>
        </div>
        <button type="submit" class="px-3 py-2 text-sm font-medium text-white bg-cyan-700 hover:bg-cyan-800 rounded-lg">Guardar</button>
        <button type="button" data-cancel-payment class="px-3 py-2 text-sm text-slate-700 hover:bg-slate-200 rounded-lg">Cancelar</button>
    </div>
    <p class="text-xs text-slate-600">Total: {{ money($sale->total) }}. <span data-remainder></span></p>
    @if($sale->cashRegister->status === 'cerrada')
    <p class="text-xs text-amber-800">La caja está cerrada: cambiarán sus totales y la diferencia del corte, no el efectivo contado.</p>
    @endif
    <p data-payment-error class="text-sm text-red-700" role="alert" hidden></p>
</form>
