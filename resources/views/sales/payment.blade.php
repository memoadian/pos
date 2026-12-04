@extends('layouts.app')
@section('title', 'Cambiar pago de venta #' . $sale->id)
@section('content')
@php
    $amounts = $sale->payment_method === 'mixto'
        ? $sale->payments->pluck('amount', 'method')->all()
        : [$sale->payment_method => $sale->total];
    $selectedMethod = old('payment_method', $sale->payment_method);
@endphp
<div class="max-w-2xl space-y-5">
    @include('components.alerts')
    <div>
        <a href="{{ route('sales.show', $sale) }}" class="inline-flex items-center gap-2 text-sm text-slate-600 hover:text-cyan-700">
            <i class="bi bi-arrow-left"></i> Volver a la venta
        </a>
        <h1 class="mt-3 text-xl font-semibold text-slate-900">Cambiar pago de la venta #{{ $sale->id }}</h1>
        <p class="mt-1 text-sm text-slate-600">Total de la venta: <strong class="text-slate-900">{{ money($sale->total) }}</strong>. No se modifican los productos ni el inventario.</p>
    </div>
    @if($sale->cashRegister->status === 'cerrada')
    <p class="rounded-lg bg-amber-50 border border-amber-200 p-3 text-sm text-amber-900">
        Esta caja ya está cerrada. La corrección cambiará los totales por método y la diferencia del corte, pero no el efectivo contado.
    </p>
    @endif
    <form method="POST" action="{{ route('sales.payment.update', $sale) }}" class="bg-white rounded-lg border border-slate-200 p-4 space-y-4">
        @csrf
        @method('PUT')
        <div>
            <label for="paymentMethod" class="block text-sm font-medium text-slate-700 mb-1">Método de pago</label>
            <select name="payment_method" id="paymentMethod" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500">
                @foreach(['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'mixto' => 'Pago combinado'] as $value => $label)
                    <option value="{{ $value }}" @selected($selectedMethod === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('payment_method')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div id="paymentAmounts" @if($selectedMethod !== 'mixto') hidden @endif>
            <p class="text-sm text-slate-600 mb-3">Indica cuánto corresponde a cada método. Al menos dos importes deben sumar el total.</p>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                @foreach(['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'] as $value => $label)
                <div>
                    <label for="amount-{{ $value }}" class="block text-sm font-medium text-slate-700 mb-1">{{ $label }}</label>
                    <input id="amount-{{ $value }}" name="amounts[{{ $value }}]" type="number" inputmode="decimal" step="0.01" min="0"
                        value="{{ old('amounts.'.$value, $amounts[$value] ?? '') }}"
                        class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500">
                    @error('amounts.'.$value)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                @endforeach
            </div>
            <p id="paymentRemainder" class="mt-3 text-sm text-slate-600" aria-live="polite"></p>
        </div>
        <div class="flex items-center gap-3 pt-2">
            <button type="submit" class="px-4 py-2 bg-cyan-700 hover:bg-cyan-800 text-white text-sm font-medium rounded-lg">Guardar cambio</button>
            <a href="{{ route('sales.show', $sale) }}" class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded-lg">Cancelar</a>
        </div>
    </form>
</div>
@endsection
@section('scripts')
<script>
    const paymentMethod = document.getElementById('paymentMethod');
    const paymentAmounts = document.getElementById('paymentAmounts');
    const amountInputs = [...paymentAmounts.querySelectorAll('input')];
    const remainder = document.getElementById('paymentRemainder');
    const totalCents = Math.round(@json((float) $sale->total) * 100);
    const currencySymbol = @json(setting('currency_symbol', '$'));

    function updatePaymentForm() {
        paymentAmounts.hidden = paymentMethod.value !== 'mixto';
        amountInputs.forEach(input => { input.disabled = paymentMethod.value !== 'mixto'; });
        const sum = amountInputs.reduce((total, input) => total + Math.round((Number(input.value) || 0) * 100), 0);
        const difference = totalCents - sum;
        remainder.textContent = difference === 0 ? 'Importes completos.'
            : difference > 0 ? `Faltan ${currencySymbol}${(difference / 100).toFixed(2)}.`
            : `Excedente: ${currencySymbol}${(-difference / 100).toFixed(2)}.`;
    }
    paymentMethod.addEventListener('change', updatePaymentForm);
    amountInputs.forEach(input => input.addEventListener('input', updatePaymentForm));
    updatePaymentForm();
</script>
@endsection
