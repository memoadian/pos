@extends('layouts.app')
@section('title', 'Nuevo Producto')
@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    @include('components.alerts')
    <div class="flex items-center gap-3">
        <a href="{{ route('products.index') }}" aria-label="Volver a Productos" class="p-2 hover:bg-slate-100 rounded-lg transition-colors"><i class="bi bi-arrow-left text-slate-600" aria-hidden="true"></i></a>
        <div><h1 class="text-xl font-semibold text-slate-900">Nuevo Producto</h1><p class="text-sm text-slate-500 mt-1">Crea un nuevo producto en el catálogo</p></div>
    </div>
    <form method="POST" action="{{ route('products.store') }}" class="bg-white rounded-lg border border-slate-200">
        @csrf
        <div class="p-6 space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                 <div><label for="department_id" class="block text-sm font-medium text-slate-700 mb-2">Departamento <span class="text-red-500">*</span></label><select id="department_id" name="department_id" required @error('department_id') aria-invalid="true" aria-describedby="department_id-error" @enderror class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition @error('department_id') border-red-500 @enderror"><option value="">Seleccionar...</option>@foreach($departments as $dept)<option value="{{ $dept->id }}" {{ old('department_id') == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>@endforeach</select>@error('department_id')<p id="department_id-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                 <div><label for="barcode" class="block text-sm font-medium text-slate-700 mb-2">Código de Barras</label><input id="barcode" type="text" name="barcode" value="{{ old('barcode') }}" @error('barcode') aria-invalid="true" aria-describedby="barcode-error" @enderror class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition @error('barcode') border-red-500 @enderror">@error('barcode')<p id="barcode-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            </div>
             <div><label for="name" class="block text-sm font-medium text-slate-700 mb-2">Nombre <span class="text-red-500">*</span></label><input id="name" type="text" name="name" value="{{ old('name') }}" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror class="w-full px-4 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 outline-none transition @error('name') border-red-500 @enderror">@error('name')<p id="name-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            @include('products.partials.aliases-field', ['aliases' => old('aliases', [])])
            @include('products.partials.sale-types-field')
            <div class="border-t border-slate-200 pt-5">
                 <h2 class="text-sm font-medium text-slate-700">Precios del tipo principal <span class="text-xs text-slate-500 font-normal" data-default-sale-type-label>—</span></h2>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                 @include('products.partials.price-fields')
            </div>
            <div class="border-t border-slate-200 pt-5">
                 <h2 class="text-sm font-medium text-slate-700 mb-3">Control de Inventario <span class="text-xs text-slate-500 font-normal">(opcional)</span></h2>
                 @include('products.partials.stock-minimum-field')
            </div>
            <div class="border-t border-slate-200 pt-5">
                 <h2 class="text-sm font-medium text-slate-700 mb-3">Umbrales de Precio Automático <span class="text-xs text-slate-500 font-normal">(opcional)</span></h2>
                <p class="text-xs text-slate-500 mb-4">Define la cantidad mínima para aplicar automáticamente cada nivel de precio en el POS</p>
                <label class="flex items-start gap-3 cursor-pointer mb-4">
                    <input type="checkbox" name="auto_wholesale" value="1" {{ old('auto_wholesale', true) ? 'checked' : '' }} class="mt-0.5 w-4 h-4 text-cyan-600 border-slate-300 rounded focus:ring-2 focus:ring-cyan-500 transition">
                    <span class="text-sm text-slate-700">Aplicar mayoreo automático en el POS<span class="block text-xs text-slate-500 font-normal">Desactívalo para productos que se venden por pieza aunque tengan precio de mayoreo cargado (una promoción, no un mayoreo). El POS siempre cobrará menudeo.</span></span>
                </label>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                     @include('products.partials.wholesale-minimum-fields')
                </div>
            </div>
            <div><label class="flex items-center gap-3 cursor-pointer"><input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="w-4 h-4 text-cyan-600 border-slate-300 rounded focus:ring-2 focus:ring-cyan-500 transition"><span class="text-sm font-medium text-slate-700">Producto activo</span></label></div>
        </div>
        <div class="flex items-center gap-3 px-6 py-4 bg-slate-50 border-t border-slate-200 rounded-b-lg">
            <button type="submit" class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-cyan-600 hover:bg-cyan-700 text-white text-sm font-medium rounded-lg transition-colors"><i class="bi bi-check-lg"></i><span>Crear Producto</span></button>
            <a href="{{ route('products.index') }}" class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-medium rounded-lg transition-colors"><span>Cancelar</span></a>
        </div>
    </form>
</div>
@endsection
