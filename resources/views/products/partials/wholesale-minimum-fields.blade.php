@foreach(['min_wholesale_qty' => 'Cantidad mín. mayoreo', 'min_super_wholesale_qty' => 'Cantidad mín. súper mayoreo'] as $field => $label)
    <div>
        <label for="{{ $field }}" class="block text-sm font-medium text-slate-700 mb-2">{{ $label }}</label>
        <input id="{{ $field }}" name="{{ $field }}" type="number" inputmode="numeric" step="1" min="1"
               value="{{ old($field, $product->{$field} ?? null) }}"
               @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror
               class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-600 outline-none @error($field) border-red-500 @enderror">
        @error($field)<p id="{{ $field }}-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
    </div>
@endforeach
