<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;
use App\Policies\Concerns\AuthorizesWithPermissions;
use App\Services\BranchContextService;

class SalePolicy
{
    use AuthorizesWithPermissions;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Vendedor')
            || $this->check($user, 'ver ventas')
            || $this->check($user, 'usar punto de venta');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user) && $this->canAccessBranch($user, $sale);
    }

    public function editPayment(User $user, Sale $sale): bool
    {
        return $this->viewAny($user) && $this->canAccessBranch($user, $sale) && ! $sale->isCancelled();
    }

    private function canAccessBranch(User $user, Sale $sale): bool
    {
        return $user->hasRole('Admin')
            || app(BranchContextService::class)->availableBranches($user)->contains('id', $sale->branch_id);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->check($user, 'usar punto de venta');
    }

    /**
     * Determine whether the user can update the model (devoluciones futuras).
     */
    public function update(User $user, Sale $sale): bool
    {
        return $this->check($user, 'cancelar ventas');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Sale $sale): bool
    {
        return $user->hasRole('Admin');
    }

    /**
     * Determine whether the user can cancel the sale.
     * El caso "ya cancelada" lo maneja SaleService con un error amistoso,
     * no un 403.
     */
    public function cancel(User $user, Sale $sale): bool
    {
        return $this->check($user, 'cancelar ventas') && $this->canAccessBranch($user, $sale);
    }
}
