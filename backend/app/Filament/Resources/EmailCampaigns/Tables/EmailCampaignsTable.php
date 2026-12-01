<?php

namespace App\Filament\Resources\EmailCampaigns\Tables;

use App\Filament\Resources\EmailCampaigns\CampaignActions;
use App\Models\EmailCampaign;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmailCampaignsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            // El avance del envío se actualiza solo
            ->poll(fn () => EmailCampaign::query()->where('status', '!=', EmailCampaign::DRAFT)
                ->whereRaw('sent_count + failed_count < recipients_count')->exists() ? '5s' : null)
            ->columns([
                TextColumn::make('name')->label('Correo')->searchable()
                    ->description(fn (EmailCampaign $record) => $record->subject),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => EmailCampaign::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        EmailCampaign::SENT => 'success',
                        EmailCampaign::SENDING => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('sent_count')->label('Enviados')
                    ->formatStateUsing(fn (EmailCampaign $record) => $record->isDraft() ? '—'
                        : "{$record->sent_count} / {$record->recipients_count}".($record->failed_count ? " ({$record->failed_count} fallidos)" : '')),
                TextColumn::make('sent_at')->label('Enviado')->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make()->label(fn (EmailCampaign $record) => $record->isDraft() ? 'Editar' : 'Ver'),
                CampaignActions::test(),
                CampaignActions::send(),
                ReplicateAction::make()->label('Duplicar')
                    ->excludeAttributes(['status', 'recipients_count', 'sent_count', 'failed_count', 'sent_at'])
                    ->beforeReplicaSaved(fn (EmailCampaign $replica) => $replica->name = $replica->name.' (copia)'),
                DeleteAction::make(),
            ]);
    }
}
