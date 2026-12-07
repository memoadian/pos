<?php

namespace App\Http\Requests;

use App\Models\Inventory;
use App\Models\Product;
use App\Services\BranchContextService;
use Illuminate\Foundation\Http\FormRequest;

class StoreSaleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        if ($this->attributes->has('replayed_sale')) {
            return ['idempotency_key' => 'required|string|max:64'];
        }
        return [
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.sale_type_id' => 'nullable|exists:sale_types,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'payment_method' => 'required|in:efectivo,tarjeta,transferencia,mixto',
            'payments' => 'required_if:payment_method,mixto|prohibited_unless:payment_method,mixto|array|min:2|max:3',
            'payments.*.method' => 'required|in:efectivo,tarjeta,transferencia|distinct',
            'payments.*.amount' => 'required|numeric|decimal:0,2|gt:0',
            'client_id' => 'nullable|exists:clients,id',
            'idempotency_key' => $this->filled('context') ? 'required|string|max:64' : 'nullable|string|max:64',
            // Ventas del POS offline (ver resources/js/pos/sync.js): se
            // cobraron sin conexion y llegan aqui ya reintentadas, con la
            // hora real del cobro y el folio provisional impreso en el
            // ticket. offline=true se usa abajo para no rechazar por falta
            // de stock una venta que ya ocurrio fisicamente.
            'offline' => 'nullable|boolean',
            'sold_at' => 'nullable|date',
            'offline_ref' => 'nullable|string|max:20',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->attributes->has('replayed_sale') || $validator->errors()->isNotEmpty()) {
                return;
            }
            if (! $this->has('items')) {
                return;
            }

            // Una venta offline ya ocurrio fisicamente (el cajero ya cobro y
            // entrego el producto): rechazarla aqui la perderia. SaleService
            // la acepta y marca stock_issue en vez de descartarla.
            if ($this->boolean('offline')) {
                return;
            }

            $branchId = $this->get('current_cash_register')?->branch_id ?? app(BranchContextService::class)->currentId();

            // El stock vive en la unidad base, asi que la cantidad de cada
            // partida se convierte con el factor de su tipo de venta; varias
            // partidas del mismo producto (pza y caja) se suman entre si.
            $requestedByProduct = [];

            foreach ($this->input('items') as $index => $item) {
                $product = Product::find($item['product_id']);
                $saleTypeId = isset($item['sale_type_id']) ? (int) $item['sale_type_id'] : null;
                $option = $product?->resolveSaleTypeOption($saleTypeId);

                if ($product && ! $option) {
                    $validator->errors()->add(
                        "items.{$index}.sale_type_id",
                        'Este tipo de venta no aplica para el producto'
                    );

                    continue;
                }

                $factor = (float) ($option['conversion_factor'] ?? 1);
                $requestedByProduct[$item['product_id']] = ($requestedByProduct[$item['product_id']] ?? 0)
                    + ((float) $item['quantity'] * $factor);
            }

            foreach ($this->input('items') as $index => $item) {
                $inventory = Inventory::where('product_id', $item['product_id'])
                    ->where('branch_id', $branchId)
                    ->first();

                if (! $inventory) {
                    $validator->errors()->add(
                        "items.{$index}.product_id",
                        'Este producto no tiene inventario en tu sucursal'
                    );

                    continue;
                }

                $requested = $requestedByProduct[$item['product_id']] ?? 0;

                if ($inventory->stock_quantity < $requested) {
                    $validator->errors()->add(
                        "items.{$index}.quantity",
                        "Stock insuficiente. Disponible: {$inventory->stock_quantity}"
                    );
                }
            }
        });
    }

    /**
     * Get custom error messages for validator.
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Debes agregar al menos un producto',
            'items.min' => 'Debes agregar al menos un producto',
            'items.*.product_id.required' => 'El producto es requerido',
            'items.*.product_id.exists' => 'El producto no existe',
            'items.*.sale_type_id.exists' => 'El tipo de venta no existe',
            'items.*.quantity.required' => 'La cantidad es requerida',
            'items.*.quantity.min' => 'La cantidad debe ser mayor a 0',
            'items.*.quantity.numeric' => 'La cantidad debe ser un número',
            'items.*.unit_price.required' => 'El precio es requerido',
            'items.*.unit_price.numeric' => 'El precio debe ser un número',
            'items.*.unit_price.min' => 'El precio no puede ser negativo',
            'payment_method.required' => 'El método de pago es requerido',
            'payment_method.in' => 'Método de pago inválido',
            'client_id.exists' => 'El cliente seleccionado no existe',
        ];
    }
}
