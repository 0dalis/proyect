<?php

namespace App\Filament\Resources\Coupons\Tables;

use App\Models\Coupon;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CouponsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->badge()->color('danger')->copyable()->searchable(),
                TextColumn::make('name')->label('Nombre')->searchable()
                    ->description(fn (Coupon $record) => $record->describe()),
                TextColumn::make('times_redeemed')->label('Usos')
                    ->formatStateUsing(fn (Coupon $record) => $record->times_redeemed.($record->max_redemptions ? " / {$record->max_redemptions}" : '')),
                TextColumn::make('expires_at')->label('Vence')->dateTime('d/m/Y H:i')->placeholder('No vence'),
                IconColumn::make('stripe_promotion_code_id')->label('En Stripe')->boolean()
                    ->getStateUsing(fn (Coupon $record) => filled($record->stripe_promotion_code_id))
                    ->tooltip(fn (Coupon $record) => $record->stripe_promotion_code_id ?? 'Creado sin Stripe (modo demo): no se puede usar con cobro real'),
                IconColumn::make('is_active')->label('Activo')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
