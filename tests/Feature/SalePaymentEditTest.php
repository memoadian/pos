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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalePaymentEditTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $otherSeller;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::create(['name' => 'Vendedor']);
        Role::create(['name' => 'Admin']);
        $branch = Branch::create(['name' => 'Centro', 'address' => 'Calle 1', 'is_active' => true]);
        Branch::create(['name' => 'Norte', 'address' => 'Calle 2', 'is_active' => true]);
        $this->seller = User::factory()->create(['username' => 'seller_edit', 'branch_id' => $branch->id]);
        $this->seller->assignRole('Vendedor');
        $this->otherSeller = User::factory()->create(['username' => 'other_seller_edit', 'branch_id' => $branch->id]);
        $this->otherSeller->assignRole('Vendedor');
        $this->register = CashRegister::create([
            'branch_id' => $branch->id, 'user_id' => $this->otherSeller->id,
            'opened_at' => now(), 'opening_amount' => 100, 'status' => 'abierta',
        ]);
        $department = Department::create(['name' => 'Abarrotes']);
        $type = SaleType::create(['name' => 'Pieza', 'base_unit' => 'pza', 'is_active' => true]);
        $this->product = Product::create([
            'department_id' => $department->id, 'barcode' => '123', 'name' => 'Producto',
            'sale_type_id' => $type->id, 'unit_base' => 'pza', 'price_retail' => 100,
            'price_wholesale' => 100, 'price_super_wholesale' => 0, 'cost' => 50, 'is_active' => true,
        ]);
        Inventory::where('product_id', $this->product->id)->update(['stock_quantity' => 10]);
        $this->actingAs($this->otherSeller);
    }

    private function sell(): Sale
    {
        return app(SaleService::class)->processSale(
            items: [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100]],
            cashRegister: $this->register->fresh(),
            paymentMethod: 'tarjeta',
        );
    }

    public function test_numero_de_venta_enlaza_al_detalle_incluso_al_filtrar(): void
    {
        $sale = $this->sell();
        $this->actingAs($this->seller);
        $this->get(route('sales.index'))->assertOk()->assertSeeInOrder([
            'href="'.route('sales.show', $sale).'"',
            'aria-label="Ver detalle de venta #'.$sale->id.'">#'.$sale->id.'</a>',
        ], false);
        $this->getJson(route('sales.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('rows', fn ($rows) => str_contains(
                $rows, 'aria-label="Ver detalle de venta #'.$sale->id.'">#'.$sale->id.'</a>'
            ) && str_contains($rows, 'href="'.route('sales.show', $sale).'"'));
        $this->get(route('sales.show', $sale))->assertOk();
    }

    public function test_vendedor_corrige_venta_ajena_de_sucursal_y_caja_cerrada(): void
    {
        $sale = $this->sell();
        $this->register->update(['status' => 'cerrada', 'closing_amount' => 100, 'closed_at' => now()]);
        $this->actingAs($this->seller);

        $this->get(route('sales.index'))->assertOk()->assertSee('Cambiar método de pago')->assertSee('data-payment-form');
        $this->getJson(route('sales.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('rows', fn ($rows) => str_contains($rows, 'data-payment-form'));
        $this->get(route('sales.payment.edit', $sale))->assertOk()->assertSee('Esta caja ya está cerrada');
        $this->put(route('sales.payment.update', $sale), [
            'payment_method' => 'mixto',
            'amounts' => ['efectivo' => '30.25', 'tarjeta' => '0', 'transferencia' => '69.75'],
        ])->assertRedirect(route('sales.show', $sale));

        $register = $this->register->fresh();
        $this->assertEquals(100, $register->total_sales);
        $this->assertEquals(30.25, $register->cash_sales);
        $this->assertEquals(0, $register->card_sales);
        $this->assertEquals(69.75, $register->transfer_sales);
        $this->assertEquals(100, $register->closing_amount);
        $this->assertEquals(9, Inventory::where('product_id', $this->product->id)->where('branch_id', $register->branch_id)->value('stock_quantity'));
        $this->assertSame('mixto', $sale->fresh()->payment_method);
        $this->assertEquals(2, $sale->payments()->count());
        $change = $sale->paymentChanges()->firstOrFail();
        $this->assertSame($this->seller->id, $change->user_id);
        $this->assertSame(['tarjeta' => '100.00'], $change->before['payments']);
        $this->assertSame(['efectivo' => '30.25', 'transferencia' => '69.75'], $change->after['payments']);
        $this->get(route('sales.show', $sale))->assertOk()->assertSee('Cambios de pago')->assertSee('69.75');
        $admin = User::factory()->create(['username' => 'report_admin', 'current_branch_id' => $register->branch_id]);
        $admin->assignRole('Admin');
        $this->actingAs($admin)->get(route('reports.index'))->assertOk()
            ->assertViewHas('paymentTotals', fn ($totals) => $totals === [
                'cash' => 30.25, 'card' => 0.0, 'transfer' => 69.75,
            ]);
        $this->actingAs($this->seller);

        $this->putJson(route('sales.payment.update', $sale), ['payment_method' => 'efectivo'])
            ->assertOk()->assertJsonPath('payment_method', 'efectivo')->assertJsonCount(0, 'payments');
        $this->assertEquals(100, $this->register->fresh()->cash_sales);
        $this->assertEquals(0, $this->register->fresh()->transfer_sales);
        $this->assertSame(0, $sale->payments()->count());
        $this->assertSame(2, $sale->paymentChanges()->count());
        $this->put(route('sales.payment.update', $sale), ['payment_method' => 'efectivo']);
        $this->assertSame(2, $sale->paymentChanges()->count());

        app(SaleService::class)->cancelSale($sale->fresh(), null, $this->seller->id);
        $this->assertEquals(0, $this->register->fresh()->cash_sales);
        $this->assertEquals(0, $this->register->fresh()->total_sales);
    }

    public function test_no_permite_editar_otra_sucursal_ni_ventas_canceladas(): void
    {
        $sale = $this->sell();
        $foreign = User::factory()->create(['username' => 'foreign_seller', 'branch_id' => Branch::where('name', 'Norte')->firstOrFail()->id]);
        $foreign->assignRole('Vendedor');
        $this->actingAs($foreign);
        $this->get(route('sales.index'))->assertOk()->assertDontSee('#'.$sale->id);
        $this->get(route('sales.show', $sale))->assertForbidden();
        $this->get(route('sales.payment.edit', $sale))->assertForbidden();
        $this->put(route('sales.payment.update', $sale), ['payment_method' => 'efectivo'])->assertForbidden();
        $this->actingAs($this->seller);
        app(SaleService::class)->cancelSale($sale, null, $this->seller->id);
        $this->put(route('sales.payment.update', $sale), ['payment_method' => 'efectivo'])->assertForbidden();
        $this->assertSame(0, $sale->paymentChanges()->count());
    }

    public function test_rechaza_desgloses_incorrectos_sin_modificar_la_caja(): void
    {
        $sale = $this->sell();
        $this->actingAs($this->seller);
        foreach ([
            ['efectivo' => '30', 'tarjeta' => '60'],
            ['efectivo' => '30', 'tarjeta' => '71'],
            ['efectivo' => '100'],
            ['efectivo' => '-1', 'tarjeta' => '101'],
            ['efectivo' => '50.001', 'tarjeta' => '49.999'],
        ] as $amounts) {
            $this->from(route('sales.payment.edit', $sale))
                ->put(route('sales.payment.update', $sale), ['payment_method' => 'mixto', 'amounts' => $amounts])
                ->assertRedirect(route('sales.payment.edit', $sale));
            $this->assertSame('tarjeta', $sale->fresh()->payment_method);
            $this->assertEquals(100, $this->register->fresh()->card_sales);
            $this->assertEquals(0, $this->register->fresh()->cash_sales);
            $this->assertSame(0, $sale->paymentChanges()->count());
        }
        $this->putJson(route('sales.payment.update', $sale), [
            'payment_method' => 'mixto', 'amounts' => ['efectivo' => 20, 'tarjeta' => 30],
        ])->assertStatus(422)->assertJsonPath('message', 'Los importes de al menos dos métodos deben sumar exactamente el total de la venta.');
    }
}
