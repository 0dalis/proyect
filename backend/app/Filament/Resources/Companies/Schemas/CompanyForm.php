<?php

namespace App\Filament\Resources\Companies\Schemas;

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\Plan;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CompanyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Empresa')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nombre')->required(),
                        Select::make('status')->label('Estado')->options(CompanyStatus::class)->required(),
                        Select::make('plan_id')
                            ->label('Plan')
                            ->required()
                            // Cambiar de tipo de BD se hace desde Suscripción: subir a Premium copia los datos
                            // a la base dedicada en la ventana de companies:move-to-dedicated
                            ->options(fn (?Company $record) => Plan::query()
                                ->when($record?->database, fn ($query) => $query->where('database_tier', $record->plan->database_tier))
                                ->pluck('name', 'id'))
                            ->helperText('Solo se muestran planes con el mismo tipo de base de datos.'),
                        DateTimePicker::make('trial_ends_at')->label('Fin de la prueba'),
                    ]),
                Section::make('Plan a la medida')
                    ->description('Solo para acuerdos especiales. Vacío = los límites del plan. Nunca baja lo que el plan ya incluye.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('custom_employee_limit')->label('Límite de empleados')->integer()->minValue(1)
                            ->placeholder(fn (?Company $record) => $record ? "Del plan: {$record->plan->included_employees}" : null),
                        TextInput::make('custom_office_limit')->label('Límite de oficinas')->integer()->minValue(1)
                            ->placeholder(fn (?Company $record) => $record ? 'Del plan: '.($record->plan->included_offices ?? 'ilimitadas') : null),
                    ]),
                Section::make('Módulos')
                    ->columns(3)
                    ->schema([
                        Toggle::make('employees_can_use_web')->label('Empleados pueden usar la web'),
                    ]),
            ]);
    }
}
