<?php

namespace App\Filament\Resources\EmailCampaigns;

use App\Mail\notificacion\mailCampania;
use App\Models\EmailCampaign;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// "Enviarme una prueba" y "Enviar": en la tabla y en la página de edición
class CampaignActions
{
    public static function test(?\Closure $before = null): Action
    {
        return Action::make('sendTest')
            ->label('Enviarme una prueba')
            ->icon(Heroicon::OutlinedBeaker)
            ->color('gray')
            ->action(function (EmailCampaign $record, $livewire) use ($before) {
                if ($before) {
                    $before($livewire);
                    $record->refresh();
                }

                $admin = Auth::guard('super_admin')->user();
                // Las variables se llenan con un dueño real si hay; si no, con datos de ejemplo
                $sample = $record->recipients()->with('company.plan')->first()
                    ?? new User(['name' => $admin->name, 'email' => $admin->email]);

                try {
                    Mail::to($admin->email)->send(new mailCampania((object) [
                        'subject' => '[Prueba] '.$record->subjectFor($sample),
                        'html' => $record->renderFor($sample),
                        'unsubscribeUrl' => '#',
                    ]));
                    Notification::make()->success()->title("Prueba enviada a {$admin->email}")->send();
                } catch (\Throwable $th) {
                    Log::warning('Campaña: falló la prueba', ['campaign' => $record->id, 'error' => $th->getMessage()]);
                    Notification::make()->danger()->title('No se pudo enviar la prueba')->body($th->getMessage())->send();
                }
            });
    }

    public static function send(?\Closure $before = null): Action
    {
        return Action::make('send')
            ->label('Enviar')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->visible(fn (EmailCampaign $record) => $record->isDraft())
            ->requiresConfirmation()
            ->modalHeading('Enviar correo masivo')
            ->modalDescription(fn (EmailCampaign $record) => 'Se enviará «'.$record->subject.'» a '
                .number_format($record->recipients()->count()).' dueños de empresa. No se puede deshacer.')
            ->modalSubmitActionLabel('Sí, enviar')
            ->action(function (EmailCampaign $record, $livewire) use ($before) {
                if ($before) {
                    $before($livewire);
                    $record->refresh();
                }

                if (blank($record->html)) {
                    Notification::make()->danger()->title('Diseña el correo antes de enviarlo')->send();

                    return;
                }

                $total = $record->send();
                Notification::make()->success()
                    ->title($total ? "Enviando a {$total} dueños" : 'No hay destinatarios con esos filtros')
                    ->body($total ? 'Se envían en segundo plano; el avance se ve en la lista. Necesita el worker de colas (queue:work).' : null)
                    ->send();
            });
    }
}
