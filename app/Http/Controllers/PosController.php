<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSaleRequest;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Sale;
use App\Services\BranchContextService;
use App\Services\SaleService;
use App\Services\PosOfflineService;
use Illuminate\Http\Request;

class PosController extends Controller
{
    protected SaleService $saleService;

    protected BranchContextService $branchContext;

    public function __construct(SaleService $saleService, BranchContextService $branchContext)
    {
        $this->saleService = $saleService;
        $this->branchContext = $branchContext;
    }

    /**
     * Mostrar la pantalla principal del POS
     */
    public function index(Request $request)
    {
        return view('pos.index', [
            'cashRegister' => $request->get('current_cash_register'),
            'branch' => $this->branchContext->current(),
        ]);
    }

    /**
     * Buscar productos (AJAX)
     * GET /pos/products/search?query=xxx&all_branches=0
     *
     * El POS ya no usa este endpoint para su buscador (la busqueda vive en
     * el catalogo local, ver catalog() abajo), pero se conserva por si algun
     * otro modulo o integracion externa lo sigue llamando.
     */
    public function searchProducts(Request $request)
    {
        $request->validate([
            'query' => 'required|string|min:1',
            'all_branches' => 'nullable|boolean',
        ]);

        $user = auth()->user();
        $query = $request->input('query');
        $searchAllBranches = $request->boolean('all_branches', false);
        $branchId = $this->branchContext->currentId();

        // Para switchers sin sucursal resuelta, buscar en todas las sucursales
        if (! $branchId && $this->branchContext->canSwitch($user)) {
            $searchAllBranches = true;
        }

        // Construir query de productos
        $productsQuery = Product::with(['department', 'saleType', 'productSaleTypes.saleType', 'branchPrices', 'aliases'])
            ->where('is_active', true)
            ->search($query);

        // Obtener productos con límite
        $products = $productsQuery->limit(20)->get();

        $results = $this->mapProductsForPos($products, $branchId, $searchAllBranches);

        return response()->json([
            'success' => true,
            'products' => $results,
            'count' => $results->count(),
        ]);
    }

    /**
     * Catalogo completo para el modo offline del POS: todos los productos
     * activos con precios y stock ya resueltos para la sucursal en curso,
     * en el mismo formato que searchProducts(). El cajero lo descarga entero
     * al entrar al POS y lo guarda en IndexedDB; la busqueda se hace despues
     * en el navegador contra esa copia, con o sin internet.
     *
     * GET /pos/catalog
     */
    public function catalog(Request $request)
    {
        $branchId = $this->branchContext->currentId();

        $products = Product::with(['department', 'saleType', 'productSaleTypes.saleType', 'branchPrices', 'aliases'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // El stock de otras sucursales siempre se calcula aqui (a diferencia
        // de searchProducts, que lo omite si no se pidio): son ~400
        // productos una sola vez, no 20 por cada tecleo.
        $results = $this->mapProductsForPos($products, $branchId, true);

        return response()->json([
            'success' => true,
            'generated_at' => now()->toIso8601String(),
            'products' => $results,
            'count' => $results->count(),
            'context' => [
                'user_id' => $request->user()->id,
                'branch_id' => $branchId,
                'cash_register_id' => $request->get('current_cash_register')->id,
            ],
        ]);
    }

    /**
     * Arma el JSON de productos que consume el POS (buscador y catalogo
     * offline): precios y stock resueltos para $branchId, con el stock de
     * toda la red si $searchAllBranches es true.
     *
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    private function mapProductsForPos($products, ?int $branchId, bool $searchAllBranches)
    {
        // Stock de todos los productos en un par de consultas, no una por
        // producto: antes esto eran hasta 40 queries extra por tecleo (stock
        // de sucursal + suma en red, 20 veces cada una).
        $productIds = $products->pluck('id');

        $stockByProduct = $branchId
            ? Inventory::whereIn('product_id', $productIds)
                ->where('branch_id', $branchId)
                ->pluck('stock_quantity', 'product_id')
            : collect();

        $totalStockByProduct = $searchAllBranches
            ? Inventory::whereIn('product_id', $productIds)
                ->selectRaw('product_id, sum(stock_quantity) as total')
                ->groupBy('product_id')
                ->pluck('total', 'product_id')
            : collect();

        return $products->map(function ($product) use ($branchId, $searchAllBranches, $stockByProduct, $totalStockByProduct) {
            $stock = $branchId ? (float) ($stockByProduct[$product->id] ?? 0) : 0;

            // Si busca en todas las sucursales, obtener stock total
            $totalStock = $searchAllBranches
                ? (float) ($totalStockByProduct[$product->id] ?? 0)
                : $stock;

            // Precios de la sucursal en curso: override si existe, base si no.
            // Los campos sueltos son los del tipo de venta principal; `sale_types`
            // trae todas las formas de venderlo (pza, kg, caja...) con su factor
            // de conversion hacia el stock, que siempre esta en la unidad base.
            $prices = $product->effectivePrices($branchId);
            $saleTypes = $product->saleTypeOptions($branchId);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'barcode' => $product->barcode,
                // Van al resultado para que el cajero vea por que hizo match
                // cuando escribio un apodo y no el nombre del producto.
                'aliases' => $product->aliases->pluck('alias')->all(),
                'department' => $product->department->name,
                'unit' => $product->unit_base,
                'cost' => (float) $product->cost,
                'price_retail' => $prices['price_retail'],
                'price_wholesale' => $prices['price_wholesale'],
                'price_super_wholesale' => $prices['price_super_wholesale'],
                'min_wholesale_qty' => $product->min_wholesale_qty,
                'min_super_wholesale_qty' => $product->min_super_wholesale_qty,
                'auto_wholesale' => (bool) $product->auto_wholesale,
                'stock' => $stock,
                'total_stock' => $totalStock,
                'allows_decimals' => $product->saleType->allows_decimals ?? false,
                'sale_types' => $saleTypes,
                'stock_status' => $this->getStockStatus($stock),
            ];
        });
    }

    /**
     * Procesar venta (AJAX)
     * POST /pos/checkout
     */
    public function checkout(StoreSaleRequest $request)
    {
        $cashRegister = $request->get('current_cash_register');
        $idempotencyKey = $request->input('idempotency_key');

        try {
            if ($existing = $request->attributes->get('replayed_sale')) {
                return response()->json(['success' => true, 'sale' => $this->saleToArray($existing)]);
            }
            // Si ya se proceso una venta con esta misma clave (por ejemplo,
            // el cajero reintento tras un timeout de red), regresar esa
            // venta en vez de crear una duplicada.
            if ($idempotencyKey) {
                $existing = Sale::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    abort_unless((int) $existing->user_id === $request->user()->id
                        && (int) $existing->cash_register_id === $cashRegister->id, 403);
                    return response()->json([
                        'success' => true,
                        'message' => 'Venta procesada exitosamente',
                        'sale' => $this->saleToArray($existing),
                    ]);
                }
            }

            $sale = $this->saleService->processSale(
                $request->input('items'),
                $cashRegister,
                $request->input('client_id'),
                $request->input('payment_method', 'efectivo'),
                $idempotencyKey,
                $request->boolean('offline'),
                $request->input('sold_at'),
                $request->input('offline_ref'),
                $request->input('payments'),
                $request->attributes->get('pos_offline_device')
            );

            return response()->json([
                'success' => true,
                'message' => 'Venta procesada exitosamente',
                'sale' => $this->saleToArray($sale),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function offlineContext(Request $request)
    {
        $validated = $request->validate([
            'terminal_id' => 'required|uuid',
            'cash_register_id' => 'required|integer',
        ]);
        $register = $request->get('current_cash_register');
        abort_unless((int) $validated['cash_register_id'] === $register->id, 409, 'La caja activa cambió. Recarga el POS.');

        return response()->json(app(PosOfflineService::class)->enroll($register, $validated['terminal_id']));
    }

    /**
     * Formatear una venta para la respuesta JSON del checkout (ticket)
     */
    private function saleToArray(Sale $sale): array
    {
        $sale->loadMissing(['items.product', 'items.saleType', 'branch', 'user', 'payments']);

        return [
            'id' => $sale->id,
            'date' => $sale->created_at->format('d/m/Y H:i'),
            'branch' => $sale->branch->name,
            'cashier' => $sale->user->name,
            'payment_method' => $sale->payment_method,
            'payments' => $sale->payments->map(fn ($payment) => [
                'method' => $payment->method,
                'amount' => (float) $payment->amount,
            ]),
            'subtotal' => (float) $sale->subtotal,
            'total' => (float) $sale->total,
            'items_count' => $sale->items->count(),
            'profit' => (float) $sale->profit,
            'offline' => (bool) $sale->offline_ref,
            'offline_ref' => $sale->offline_ref,
            'stock_issue' => (bool) $sale->stock_issue,
            'items' => $sale->items->map(fn ($item) => [
                'name' => $item->product->name,
                // La unidad va en el ticket para distinguir "2 caja" de "2 pza"
                'unit' => $item->saleType->base_unit ?? $item->product->unit_base,
                'sale_type' => $item->saleType->name ?? null,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total' => (float) $item->total,
            ]),
        ];
    }

    /**
     * Validar stock en tiempo real (AJAX)
     * POST /pos/validate-stock
     */
    public function validateStock(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.sale_type_id' => 'nullable|exists:sale_types,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
        ]);

        $user = auth()->user();
        $branchId = $this->branchContext->currentId();

        // Para switchers sin sucursal resuelta, validar en todas las sucursales
        $result = $this->saleService->validateStock(
            $request->input('items'),
            $branchId,
            ! $branchId && $this->branchContext->canSwitch($user)
        );

        return response()->json([
            'success' => true,
            'all_valid' => $result['all_valid'],
            'items' => $result['items'],
        ]);
    }

    /**
     * Obtener estado visual del stock
     */
    private function getStockStatus(float $stock): string
    {
        if ($stock <= 0) {
            return 'out_of_stock';
        }
        if ($stock <= 5) {
            return 'low_stock';
        }

        return 'in_stock';
    }
}
