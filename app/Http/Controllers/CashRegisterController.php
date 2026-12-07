<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashRegisterMovementRequest;
use App\Http\Requests\CloseCashRegisterRequest;
use App\Http\Requests\OpenCashRegisterRequest;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Services\BranchContextService;
use App\Services\CashRegisterService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CashRegisterController extends Controller
{
    public function __construct(protected BranchContextService $branchContext) {}

    /**
     * Ver estado de caja actual
     */
    public function index()
    {
        $user = auth()->user();
        $branch = $this->branchContext->current();

        // Sin sucursal resuelta: vista vacía con opción de ir al historial
        if (! $branch) {
            return redirect()->route('dashboard')
                ->with('error', 'No tienes una sucursal asignada.');
        }

        $openRegister = CashRegister::with(['branch', 'sales.items', 'expenses.user'])
            ->where('user_id', $user->id)
            ->where('branch_id', $branch->id)
            ->where('status', 'abierta')
            ->first();

        $recentRegisters = CashRegister::with('branch')
            ->where('user_id', $user->id)
            ->where('status', 'cerrada')
            ->orderBy('closed_at', 'desc')
            ->take(5)
            ->get();

        return view('cash-register.index', compact('openRegister', 'recentRegisters'));
    }

    /**
     * Formulario para abrir caja
     */
    public function open()
    {
        $user = auth()->user();
        $branch = $this->branchContext->current();

        if (! $branch) {
            return redirect()->route('dashboard')
                ->with('error', 'No tienes una sucursal asignada.');
        }

        // Verificar si ya tiene caja abierta
        $existingOpen = CashRegister::where('user_id', $user->id)
            ->where('branch_id', $branch->id)
            ->where('status', 'abierta')
            ->exists();

        if ($existingOpen) {
            return redirect()->route('cash-register.index')
                ->with('error', 'Ya tienes una caja abierta.');
        }

        return view('cash-register.open', [
            'branch' => $branch,
        ]);
    }

    /**
     * Procesar apertura de caja
     */
    public function storeOpen(OpenCashRegisterRequest $request)
    {
        $user = auth()->user();
        $service = new CashRegisterService;

        $branchId = $this->branchContext->currentId();

        // El input trae solo la fecha; se le pega la hora actual para que la caja
        // tenga una marca de tiempo coherente. Sin fecha => apertura ahora.
        $openedAt = $request->filled('opened_at')
            ? $request->date('opened_at')->setTimeFrom(now())
            : null;

        try {
            $service->openCashRegister(
                branchId: $branchId,
                userId: $user->id,
                amount: (float) $request->opening_amount,
                notes: $request->opening_notes,
                openedAt: $openedAt,
            );

            return redirect()->route('pos.index')
                ->with('success', 'Caja abierta exitosamente. ¡Listo para vender!');

        } catch (\Exception $e) {
            return back()->withInput()
                ->with('error', 'Error al abrir la caja: '.$e->getMessage());
        }
    }

    /**
     * Formulario para cerrar caja
     */
    public function close()
    {
        $user = auth()->user();

        $openRegister = CashRegister::with(['sales.items', 'branch', 'movements', 'expenses'])
            ->where('user_id', $user->id)
            ->where('branch_id', $this->branchContext->currentId())
            ->where('status', 'abierta')
            ->first();

        if (! $openRegister) {
            return redirect()->route('cash-register.index')
                ->with('error', 'No tienes una caja abierta.');
        }

        // Calcular totales por método de pago
        $salesByMethod = $openRegister->sales->where('status', 'completada')->groupBy('payment_method')->map(function ($sales) {
            return [
                'count' => $sales->count(),
                'total' => $sales->sum('total'),
            ];
        });

        // Obtener movimientos aprobados e información de la caja
        $service = new CashRegisterService;
        $stats = $service->getCashRegisterStats($openRegister);

        return view('cash-register.close', compact('openRegister', 'salesByMethod', 'stats'));
    }

    /**
     * Procesar cierre de caja
     */
    public function prepareOfflineClose(Request $request)
    {
        $validated = $request->validate([
            'cash_register_id' => 'required|integer',
            'terminal_id' => 'required|uuid',
            'pending_count' => 'required|integer|in:0',
        ]);
        $register = CashRegister::whereKey($validated['cash_register_id'])
            ->where('user_id', $request->user()->id)->where('status', 'abierta')->firstOrFail();
        app(\App\Services\PosOfflineService::class)->release($register, $validated['terminal_id']);

        return response()->json(['success' => true]);
    }

    public function storeClose(CloseCashRegisterRequest $request)
    {
        $user = auth()->user();

        $openRegister = CashRegister::where('user_id', $user->id)
            ->where('branch_id', $this->branchContext->currentId())
            ->where('status', 'abierta')
            ->first();

        if (! $openRegister) {
            return redirect()->route('cash-register.index')
                ->with('error', 'No tienes una caja abierta.');
        }

        // La fecha de cierre es ajustable únicamente por administradores. Si
        // se elige un día pasado se guarda al final de ese día para que quede
        // después de la apertura; si es hoy se conserva la hora actual.
        $closedAt = null;
        if ($user->hasRole('Admin') && $request->filled('closed_at')) {
            $closedDate = Carbon::parse($request->input('closed_at'));
            $closedAt = $closedDate->isToday()
                ? $closedDate->setTimeFrom(now())
                : $closedDate->endOfDay();
        }

        try {
            $service = new CashRegisterService;
            $closedRegister = $service->closeCashRegister(
                cashRegister: $openRegister,
                closingAmount: (float) $request->closing_amount,
                notes: $request->closing_notes,
                closedAt: $closedAt,
            );

            // Calcular la diferencia
            $difference = $closedRegister->difference;

            $message = 'Caja cerrada exitosamente.';
            if ($difference != 0) {
                $diffFormatted = number_format(abs($difference), 2);
                $message .= $difference > 0
                    ? " Sobrante: \${$diffFormatted}"
                    : " Faltante: \${$diffFormatted}";
            }

            return redirect()->route('cash-register.index')
                ->with('success', $message);

        } catch (\Exception $e) {
            return back()->withInput()
                ->with('error', 'Error al cerrar la caja: '.$e->getMessage());
        }
    }

    /**
     * Detalle de una caja registradora
     */
    public function show(CashRegister $cashRegister)
    {
        $this->authorize('view', $cashRegister);

        $cashRegister->load(['branch', 'user', 'sales.items.product', 'movements.user', 'movements.approver', 'expenses.user']);

        $service = new CashRegisterService;
        $stats = $service->getCashRegisterStats($cashRegister);

        return view('cash-register.show', compact('cashRegister', 'stats'));
    }

    /**
     * Reabrir una caja cerrada (solo Admin)
     */
    public function reopen(CashRegister $cashRegister)
    {
        $this->authorize('reopen', $cashRegister);

        try {
            (new CashRegisterService)->reopenCashRegister($cashRegister);
        } catch (\Exception $e) {
            return back()->with('error', 'No se pudo reabrir la caja: '.$e->getMessage());
        }

        return redirect()->route('cash-register.show', $cashRegister)
            ->with('success', 'Caja reabierta. Puede recibir ventas y movimientos de nuevo.');
    }

    /**
     * Eliminar una caja de prueba (solo Admin, solo sin ventas)
     */
    public function destroy(CashRegister $cashRegister)
    {
        $this->authorize('delete', $cashRegister);

        try {
            (new CashRegisterService)->deleteCashRegister($cashRegister);
        } catch (\Exception $e) {
            return back()->with('error', 'No se pudo eliminar la caja: '.$e->getMessage());
        }

        return redirect()->route('cash-registers.history')
            ->with('success', "Caja #{$cashRegister->id} eliminada.");
    }

    /**
     * Registrar un movimiento de caja (AJAX)
     */
    public function addMovement(CashRegisterMovementRequest $request)
    {
        $user = auth()->user();

        // Obtener la caja abierta del usuario
        $cashRegister = CashRegister::where('user_id', $user->id)
            ->where('branch_id', $this->branchContext->currentId())
            ->where('status', 'abierta')
            ->first();

        if (! $cashRegister) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes una caja abierta.',
            ], 400);
        }

        try {
            $service = new CashRegisterService;
            $movement = $service->registerMovement(
                cashRegister: $cashRegister,
                type: $request->type,
                amount: (float) $request->amount,
                reason: $request->reason,
                notes: $request->notes,
                userId: $user->id,
            );

            return response()->json([
                'success' => true,
                'message' => 'Movimiento registrado correctamente. El administrador debe aprobarlo.',
                'movement' => [
                    'id' => $movement->id,
                    'type' => $movement->type,
                    'amount' => number_format($movement->amount, 2),
                    'reason' => $movement->reason,
                    'status' => $movement->status,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar el movimiento: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Aprobar un movimiento de caja.
     * Responde JSON al panel "Mi Caja" (AJAX) y redirige con flash cuando se
     * aprueba desde el detalle de la caja (formulario), donde el admin
     * desatasca los movimientos de otro cajero para que pueda cerrar.
     */
    public function approveMovement(Request $request, CashRegisterMovement $movement)
    {
        $this->authorize('approve', $movement);

        try {
            $approved = (new CashRegisterService)->approveMovement($movement);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Movimiento aprobado correctamente.',
                    'movement' => [
                        'id' => $approved->id,
                        'status' => $approved->status,
                        'approved_at' => $approved->approved_at->format('d/m/Y H:i'),
                    ],
                ]);
            }

            return back()->with('success', 'Movimiento aprobado correctamente.');
        } catch (\Exception $e) {
            $message = 'Error al aprobar el movimiento: '.$e->getMessage();

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $message], 500)
                : back()->with('error', $message);
        }
    }

    /**
     * Rechazar un movimiento de caja. Misma doble respuesta que approveMovement.
     */
    public function rejectMovement(Request $request, CashRegisterMovement $movement)
    {
        $this->authorize('reject', $movement);

        try {
            $rejected = (new CashRegisterService)->rejectMovement($movement);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Movimiento rechazado correctamente.',
                    'movement' => [
                        'id' => $rejected->id,
                        'status' => $rejected->status,
                        'approved_at' => $rejected->approved_at->format('d/m/Y H:i'),
                    ],
                ]);
            }

            return back()->with('success', 'Movimiento rechazado correctamente.');
        } catch (\Exception $e) {
            $message = 'Error al rechazar el movimiento: '.$e->getMessage();

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $message], 500)
                : back()->with('error', $message);
        }
    }

    /**
     * Historial de cajas (solo Admin)
     */
    public function history(Request $request)
    {
        $this->authorize('viewAny', CashRegister::class);

        $query = CashRegister::with(['user', 'branch'])
            ->withCount('sales')
            ->orderBy('opened_at', 'desc');

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $registers = $query->paginate(20);

        // Cajas abiertas ahora mismo (todas, de cualquier usuario)
        $openRegisters = CashRegister::with(['user', 'branch'])
            ->where('status', 'abierta')
            ->withCount(['movements as pending_movements_count' => fn ($q) => $q->where('status', 'pendiente')])
            ->orderBy('opened_at')
            ->get();

        // Obtener sucursales y usuarios para los filtros
        $branches = \App\Models\Branch::where('is_active', true)->orderBy('name')->get();
        $users = \App\Models\User::whereHas('roles')
            ->orderBy('name')
            ->limit(100)
            ->get();

        return view('cash-register.history', compact('registers', 'openRegisters', 'branches', 'users'));
    }
}
