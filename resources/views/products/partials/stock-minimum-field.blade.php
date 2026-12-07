<div>
    <label for="min_stock" class="block text-sm font-medium text-slate-700 mb-2">Stock mínimo</label>
    <input id="min_stock" type="number" name="min_stock" value="{{ old('min_stock', $product->min_stock ?? null) }}"
           step="0.01" min="0" inputmode="decimal" placeholder="Ej: 10" onfocus="this.select()"
           aria-describedby="min-stock-help @error('min_stock') min-stock-error @enderror"
           @error('min_stock') aria-invalid="true" @enderror
           class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-600 outline-none @error('min_stock') border-red-500 @enderror">
    <p id="min-stock-help" class="text-xs text-slate-600 mt-1">Define a partir de qué cantidad el producto aparece con stock bajo en Inventario.</p>
    @error('min_stock')<p id="min-stock-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
</div>
