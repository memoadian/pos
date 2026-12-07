<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\PosOfflineDevice;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class PosOfflineService
{
    public function enroll(CashRegister $register, string $terminalId): array
    {
        return DB::transaction(function () use ($register, $terminalId) {
            $register = CashRegister::whereKey($register->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $register->user_id === auth()->id(), 403);
            abort_unless($register->status === 'abierta', 409, 'La caja ya está cerrada.');
            $device = PosOfflineDevice::updateOrCreate([
                'cash_register_id' => $register->id, 'terminal_id' => $terminalId,
            ], ['user_id' => auth()->id(), 'released_at' => null]);
            $context = [
                'user_id' => auth()->id(),
                'branch_id' => $register->branch_id,
                'cash_register_id' => $register->id,
                'device_id' => $device->id,
                'terminal_id' => $terminalId,
            ];

            return [...$context, 'token' => Crypt::encryptString(json_encode($context))];
        });
    }

    public function resolve(array $context): array
    {
        try {
            $signed = json_decode(Crypt::decryptString($context['token'] ?? ''), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            abort(403, 'El contexto original de la venta no es válido.');
        }
        foreach (['user_id', 'branch_id', 'cash_register_id', 'device_id', 'terminal_id'] as $key) {
            abort_unless(isset($signed[$key], $context[$key]) && (string) $signed[$key] === (string) $context[$key], 403);
        }
        abort_unless((int) $signed['user_id'] === auth()->id(), 403, 'Inicia sesión con el usuario que cobró esta venta.');
        $register = CashRegister::findOrFail($signed['cash_register_id']);
        abort_unless((int) $register->user_id === auth()->id()
            && (int) $register->branch_id === (int) $signed['branch_id'], 403);
        abort_unless(app(BranchContextService::class)->availableBranches()->contains('id', $register->branch_id), 403);
        $device = PosOfflineDevice::whereKey($signed['device_id'])
            ->where('cash_register_id', $register->id)->where('terminal_id', $signed['terminal_id'])->firstOrFail();

        return [$register, $device];
    }

    public function release(CashRegister $register, string $terminalId): void
    {
        DB::transaction(function () use ($register, $terminalId) {
            CashRegister::whereKey($register->id)->lockForUpdate()->firstOrFail();
            PosOfflineDevice::where('cash_register_id', $register->id)
                ->where('terminal_id', $terminalId)->where('user_id', auth()->id())
                ->update(['released_at' => now()]);
        });
    }
}
