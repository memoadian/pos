<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardBranchTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_dashboard_muestra_ventas_y_caja_de_la_sucursal_activa(): void
    {
        Role::create(['name' => 'Admin']);
        $centro = Branch::create(['name' => 'Centro', 'address' => 'Calle 1', 'is_active' => true]);
        $norte = Branch::create(['name' => 'Norte', 'address' => 'Calle 2', 'is_active' => true]);
        $admin = User::factory()->create([
            'username' => 'admin_dashboard',
            'branch_id' => $centro->id,
            'current_branch_id' => $centro->id,
        ]);
        $admin->assignRole('Admin');

        $register = CashRegister::create([
            'branch_id' => $centro->id,
            'user_id' => $admin->id,
            'status' => 'abierta',
            'opened_at' => now(),
            'opening_amount' => 500,
            'cash_sales' => 60,
            'card_sales' => 40,
        ]);
        Sale::create([
            'branch_id' => $centro->id,
            'user_id' => $admin->id,
            'cash_register_id' => $register->id,
            'status' => 'completada',
            'subtotal' => 100,
            'total' => 100,
            'payment_method' => 'efectivo',
        ]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('salesToday', 100)
            ->assertViewHas('cashAmount', 560.0)
            ->assertViewHas('digitalAmount', 40)
            ->assertSee('Resumen de hoy · Centro');

        $this->post(route('branch-context.switch'), ['branch_id' => $norte->id])->assertRedirect();
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('dashboardBranch', fn (Branch $branch) => $branch->is($norte))
            ->assertViewHas('salesToday', 0)
            ->assertViewHas('cashAmount', fn ($amount) => $amount === null)
            ->assertSee('Sin caja abierta en esta sucursal');
    }
}
