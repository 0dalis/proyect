<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Filament\Resources\Coupons\CouponResource;
use App\Models\Coupon;
use App\Traits\functions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CreateCoupon extends CreateRecord
{
    protected static string $resource = CouponResource::class;

    // Si Stripe lo rechaza, tampoco se guarda aquí
    protected function handleRecordCreation(array $data): Model
    {
        DB::connection('central')->beginTransaction();

        try {
            $coupon = Coupon::query()->create($data);
            // Clase anónima: si la página usara el trait, Livewire expondría sus métodos públicos
            (new class { use functions; })->billingCreateCoupon($coupon);
            DB::connection('central')->commit();

            return $coupon;
        } catch (\Throwable $th) {
            DB::connection('central')->rollBack();
            Log::error('Cupones: Stripe rechazó el cupón', ['code' => $data['code'] ?? null, 'error' => $th->getMessage()]);

            $message = $th instanceof ValidationException ? collect($th->errors())->flatten()->first() : $th->getMessage();
            Notification::make()->danger()->title('No se pudo crear el cupón en Stripe')->body($message)->persistent()->send();

            throw new Halt;
        }
    }
}
