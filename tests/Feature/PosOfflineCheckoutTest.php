<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Department;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleType;
use App\Models\User;
use App\Services\SaleService;
use App\Services\PosOfflineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * El POS offline (ver resources/js/pos/*.js) cobra sin conexion y reenvia la
 * venta al servidor al reconectar con offline=true: una venta que ya ocurrio
 * fisicamente nunca debe rechazarse por falta de stock, solo marcarse
 * (stock_issue) para que un admin la revise. Estas pruebas cubren esa
 * excepcion y confirman que el checkout normal (online) sigue rechazando
 * el sobreventa como antes.
 */
class PosOfflineCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Department $department;

    private SaleType $saleType;

    private User $cashier;

    private CashRegister $cashRegister;

    private array $context;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'Admin']);

        $this->branch = Branch::create(['name' => 'Centro', 'address' => 'Calle 1', 'is_active' => true]);
        $this->department = Department::create(['name' => 'Abarrotes']);
        $this->saleType = SaleType::create(['name' => 'Pieza', 'base_unit' => 'pza', 'is_active' => true]);

        $this->cashier = User::factory()->create([
            'username' => 'cajero_offline',
            'current_branch_id' => $this->branch->id,
        ]);
        $this->cashier->assignRole('Admin');

        $this->cashRegister = CashRegister::create([
            'branch_id' => $this->branch->id,
            'user_id' => $this->cashier->id,
            'opened_at' => now(),
            'opening_amount' => 100,
            'status' => 'abierta',
        ]);

        $this->actingAs($this->cashier);
        $this->context = app(PosOfflineService::class)->enroll($this->cashRegister, '11111111-1111-4111-8111-111111111111');
    }

    private function createProduct(string $name = 'Producto offline'): Product
    {
        return Product::create([
            'department_id' => $this->department->id,
            'barcode' => '999',
            'name' => $name,
            'sale_type_id' => $this->saleType->id,
            'unit_base' => 'pza',
            'price_retail' => 10.00,
            'price_wholesale' => 8.00,
            'price_super_wholesale' => 0,
            'cost' => 5.00,
            'is_active' => true,
        ]);
    }

    public function test_una_venta_offline_se_acepta_aunque_no_haya_stock_suficiente(): void
    {
        $product = $this->createProduct();
        Inventory::query()->updateOrCreate(
            ['product_id' => $product->id, 'branch_id' => $this->branch->id],
            ['stock_quantity' => 2],
        );

        $response = $this->postJson(route('pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'sale_type_id' => $this->saleType->id, 'quantity' => 5, 'unit_price' => 10],
            ],
            'payment_method' => 'efectivo',
            'idempotency_key' => 'test-offline-key-1',
            'offline' => true,
            'context' => $this->context,
            'sold_at' => '2026-09-20 10:00:00',
            'offline_ref' => 'OFF-TEST0001',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $sale = Sale::where('idempotency_key', 'test-offline-key-1')->firstOrFail();
        $this->assertTrue((bool) $sale->stock_issue);
        $this->assertSame('OFF-TEST0001', $sale->offline_ref);
        $this->assertNotNull($sale->sold_at);

        // El stock queda en negativo (se acepto la venta, no se recorta a
        // cero): asi el admin ve exactamente cuanto se sobrevendio.
        $this->assertEquals(-3.0, Inventory::where('product_id', $product->id)->first()->stock_quantity);
    }

    public function test_una_venta_offline_sin_registro_de_inventario_tambien_se_acepta(): void
    {
        $product = $this->createProduct('Sin inventario previo');
        // ProductObserver crea un Inventory en 0 para cada sucursal activa al
        // dar de alta el producto; se borra para simular el caso real (una
        // sucursal creada despues de este producto, sin ese registro).
        Inventory::where('product_id', $product->id)->where('branch_id', $this->branch->id)->delete();

        $response = $this->postJson(route('pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'sale_type_id' => $this->saleType->id, 'quantity' => 1, 'unit_price' => 10],
            ],
            'payment_method' => 'efectivo',
            'idempotency_key' => 'test-offline-key-2',
            'offline' => true,
            'context' => $this->context,
            'offline_ref' => 'OFF-TEST0002',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $sale = Sale::where('idempotency_key', 'test-offline-key-2')->firstOrFail();
        $this->assertTrue((bool) $sale->stock_issue);
        $this->assertEquals(-1.0, Inventory::where('product_id', $product->id)->first()->stock_quantity);
    }

    public function test_una_venta_normal_online_sigue_rechazando_stock_insuficiente(): void
    {
        $product = $this->createProduct();
        Inventory::query()->updateOrCreate(
            ['product_id' => $product->id, 'branch_id' => $this->branch->id],
            ['stock_quantity' => 2],
        );

        $response = $this->postJson(route('pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'sale_type_id' => $this->saleType->id, 'quantity' => 5, 'unit_price' => 10],
            ],
            'payment_method' => 'efectivo',
            'idempotency_key' => 'test-online-key-1',
        ]);

        $response->assertStatus(422);
        $this->assertNull(Sale::where('idempotency_key', 'test-online-key-1')->first());
    }

    public function test_catalogo_offline_incluye_precios_y_stock_de_la_sucursal(): void
    {
        $product = $this->createProduct('Catalogo offline');
        Inventory::query()->updateOrCreate(
            ['product_id' => $product->id, 'branch_id' => $this->branch->id],
            ['stock_quantity' => 7],
        );

        $response = $this->getJson(route('pos.catalog'));

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $item = collect($response->json('products'))->firstWhere('id', $product->id);
        $this->assertNotNull($item);
        $this->assertEquals(7.0, $item['stock']);
        $this->assertEquals(10.0, $item['price_retail']);
    }

    public function test_pago_mixto_reparte_caja_reporte_ticket_y_cancelacion(): void
    {
        $product = $this->createProduct();
        Inventory::where('product_id', $product->id)->where('branch_id', $this->branch->id)
            ->update(['stock_quantity' => 10]);
        $response = $this->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 10]],
            'payment_method' => 'mixto',
            'payments' => [
                ['method' => 'efectivo', 'amount' => 20],
                ['method' => 'tarjeta', 'amount' => 15],
                ['method' => 'transferencia', 'amount' => 15],
            ],
            'idempotency_key' => 'mixed-online-test',
        ])->assertOk()->assertJsonPath('sale.payment_method', 'mixto')
            ->assertJsonCount(3, 'sale.payments');

        $sale = Sale::findOrFail($response->json('sale.id'));
        $register = $this->cashRegister->fresh();
        $this->assertEquals(50, $register->total_sales);
        $this->assertEquals(20, $register->cash_sales);
        $this->assertEquals(15, $register->card_sales);
        $this->assertEquals(15, $register->transfer_sales);
        $this->get(route('sales.show', $sale))->assertOk()->assertSee('Transferencia:');
        foreach (['cash_register', 'sale'] as $group) {
            $this->get(route('reports.index', ['group_by' => $group]))->assertOk()
                ->assertViewHas('paymentTotals', fn ($totals) => $totals === [
                    'cash' => 20.0, 'card' => 15.0, 'transfer' => 15.0,
                ]);
        }
        app(SaleService::class)->cancelSale($sale, null, $this->cashier->id);
        $register = $this->cashRegister->fresh();
        $this->assertEquals(0, $register->total_sales);
        $this->assertEquals(0, $register->cash_sales);
        $this->assertEquals(0, $register->card_sales);
        $this->assertEquals(0, $register->transfer_sales);
        $this->get(route('reports.index'))->assertOk()
            ->assertViewHas('paymentTotals', fn ($totals) => array_sum($totals) === 0.0);
    }

    public function test_pago_mixto_offline_se_sincroniza_y_el_reintento_no_duplica(): void
    {
        $product = $this->createProduct();
        $payload = [
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 10]],
            'payment_method' => 'mixto',
            'payments' => [
                ['method' => 'efectivo', 'amount' => 7.25],
                ['method' => 'transferencia', 'amount' => 12.75],
            ],
            'idempotency_key' => 'mixed-offline-test',
            'offline' => true,
            'context' => $this->context,
            'offline_ref' => 'OFF-MIXED',
        ];
        $id = $this->postJson(route('pos.checkout'), $payload)->assertOk()->json('sale.id');
        $this->postJson(route('pos.checkout'), $payload)->assertOk()->assertJsonPath('sale.id', $id);
        $this->assertSame(1, Sale::where('idempotency_key', 'mixed-offline-test')->count());
        $this->assertEquals(7.25, $this->cashRegister->fresh()->cash_sales);
        $this->assertEquals(12.75, $this->cashRegister->fresh()->transfer_sales);
    }

    public function test_pago_mixto_rechaza_importes_invalidos_sin_guardar_venta(): void
    {
        $product = $this->createProduct();
        Inventory::where('product_id', $product->id)->where('branch_id', $this->branch->id)
            ->update(['stock_quantity' => 10]);
        $base = [
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 10]],
            'payment_method' => 'mixto',
        ];
        foreach ([
            [['method' => 'efectivo', 'amount' => 5], ['method' => 'tarjeta', 'amount' => 10]],
            [['method' => 'efectivo', 'amount' => 15], ['method' => 'tarjeta', 'amount' => 10]],
            [['method' => 'efectivo', 'amount' => 10], ['method' => 'efectivo', 'amount' => 10]],
            [['method' => 'efectivo', 'amount' => -1], ['method' => 'tarjeta', 'amount' => 21]],
            [['method' => 'efectivo', 'amount' => 10.001], ['method' => 'tarjeta', 'amount' => 9.999]],
        ] as $payments) {
            $this->postJson(route('pos.checkout'), $base + ['payments' => $payments])->assertStatus(422);
        }
        $this->assertSame(0, Sale::count());
        $this->assertEquals(10, Inventory::where('product_id', $product->id)->value('stock_quantity'));
        $this->assertEquals(0, $this->cashRegister->fresh()->total_sales);
    }

    private function offlinePayload(Product $product): array
    {
        return [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
            'payment_method' => 'efectivo',
            'idempotency_key' => 'durable-context-test',
            'offline' => true,
            'context' => $this->context,
            'offline_ref' => 'OFF-CONTEXT',
        ];
    }

    public function test_sincroniza_en_la_caja_original_aunque_cambie_la_sucursal_activa(): void
    {
        $product = $this->createProduct();
        $other = Branch::create(['name' => 'Norte', 'is_active' => true]);
        $this->cashier->update(['current_branch_id' => $other->id]);
        $this->postJson(route('pos.checkout'), $this->offlinePayload($product))
            ->assertOk()->assertJsonPath('success', true);
        $sale = Sale::firstOrFail();
        $this->assertSame($this->branch->id, $sale->branch_id);
        $this->assertSame($this->cashRegister->id, $sale->cash_register_id);
        $this->assertSame($this->cashier->id, $sale->user_id);
    }

    public function test_no_adopta_cola_ajena_ni_contextos_manipulados_o_ausentes(): void
    {
        $payload = $this->offlinePayload($this->createProduct());
        $other = User::factory()->create(['username' => 'other_offline_admin', 'current_branch_id' => $this->branch->id]);
        $other->assignRole('Admin');
        $this->actingAs($other)->postJson(route('pos.checkout'), $payload)->assertForbidden();
        $this->actingAs($this->cashier);
        $modified = $payload;
        $modified['context']['cash_register_id'] = 999;
        $this->postJson(route('pos.checkout'), $modified)->assertForbidden();
        unset($payload['context']);
        $this->postJson(route('pos.checkout'), $payload)->assertStatus(409);
        $this->assertSame(0, Sale::count());
    }

    public function test_caja_original_cerrada_no_reasigna_la_venta_a_una_nueva(): void
    {
        $payload = $this->offlinePayload($this->createProduct());
        $this->cashRegister->update(['status' => 'cerrada', 'closed_at' => now()]);
        CashRegister::create([
            'branch_id' => $this->branch->id, 'user_id' => $this->cashier->id,
            'status' => 'abierta', 'opened_at' => now(), 'opening_amount' => 0,
        ]);
        $this->postJson(route('pos.checkout'), $payload)->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(0, Sale::count());
    }

    public function test_reintento_confirmado_funciona_con_caja_cerrada_y_producto_ya_inactivo(): void
    {
        $product = $this->createProduct();
        $payload = $this->offlinePayload($product);
        $id = $this->postJson(route('pos.checkout'), $payload)->assertOk()->json('sale.id');
        $this->cashRegister->update(['status' => 'cerrada', 'closed_at' => now()]);
        $product->update(['is_active' => false]);
        $this->postJson(route('pos.checkout'), $payload)->assertOk()->assertJsonPath('sale.id', $id);
        $this->assertSame(1, Sale::count());
        $this->assertEquals(10, $this->cashRegister->fresh()->cash_sales);
    }

    public function test_servidor_bloquea_cierre_hasta_que_todas_las_terminales_concilien(): void
    {
        $secondTerminal = '22222222-2222-4222-8222-222222222222';
        app(PosOfflineService::class)->enroll($this->cashRegister, $secondTerminal);
        $this->post(route('cash-register.store-close'), ['closing_amount' => 100])
            ->assertSessionHas('error');
        $this->assertSame('abierta', $this->cashRegister->fresh()->status);
        $this->postJson(route('cash-register.offline-clearance'), [
            'cash_register_id' => $this->cashRegister->id, 'terminal_id' => $this->context['terminal_id'],
            'pending_count' => 1,
        ])->assertStatus(422);
        foreach ([$this->context['terminal_id'], $secondTerminal] as $terminal) {
            $this->postJson(route('cash-register.offline-clearance'), [
                'cash_register_id' => $this->cashRegister->id, 'terminal_id' => $terminal, 'pending_count' => 0,
            ])->assertOk();
        }
        $this->post(route('cash-register.store-close'), ['closing_amount' => 100])->assertSessionHas('success');
        $this->assertSame('cerrada', $this->cashRegister->fresh()->status);
    }

    public function test_terminal_conciliada_no_acepta_nuevos_cobros_sin_activar_de_nuevo(): void
    {
        app(PosOfflineService::class)->release($this->cashRegister, $this->context['terminal_id']);
        $this->postJson(route('pos.checkout'), $this->offlinePayload($this->createProduct()))
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(0, Sale::count());
    }

    public function test_servicio_es_idempotente_incluso_si_el_controlador_no_detecta_el_reintento(): void
    {
        $payload = $this->offlinePayload($this->createProduct());
        $service = app(SaleService::class);
        $first = $service->processSale($payload['items'], $this->cashRegister, idempotencyKey: 'service-retry', offline: true);
        $second = $service->processSale($payload['items'], $this->cashRegister, idempotencyKey: 'service-retry', offline: true);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Sale::count());
        $this->assertEquals(10, $this->cashRegister->fresh()->cash_sales);
    }
}
