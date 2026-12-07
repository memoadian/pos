<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\Inventory;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\BranchContextService;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(BranchContextService $branchContext)
    {
        $user = auth()->user();
        $branch = $branchContext->current($user);
        $branchId = $branch?->id;

        // Ventas de hoy
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();

        $branchSales = Sale::completed()->where('branch_id', $branchId);
        $salesTodayQuery = (clone $branchSales)->whereDate('created_at', $today);
        $salesYesterdayQuery = (clone $branchSales)->whereDate('created_at', $yesterday);

        $salesToday = $salesTodayQuery->sum('total');
        $salesYesterday = $salesYesterdayQuery->sum('total');

        $salesChange = $salesYesterday > 0 ? (($salesToday - $salesYesterday) / $salesYesterday) * 100 : null;

        // Productos vendidos hoy (suma de cantidades de sale_items)
        $productsSoldToday = SaleItem::whereIn('sale_id', (clone $salesTodayQuery)->select('id'))->sum('quantity');

        // Caja abierta del usuario
        $cashRegister = CashRegister::where('user_id', $user->id)
            ->where('branch_id', $branchId)
            ->where('status', 'abierta')
            ->first();

        // Stock bajo - Productos con stock crítico (menos de 10 unidades o sin stock)
        $lowStockThreshold = 10;
        $lowStockCount = Inventory::where('branch_id', $branchId)
            ->where('stock_quantity', '<', $lowStockThreshold)->count();

        // Actividad reciente - Últimas 10 ventas del día
        $recentSales = (clone $salesTodayQuery)->with('user')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return view('dashboard', [
            'salesToday' => $salesToday,
            'salesYesterday' => $salesYesterday,
            'salesChange' => $salesChange,
            'productsSoldToday' => $productsSoldToday,
            'dashboardBranch' => $branch,
            'cashAmount' => $cashRegister?->expected_amount,
            'digitalAmount' => ($cashRegister?->card_sales ?? 0) + ($cashRegister?->transfer_sales ?? 0),
            'lowStockCount' => $lowStockCount,
            'recentSales' => $recentSales,
        ]);
    }
}
