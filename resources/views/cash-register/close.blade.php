@extends('layouts.app')
@section('title', 'Cerrar Caja')
@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    @include('components.alerts')

    <div class="flex items-center gap-3">
        <a href="{{ route('cash-register.index') }}" aria-label="Volver a Mi Caja" class="p-2 hover:bg-slate-100 rounded-lg transition-colors">
            <i class="bi bi-arrow-left text-slate-600"></i>
        </a>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Cerrar Caja</h1>
            <p class="text-sm text-slate-500 mt-1">Finaliza tu turno de ventas</p>
        </div>
    </div>

    {{-- Resumen del Turno --}}
    <div class="bg-white rounded-lg border border-slate-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 bg-slate-50">
            <h3 class="font-semibold text-slate-900">Resumen del Turno</h3>
            <p class="text-sm text-slate-500">{{ $openRegister->opened_at->format('d/m/Y H:i') }} - Ahora</p>
        </div>

        <div class="p-6 space-y-4">
            {{-- Montos --}}
            <div class="grid grid-cols-2 gap-4">
                <div class="bg-slate-50 rounded-lg p-4">
                    <p class="text-xs text-slate-500 uppercase tracking-wide">Monto Inicial</p>
                    <p class="text-xl font-bold text-slate-900 mt-1">{{ money($stats['opening_amount']) }}</p>
                </div>
                <div class="bg-cyan-50 rounded-lg p-4">
                    <p class="text-xs text-cyan-600 uppercase tracking-wide">Total Ventas</p>
                    <p class="text-xl font-bold text-cyan-700 mt-1">{{ money($stats['total_sales']) }}</p>
                </div>
            </div>

            {{-- Ventas por Método de Pago --}}
            @if($salesByMethod->count() > 0)
            <div class="border-t border-slate-200 pt-4">
                <p class="text-sm font-medium text-slate-700 mb-3">Desglose por Método de Pago</p>
                <div class="space-y-2">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600">
                            <i class="bi bi-cash text-green-600 mr-1"></i> Efectivo
                        </span>
                        <span class="font-medium">{{ money($stats['cash_sales']) }}</span>
                    </div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600">
                            <i class="bi bi-credit-card text-blue-600 mr-1"></i> Tarjeta
                        </span>
                        <span class="font-medium">{{ money($stats['card_sales']) }}</span>
                    </div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600">
                            <i class="bi bi-arrow-left-right text-purple-600 mr-1"></i> Transferencia
                        </span>
                        <span class="font-medium">{{ money($stats['transfer_sales']) }}</span>
                    </div>
                </div>
            </div>
            @endif

            {{-- Movimientos Aprobados y Gastos --}}
            @if($stats['total_approved_incomes'] > 0 || $stats['total_approved_withdrawals'] > 0 || $stats['total_expenses'] > 0)
            <div class="border-t border-slate-200 pt-4">
                <p class="text-sm font-medium text-slate-700 mb-3">Movimientos y Gastos</p>
                <div class="space-y-2">
                    @if($stats['total_approved_incomes'] > 0)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600">
                            <i class="bi bi-plus-circle text-green-600 mr-1"></i> Ingresos
                        </span>
                        <span class="font-medium text-green-600">+{{ money($stats['total_approved_incomes']) }}</span>
                    </div>
                    @endif
                    @if($stats['total_approved_withdrawals'] > 0)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600">
                            <i class="bi bi-dash-circle text-red-600 mr-1"></i> Retiros
                        </span>
                        <span class="font-medium text-red-600">-{{ money($stats['total_approved_withdrawals']) }}</span>
                    </div>
                    @endif
                    @if($stats['total_expenses'] > 0)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-600">
                            <i class="bi bi-cash-stack text-red-600 mr-1"></i> Gastos
                        </span>
                        <span class="font-medium text-red-600">-{{ money($stats['total_expenses']) }}</span>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            {{-- Cálculo del Monto Esperado --}}
            <div class="bg-blue-50 rounded-lg p-4 border border-blue-200 text-sm">
                <p class="text-blue-700 font-medium mb-2">Cálculo del Monto Esperado:</p>
                <div class="space-y-1 text-xs text-blue-600 font-mono">
                    <div class="flex justify-between">
                        <span>Monto Inicial:</span>
                        <span>{{ money($stats['opening_amount']) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>+ Ventas en Efectivo:</span>
                        <span>+{{ money($stats['cash_sales']) }}</span>
                    </div>
                    @if($stats['total_approved_incomes'] > 0)
                    <div class="flex justify-between">
                        <span>+ Ingresos Aprobados:</span>
                        <span>+{{ money($stats['total_approved_incomes']) }}</span>
                    </div>
                    @endif
                    @if($stats['total_approved_withdrawals'] > 0)
                    <div class="flex justify-between">
                        <span>- Retiros Aprobados:</span>
                        <span>-{{ money($stats['total_approved_withdrawals']) }}</span>
                    </div>
                    @endif
                    @if($stats['total_expenses'] > 0)
                    <div class="flex justify-between">
                        <span>- Gastos:</span>
                        <span>-{{ money($stats['total_expenses']) }}</span>
                    </div>
                    @endif
                    <div class="border-t border-blue-200 pt-1 mt-1 flex justify-between font-medium">
                        <span>= Total Esperado:</span>
                        <span>{{ money($stats['expected_amount']) }}</span>
                    </div>
                </div>
            </div>

            {{-- Monto Esperado Principal --}}
            <div class="bg-emerald-50 rounded-lg p-4 border border-emerald-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-emerald-700">Monto Esperado en Caja</p>
                        <p class="text-xs text-emerald-600 mt-0.5">Según cálculo anterior</p>
                    </div>
                    <p class="text-2xl font-bold text-emerald-700">{{ money($stats['expected_amount']) }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Alerta de movimientos pendientes --}}
    @php($pendingMovements = $openRegister->movements()->pending()->count())
    @if($pendingMovements)
        <div class="bg-red-50 border border-red-200 rounded-lg p-4">
            <div class="flex gap-3">
                <i class="bi bi-exclamation-circle text-red-600"></i>
                <div class="text-sm text-red-800">
                    <p class="font-medium">No puedes cerrar la caja</p>
                    <p class="mt-1">Hay {{ $pendingMovements }} movimiento(s) pendiente(s) de aprobación. El administrador debe aprobarlos o rechazarlos primero.</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Formulario de Cierre --}}
    <form method="POST" action="{{ route('cash-register.store-close') }}" data-offline-close="{{ $openRegister->id }}" class="bg-white rounded-lg border border-slate-200">
        @csrf
        <p data-offline-close-error role="alert" tabindex="-1" class="p-4 text-sm text-red-700" hidden></p>

        <fieldset @disabled($pendingMovements > 0) class="min-w-0 p-4 sm:p-6 space-y-5">
            <legend class="sr-only">Datos del cierre</legend>
            <div>
                <label for="closing_amount" class="block text-sm font-medium text-slate-700 mb-2">
                    Efectivo contado <span class="text-red-500">*</span>
                </label>
                <div class="flex items-center gap-2">
                    <span aria-hidden="true" class="text-slate-500">{{ setting('currency_symbol', '$') }}</span>
                    <input type="number" id="closing_amount"
                           name="closing_amount"
                           value="{{ old('closing_amount') }}"
                           inputmode="decimal"
                           aria-describedby="closing-amount-help @error('closing_amount') closing-amount-error @enderror"
                           @error('closing_amount') aria-invalid="true" @enderror
                           step="0.01"
                           min="0"
                           required
                           class="w-full min-w-0 px-4 py-3 text-lg border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-600 outline-none @error('closing_amount') border-red-500 @enderror">
                </div>
                <p id="closing-amount-help" class="mt-1 text-sm text-slate-600">Cuenta el efectivo físico e ingresa el total. Si no hay efectivo, ingresa 0.</p>
                @error('closing_amount')
                    <p id="closing-amount-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
                <p id="closing-difference" class="mt-2 text-sm font-medium text-slate-700" role="status" hidden></p>
            </div>

            @if(auth()->user()->hasRole('Admin'))
            <div>
                <label for="closed_at" class="block text-sm font-medium text-slate-700 mb-2">
                    Fecha de Cierre
                </label>
                <input type="date" id="closed_at"
                       name="closed_at"
                       value="{{ old('closed_at', now()->toDateString()) }}"
                       min="{{ $openRegister->opened_at->toDateString() }}"
                       max="{{ now()->toDateString() }}"
                       aria-describedby="closed-at-help @error('closed_at') closed-at-error @enderror"
                       @error('closed_at') aria-invalid="true" @enderror
                       class="w-full px-4 py-3 text-lg border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition @error('closed_at') border-red-500 @enderror">
                <p id="closed-at-help" class="mt-1 text-xs text-slate-500">
                    Solo administradores pueden ajustarla. El reporte diario sigue usando la fecha de apertura de la caja.
                </p>
                @error('closed_at')
                    <p id="closed-at-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            @endif

            <div>
                <label for="closing_notes" class="block text-sm font-medium text-slate-700 mb-2">
                    Notas de Cierre (Opcional)
                </label>
                <textarea name="closing_notes" id="closing_notes"
                          @error('closing_notes') aria-invalid="true" aria-describedby="closing-notes-error" @enderror
                          maxlength="500"
                          class="w-full px-4 py-3 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition @error('closing_notes') border-red-500 @enderror"
                          rows="3"
                          placeholder="Ej: Diferencia al dar cambio">{{ old('closing_notes') }}</textarea>
                @error('closing_notes')
                    <p id="closing-notes-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="bg-amber-50 border border-amber-200 rounded-lg p-4">
                <div class="flex gap-3">
                    <i class="bi bi-exclamation-triangle text-amber-600"></i>
                    <div class="text-sm text-amber-800">
                        <p class="font-medium">Esta acción es irreversible</p>
                        <p class="mt-1">Una vez cerrada la caja, no podrás realizar más ventas hasta abrir una nueva.</p>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="flex flex-wrap items-center gap-3 px-4 sm:px-6 py-4 bg-slate-50 border-t border-slate-200 rounded-b-lg">
            <button type="submit" @disabled($pendingMovements > 0) class="flex-1 min-h-11 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors disabled:bg-slate-200 disabled:text-slate-600">
                <i class="bi bi-x-circle"></i>
                <span>Cerrar Caja</span>
            </button>
            <a href="{{ route('cash-register.index') }}" class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-medium rounded-lg transition-colors">
                <span>Cancelar</span>
            </a>
        </div>
    </form>
</div>
@endsection
@section('scripts')
<script>
    const counted = document.getElementById('closing_amount');
    const difference = document.getElementById('closing-difference');
    const expectedCents = Math.round(@json((float) $stats['expected_amount']) * 100);
    const currency = @json(setting('currency_symbol', '$'));
    const formatAmount = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function showClosingDifference() {
        difference.hidden = counted.matches(':disabled') || !counted.validity.valid || counted.value === '';
        if (difference.hidden) return;
        const cents = Math.round(counted.valueAsNumber * 100) - expectedCents;
        const amount = currency + formatAmount.format(Math.abs(cents) / 100);
        difference.textContent = cents === 0 ? 'El efectivo coincide con el monto esperado.'
            : `${cents < 0 ? 'Faltante' : 'Sobrante'}: ${amount}`;
    }

    counted.addEventListener('input', showClosingDifference);
    showClosingDifference();
</script>
@endsection
