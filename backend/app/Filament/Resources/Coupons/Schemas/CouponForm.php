<?php

namespace App\Filament\Resources\Coupons\Schemas;

use App\Models\Coupon;
use App\Models\Plan;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class CouponForm
{
    public static function configure(Schema $schema): Schema
    {
        // Stripe no deja cambiar el descuento de un cupón ya creado: al editar solo cambia el nombre y si está activo
        return $schema
            ->components([
                Section::make('Cupón')
                    ->columns(2)
                    ->description(fn (string $operation) => $operation === 'edit'
                        ? 'El código y el descuento ya no se pueden cambiar (así funciona Stripe). Si necesitas otro descuento, crea un cupón nuevo.'
                        : null)
                    ->schema([
                        TextInput::make('code')->label('Código')->required()
                            ->helperText('Lo que escribe el cliente. Solo letras, números, guion y guion bajo.')
                            ->regex('/^[A-Za-z0-9_-]{3,40}$/')
                            ->validationMessages(['regex' => 'Usa de 3 a 40 letras, números, guion o guion bajo.'])
                            ->dehydrateStateUsing(fn (?string $state) => Coupon::normalize($state))
                            ->unique(ignoreRecord: true)
                            ->disabledOn('edit'),
                        TextInput::make('name')->label('Nombre interno')->required()->maxLength(120)
                            ->placeholder('Buen Fin 2026'),
                        ToggleButtons::make('discount_type')->label('Tipo de descuento')
                            ->options(Coupon::TYPES)
                            ->default(Coupon::PERCENT)
                            ->inline()->required()->live()
                            ->disabledOn('edit'),
                        TextInput::make('value')->label('Descuento')->required()->numeric()
                            ->minValue(0.01)
                            ->maxValue(fn (Get $get) => $get('discount_type') === Coupon::PERCENT ? 100 : null)
                            ->prefix(fn (Get $get) => $get('discount_type') === Coupon::AMOUNT ? '$' : null)
                            ->suffix(fn (Get $get) => $get('discount_type') === Coupon::PERCENT ? '%' : 'MXN')
                            ->disabledOn('edit'),
                        Select::make('duration')->label('¿En qué cobros aplica?')
                            ->options(Coupon::DURATIONS)
                            ->default(Coupon::ONCE)
                            ->required()->live()
                            ->disabledOn('edit'),
                        TextInput::make('duration_in_months')->label('Meses')->integer()->minValue(1)->maxValue(36)
                            ->visible(fn (Get $get) => $get('duration') === Coupon::REPEATING)
                            ->required(fn (Get $get) => $get('duration') === Coupon::REPEATING)
                            ->disabledOn('edit'),
                    ]),
                Section::make('Restricciones')
                    ->columns(2)
                    ->schema([
                        CheckboxList::make('plan_ids')->label('Planes donde aplica')
                            ->helperText('Si no marcas ninguno, aplica a todos los planes de pago.')
                            ->options(fn () => Plan::query()->where('monthly_price', '>', 0)->orderBy('sort_order')->pluck('name', 'id')->all())
                            ->columnSpanFull()
                            ->disabledOn('edit'),
                        TextInput::make('max_redemptions')->label('Usos máximos')->integer()->minValue(1)
                            ->helperText('Vacío = sin límite.')
                            ->disabledOn('edit'),
                        DateTimePicker::make('expires_at')->label('Vence')->native(false)
                            ->minDate(now())
                            ->helperText('Vacío = no vence.')
                            ->disabledOn('edit'),
                        Toggle::make('is_active')->label('Activo')->default(true)
                            ->helperText('Desactívalo para que ya no se pueda usar.'),
                    ]),
            ]);
    }
}
