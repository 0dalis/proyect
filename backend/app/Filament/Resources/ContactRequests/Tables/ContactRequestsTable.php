<?php

namespace App\Filament\Resources\ContactRequests\Tables;

use App\Models\ContactRequest;
use App\Models\SuperAdminAuditLog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Quién escribió, qué necesita y si ya se le atendió. Desde aquí se le
 * escribe por WhatsApp.
 */
class ContactRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nombre')
                    ->description(fn (ContactRequest $record) => $record->company)
                    ->searchable(['name', 'company']),
                TextColumn::make('phone')->label('Contacto')
                    ->description(fn (ContactRequest $record) => $record->email)
                    ->searchable(['phone', 'email']),
                TextColumn::make('employees')->label('Tamaño')
                    ->formatStateUsing(fn (ContactRequest $record) => self::size($record))
                    ->placeholder('—'),
                TextColumn::make('source')->label('Sitio')->badge()
                    ->formatStateUsing(fn (string $state) => ContactRequest::SOURCES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'jaly' ? 'warning' : 'info'),
                TextColumn::make('message')->label('Mensaje')->placeholder('Sin mensaje')->wrap()->limit(160),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => ContactRequest::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => $state === ContactRequest::ATTENDED ? 'success' : 'warning'),
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i', 'America/Mexico_City')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(ContactRequest::STATUSES),
                SelectFilter::make('source')->label('Sitio')->options(ContactRequest::SOURCES),
            ])
            ->recordActions([
                Action::make('whatsapp')
                    ->label('WhatsApp')
                    ->icon('heroicon-o-chat-bubble-oval-left')
                    ->color('success')
                    ->url(fn (ContactRequest $record) => $record->whatsappUrl(), shouldOpenInNewTab: true)
                    ->visible(fn (ContactRequest $record) => $record->whatsappUrl() !== null),
                Action::make('attend')
                    ->label('Marcar atendido')
                    ->icon('heroicon-o-check')
                    ->visible(fn (ContactRequest $record) => $record->status === ContactRequest::NEW)
                    ->action(function (ContactRequest $record) {
                        $record->markAttended();
                        SuperAdminAuditLog::record(
                            'contact.attended',
                            "Atendió el contacto de {$record->name}",
                            properties: ['contact_request_id' => $record->id],
                        );
                        Notification::make()->title('Contacto marcado como atendido')->success()->send();
                    }),
            ]);
    }

    private static function size(ContactRequest $record): string
    {
        $parts = array_filter([
            $record->employees ? "{$record->employees} empleados" : null,
            $record->offices ? "{$record->offices} oficina(s)" : null,
        ]);

        return implode(' · ', $parts);
    }
}
