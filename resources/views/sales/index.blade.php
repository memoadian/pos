@extends('layouts.app')
@section('title', 'Ventas')
@section('content')
<div class="space-y-6">
    @include('components.alerts')

    <div class="flex items-center justify-between">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl font-semibold text-slate-900">Ventas</h1>
                @include('components.count-badge', ['count' => $totalSales, 'icon' => 'bi-receipt', 'label' => 'ventas registradas'])
            </div>
            <p class="text-sm text-slate-500 mt-1">Consulta ventas y corrige su método de pago.</p>
        </div>
    </div>

    <div class="bg-white rounded-lg border border-slate-200 p-4">
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label for="start_date" class="block text-xs font-medium text-slate-600 mb-1">Desde</label>
                <input type="date" id="start_date" value="{{ $startDate }}"
                    class="px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none">
            </div>
            <div>
                <label for="end_date" class="block text-xs font-medium text-slate-600 mb-1">Hasta</label>
                <input type="date" id="end_date" value="{{ $endDate }}"
                    class="px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none">
            </div>
            @if($branches->count() > 1)
            <div class="min-w-0">
                <label for="branchFilter" class="block text-xs font-medium text-slate-600 mb-1">Sucursal</label>
                <select id="branchFilter" class="max-w-full px-3 py-2 text-sm border border-slate-300 rounded-lg">
                    <option value="">Todas mis sucursales</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) $branchId === (string) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div>
                <label for="statusFilter" class="block text-xs font-medium text-slate-600 mb-1">Estado</label>
                <select id="statusFilter" class="px-3 py-2 text-sm border border-slate-300 rounded-lg">
                    <option value="">Todos</option>
                    <option value="completada" @selected(request('status') === 'completada')>Completadas</option>
                    <option value="cancelada" @selected(request('status') === 'cancelada')>Canceladas</option>
                </select>
            </div>
            <div class="flex-1 min-w-[8rem]">
                <label for="searchInput" class="block text-xs font-medium text-slate-600 mb-1"># Venta</label>
                <input type="text" id="searchInput" value="{{ request('search') }}" placeholder="Ej. 1024"
                    class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none">
            </div>
        </div>
    </div>

    @include('components.filter-feedback')
    <div id="salesResults" class="bg-white rounded-lg border border-slate-200 overflow-hidden">
        <p id="paymentUpdateStatus" class="px-4 pt-3 text-sm text-emerald-700" role="status" aria-live="polite" hidden></p>
        <div id="salesSummary">{!! $summary !!}</div>
        <div class="overflow-x-auto">
            <table role="table" aria-label="Ventas registradas" class="max-xl:block w-full">
                <thead role="rowgroup" class="max-xl:sr-only bg-slate-50 border-b border-slate-200">
                    <tr role="row">
                        <th role="columnheader" scope="col" class="px-4 py-3 text-left text-xs font-medium text-slate-600 uppercase">#</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-left text-xs font-medium text-slate-600 uppercase">Fecha</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-left text-xs font-medium text-slate-600 uppercase">Sucursal</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-left text-xs font-medium text-slate-600 uppercase">Cajero</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-left text-xs font-medium text-slate-600 uppercase">Cliente</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-left text-xs font-medium text-slate-600 uppercase">Pago</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-right text-xs font-medium text-slate-600 uppercase">Total</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-left text-xs font-medium text-slate-600 uppercase">Estado</th>
                        <th role="columnheader" scope="col" class="px-4 py-3 text-right text-xs font-medium text-slate-600 uppercase">Acciones</th>
                    </tr>
                </thead>
                <tbody id="salesTable" role="rowgroup" class="max-xl:block divide-y divide-slate-200">
                    @include('sales.partials.table-rows')
                </tbody>
            </table>
        </div>
    </div>
    <div class="flex justify-center" id="salesPagination">@if($sales->hasPages()){{ $sales->links() }}@endif</div>
</div>
@endsection
@section('scripts')
<script>
const filters = {
    start: document.getElementById('start_date'),
    end: document.getElementById('end_date'),
    branch: document.getElementById('branchFilter'),
    status: document.getElementById('statusFilter'),
    search: document.getElementById('searchInput'),
};
let debounce;
const loadSalesResults = createTableFilter(document.getElementById('salesResults'), filter);
const currencySymbol = @json(setting('currency_symbol', '$'));
const paymentLabels = { efectivo: 'Efectivo', tarjeta: 'Tarjeta', transferencia: 'Transferencia', mixto: 'Combinado' };

function updateInlinePayment(form) {
    const mixed = form.querySelector('[data-method]').value === 'mixto';
    form.querySelector('[data-mixed-amounts]').hidden = !mixed;
    form.querySelectorAll('[data-amount]').forEach(input => { input.disabled = !mixed; });
    const cents = Math.round(Number(form.dataset.total) * 100);
    const entered = [...form.querySelectorAll('[data-amount]')].reduce((sum, input) => sum + Math.round((Number(input.value) || 0) * 100), 0);
    const difference = cents - entered;
    form.querySelector('[data-remainder]').textContent = !mixed ? '' : difference === 0 ? 'Importes completos.'
        : difference > 0 ? `Faltan ${currencySymbol}${(difference / 100).toFixed(2)}.`
        : `Excedente: ${currencySymbol}${(-difference / 100).toFixed(2)}.`;
}

document.getElementById('salesTable').addEventListener('click', event => {
    const edit = event.target.closest('[data-edit-payment]');
    if (edit) {
        event.preventDefault();
        const row = document.getElementById(`payment-edit-${edit.dataset.editPayment}`);
        row.hidden = !row.hidden;
        edit.setAttribute('aria-expanded', String(!row.hidden));
        if (!row.hidden) {
            updateInlinePayment(row.querySelector('form'));
            row.querySelector('select').focus();
        }
        return;
    }
    const cancel = event.target.closest('[data-cancel-payment]');
    if (cancel) {
        const row = cancel.closest('[data-payment-row]');
        const form = cancel.closest('form');
        form.reset();
        form.querySelector('[data-payment-error]').hidden = true;
        updateInlinePayment(form);
        row.hidden = true;
        const editLink = row.previousElementSibling.querySelector('[data-edit-payment]');
        editLink.setAttribute('aria-expanded', 'false');
        editLink.focus();
    }
});

['change', 'input'].forEach(type => document.getElementById('salesTable').addEventListener(type, event => {
    const form = event.target.closest('[data-payment-form]');
    if (form) updateInlinePayment(form);
}));

document.getElementById('salesTable').addEventListener('submit', async event => {
    const form = event.target.closest('[data-payment-form]');
    if (!form) return;
    event.preventDefault();
    const button = form.querySelector('[type="submit"]');
    const error = form.querySelector('[data-payment-error]');
    const status = document.getElementById('paymentUpdateStatus');
    error.hidden = true;
    status.hidden = true;
    button.disabled = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form),
        });
        const data = await response.json();
        if (!response.ok) {
            error.textContent = data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'No se pudo guardar el cambio.');
            error.hidden = false;
            return;
        }
        const row = form.closest('[data-payment-row]');
        row.previousElementSibling.querySelector('[data-payment-label]').textContent = paymentLabels[data.payment_method];
        const select = form.querySelector('[data-method]');
        [...select.options].forEach(option => { option.defaultSelected = option.value === data.payment_method; });
        select.value = data.payment_method;
        const amounts = Object.fromEntries(data.payments.map(payment => [payment.method, payment.amount]));
        if (data.payment_method !== 'mixto') amounts[data.payment_method] = form.dataset.total;
        form.querySelectorAll('[data-amount]').forEach(input => {
            input.value = amounts[input.dataset.amount] || '';
            input.defaultValue = input.value;
        });
        updateInlinePayment(form);
        row.hidden = true;
        const editLink = row.previousElementSibling.querySelector('[data-edit-payment]');
        editLink.setAttribute('aria-expanded', 'false');
        editLink.focus();
        status.textContent = data.message;
        status.hidden = false;
    } catch (e) {
        error.textContent = 'No se pudo conectar. Revisa la conexión e inténtalo de nuevo.';
        error.hidden = false;
    } finally {
        button.disabled = false;
    }
});

filters.search.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(filter, 300); });
['start', 'end', 'branch', 'status'].forEach(k => filters[k]?.addEventListener('change', filter));

function filter() {
    clearTimeout(debounce);
    const url = new URL('{{ route("sales.index") }}');
    if (filters.start.value) url.searchParams.append('start_date', filters.start.value);
    if (filters.end.value) url.searchParams.append('end_date', filters.end.value);
    if (filters.branch && filters.branch.value) url.searchParams.append('branch', filters.branch.value);
    if (filters.status.value) url.searchParams.append('status', filters.status.value);
    if (filters.search.value) url.searchParams.append('search', filters.search.value);

    return loadSalesResults(url, (data) => {
        document.getElementById('salesTable').innerHTML = data.rows;
        document.getElementById('salesPagination').innerHTML = data.pagination;
        document.getElementById('salesSummary').innerHTML = data.summary;
    });
}
</script>
@endsection
