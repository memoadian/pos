<?php

namespace App\Http\Middleware;

use App\Models\CashRegister;
use App\Models\Sale;
use App\Services\BranchContextService;
use App\Services\PosOfflineService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOpenCashRegister
{
    public function __construct(private BranchContextService $branchContext)
    {
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();
        if ($request->routeIs('pos.checkout')) {
            abort_if($request->boolean('offline') && ! $request->filled('context'), 409,
                'Esta venta pendiente no identifica su caja original. Consérvala y solicita revisión; no se asignará a otra caja.');
            if ($request->filled('context')) {
                abort_unless(is_array($request->input('context')), 422);
                [$register, $device] = app(PosOfflineService::class)->resolve($request->input('context'));
                $request->merge(['current_cash_register' => $register]);
                $request->attributes->set('pos_offline_device', $device);
                if ($request->filled('idempotency_key')) {
                    $existing = Sale::where('idempotency_key', $request->input('idempotency_key'))->first();
                    if ($existing) {
                        abort_unless((int) $existing->user_id === $user->id
                            && (int) $existing->cash_register_id === $register->id, 403);
                        $request->attributes->set('replayed_sale', $existing);
                    }
                }

                return $next($request);
            }
        }
        $branch = $this->branchContext->current();
        if (!$branch) {
            return redirect()->route('dashboard')
                ->with('error', 'No tienes una sucursal asignada. Contacta al administrador.');
        }
        if (!$branch->is_active) {
            return redirect()->route('dashboard')
                ->with('error', 'Tu sucursal está inactiva.');
        }

        $openRegister = CashRegister::where('user_id', $user->id)
            ->where('branch_id', $branch->id)
            ->where('status', 'abierta')
            ->first();

        if (!$openRegister) {
            return redirect()->route('cash-register.index')
                ->with('error', 'Debes abrir una caja antes de realizar ventas.');
        }

        $request->merge(['current_cash_register' => $openRegister]);

        return $next($request);
    }
}
