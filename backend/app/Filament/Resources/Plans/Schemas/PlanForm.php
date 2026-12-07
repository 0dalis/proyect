<?php

namespace App\Filament\Resources\Plans\Schemas;

use App\Enums\DatabaseTier;
use App\Enums\PlanModule;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        // Dos columnas fijas: datos del plan a la izquierda (2/3), visibilidad y módulos a la derecha (1/3)
        return $schema
            ->columns(3)
            ->components([
                Group::make()->columnSpan(['default' => 3, 'lg' => 2])->schema([
                    Section::make('Plan')
                        ->columns(3)
                        ->schema([
                            TextInput::make('name')->label('Nombre')->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn ($state, callable $set, $get) => $get('slug') ?: $set('slug', Str::slug($state)))
                                ->columnSpan(2),
                            TextInput::make('slug')->label('Identificador')->required()->unique(ignoreRecord: true),
                            Textarea::make('description')->label('Descripción')->rows(2)->columnSpanFull(),
                            TextInput::make('monthly_price')->label('Precio mensual')->required()->numeric()->minValue(0)->prefix('$'),
                            TextInput::make('trial_days')->label('Días de prueba')->numeric()->minValue(0)
                                ->placeholder('Global')
                                ->helperText('Vacío = los días globales.'),
                            Select::make('database_tier')
                                ->label('Base de datos')
                                ->options(DatabaseTier::class)
                                ->default(DatabaseTier::Basic)
                                ->helperText('Premium = BD dedicada.')
                                ->hintIcon('heroicon-o-information-circle', 'Free y Básico comparten base de datos; Plus comparte solo con Plus; Premium tiene una dedicada.')
                                ->required(),
                            TagsInput::make('features')->label('Características (landing)')
                                ->placeholder('Escribe y presiona Enter')
                                ->columnSpanFull(),
                        ]),
                    Section::make('Límites')
                        ->description('Lo que incluye el plan. Quien necesite más sube de plan o pide un plan a la medida. Cada empleado puede tener usuario para la app sin costo aparte.')
                        ->columns(2)
                        ->schema([
                            TextInput::make('included_employees')->label('Empleados incluidos')->required()->integer()->minValue(1),
                            TextInput::make('included_offices')->label('Oficinas incluidas')->integer()->minValue(1)
                                ->placeholder('Ilimitadas')->helperText('Vacío = ilimitadas (planes de pago).'),
                            TextInput::make('punch_photo_days')->label('Días que se guardan las fotos de checada')
                                ->required()->integer()->minValue(0)->maxValue(3650)->default(0)
                                ->helperText('0 = el plan no incluye la foto del lugar de trabajo. Los adjuntos de solicitudes se guardan siempre.'),
                        ]),
                    Section::make('Stripe')
                        ->description('Los llena plans:sync-stripe. Cámbialos solo si sabes lo que haces.')
                        ->columns(2)
                        ->collapsible()
                        ->collapsed()
                        ->schema([
                            TextInput::make('stripe_product_id')->label('Producto'),
                            TextInput::make('stripe_price_id')->label('Precio mensual'),
                            TextInput::make('stripe_yearly_price_id')->label('Precio anual'),
                        ]),
                ]),
                Group::make()->columnSpan(['default' => 3, 'lg' => 1])->schema([
                    Section::make('Visibilidad')
                        ->schema([
                            Toggle::make('is_active')->label('Activo')->default(true)
                                ->helperText('Inactivo: no se puede contratar.'),
                            Toggle::make('is_public')->label('Visible en la landing')->default(true),
                            TextInput::make('sort_order')->label('Orden')->integer()->default(0),
                        ]),
                    Section::make('Módulos')
                        ->description('Lo que no se marque se oculta del panel y la API lo rechaza.')
                        ->schema([
                            CheckboxList::make('modules')->hiddenLabel()
                                ->options(PlanModule::options())
                                ->bulkToggleable(),
                        ]),
                ]),
            ]);
    }
}
