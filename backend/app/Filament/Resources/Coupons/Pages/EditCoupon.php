<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Filament\Resources\Coupons\CouponResource;
use App\Models\Coupon;
use App\Traits\functions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Log;

class EditCoupon extends EditRecord
{
    protected static string $resource = CouponResource::class;

    // Lo único que se sincroniza con Stripe al editar: si el código sigue activo
    protected function afterSave(): void
    {
        /** @var Coupon $coupon */
        $coupon = $this->getRecord();

        if (! $coupon->wasChanged('is_active')) {
            return;
        }

        try {
            (new class { use functions; })->billingSyncCouponActive($coupon);
        } catch (\Throwable $th) {
            Log::error('Cupones: no se pudo actualizar en Stripe', ['coupon' => $coupon->id, 'error' => $th->getMessage()]);
            Notification::make()->warning()->title('Se guardó aquí, pero Stripe no se actualizó')->body($th->getMessage())->persistent()->send();
        }
    }
}
