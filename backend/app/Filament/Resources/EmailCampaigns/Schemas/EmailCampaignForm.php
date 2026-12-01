<?php

namespace App\Filament\Resources\EmailCampaigns\Schemas;

use App\Enums\CompanyStatus;
use App\Models\EmailCampaign;
use App\Models\Plan;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class EmailCampaignForm
{
    public static function configure(Schema $schema): Schema
    {
        $locked = fn (?EmailCampaign $record) => $record !== null && ! $record->isDraft();
        $variables = collect(EmailCampaign::VARIABLES)->map(fn ($label, $tag) => "{$tag} = {$label}")->join(' · ');

        return $schema
            ->components([
                // Cada sección a todo lo ancho: el editor necesita espacio
                Section::make('Correo')
                    ->columnSpanFull()
                    ->columns(2)
                    ->disabled($locked)
                    ->schema([
                        TextInput::make('name')->label('Nombre interno')->required()->maxLength(120)
                            ->placeholder('Promoción Buen Fin'),
                        TextInput::make('subject')->label('Asunto')->required()->maxLength(160)
                            ->placeholder('{nombre}, tu plan con 30% de descuento')
                            ->helperText('Puedes usar {nombre}, {empresa} y {plan}.'),
                    ]),
                Section::make('Destinatarios')
                    ->description('Dueños de empresa con correo confirmado. Nunca se envía a quien se dio de baja ni a empresas en eliminación.')
                    ->columnSpanFull()
                    ->columns(3)
                    ->disabled($locked)
                    ->schema([
                        CheckboxList::make('plan_ids')->label('Planes')
                            ->helperText('Sin marcar = todos los planes.')
                            ->options(fn () => Plan::query()->orderBy('sort_order')->pluck('name', 'id')->all())
                            ->live(),
                        CheckboxList::make('statuses')->label('Estado de la empresa')
                            ->helperText('Sin marcar = todos los estados.')
                            ->options(collect(CompanyStatus::cases())
                                ->reject(fn (CompanyStatus $status) => in_array($status, [CompanyStatus::Pending, CompanyStatus::DeletionPending], true))
                                ->mapWithKeys(fn (CompanyStatus $status) => [$status->value => $status->label()])
                                ->all())
                            ->live(),
                        TextEntry::make('recipients_preview')->label('Lo recibirán')
                            ->state(fn (Get $get) => number_format(EmailCampaign::recipientsFor($get('plan_ids') ?? [], $get('statuses') ?? [])->count()).' dueños')
                            ->size('lg')->weight('bold')->color('primary'),
                    ]),
                Section::make('Diseño')
                    ->columnSpanFull()
                    ->description("Arrastra bloques del panel derecho (en «AsistControl» están el cupón, el botón y el pie con baja). Haz clic en un texto para editarlo; en el panel de estilos cambias color, tamaño y alineación. Variables: {$variables}.")
                    ->schema([
                        ViewField::make('html')->hiddenLabel()
                            ->view('filament.forms.email-designer')
                            ->required()
                            ->validationMessages(['required' => 'Diseña el correo antes de guardar.'])
                            ->disabled($locked),
                        Hidden::make('design'),
                    ]),
            ]);
    }
}
