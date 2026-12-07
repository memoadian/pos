@foreach(['price_retail' => 'Precio menudeo', 'price_wholesale' => 'Precio mayoreo', 'price_super_wholesale' => 'Precio súper mayoreo', 'cost' => 'Costo'] as $field => $label)
    <div>
        <label for="{{ $field }}" class="block text-sm font-medium text-slate-700 mb-2">{{ $label }} <span class="text-red-500">*</span></label>
        <input id="{{ $field }}" name="{{ $field }}" type="number" inputmode="decimal" step="0.01" min="0" required
               value="{{ old($field, $product->{$field} ?? '0.00') }}" onfocus="this.select()"
               @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror
               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-600 outline-none @error($field) border-red-500 @enderror">
        @error($field)<p id="{{ $field }}-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
    </div>
@endforeach
