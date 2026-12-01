<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Jobs\SendCampaignEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

// Correo masivo a dueños de empresa, diseñado en el editor visual del Super Admin
class EmailCampaign extends Model{
    public const DRAFT = 'draft';
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const STATUSES = [
        self::DRAFT => 'Borrador',
        self::SENDING => 'Enviando',
        self::SENT => 'Enviada',
    ];

    // Variables que se reemplazan por destinatario
    public const VARIABLES = [
        '{nombre}' => 'Nombre del dueño',
        '{empresa}' => 'Nombre de la empresa',
        '{plan}' => 'Plan actual',
        '{baja}' => 'Enlace para dejar de recibir estos correos',
    ];

    protected $connection = 'central';
    protected $table = 'email_campaigns';
    protected $fillable = [
        'name',
        'subject',
        'html',
        'design',
        'plan_ids',
        'statuses',
        'created_by',
    ];
    protected $casts = [
        'plan_ids' => 'array',
        'statuses' => 'array',
        'recipients_count' => 'integer',
        'sent_count' => 'integer',
        'failed_count' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function isDraft(): bool{
        return $this->status === self::DRAFT;
    }

    /**
     * Encola un correo por destinatario. Solo una vez: si dos personas le dan
     * "Enviar" al mismo tiempo, la segunda no hace nada. Devuelve cuántos encoló.
     */
    public function send(): int{
        $claimed = self::query()->whereKey($this->id)->where('status', self::DRAFT)
            ->update(['status' => self::SENDING, 'sent_count' => 0, 'failed_count' => 0]);

        if (! $claimed) {
            return 0;
        }

        $total = 0;
        $this->recipients()->select('users.id')->chunkById(500, function ($users) use (&$total) {
            foreach ($users as $user) {
                SendCampaignEmail::dispatch($this->id, $user->id);
                $total++;
            }
        }, 'users.id', 'id');

        $this->forceFill(['status' => self::SENT, 'recipients_count' => $total, 'sent_at' => now()])->save();

        return $total;
    }

    /**
     * Dueños con correo confirmado que no se dieron de baja, de empresas que
     * cumplen los filtros (nunca las que están en eliminación).
     *
     * @return Builder<User>
     */
    public function recipients(): Builder{
        return self::recipientsFor($this->plan_ids ?? [], $this->statuses ?? []);
    }

    /** @return Builder<User> */
    public static function recipientsFor(array $planIds, array $statuses): Builder{
        return User::query()
            ->where('is_owner', true)
            ->whereNotNull('email_verified_at')
            ->whereNull('blocked_at')
            ->whereNull('marketing_unsubscribed_at')
            ->whereHas('company', fn (Builder $company) => $company
                ->where('status', '!=', CompanyStatus::DeletionPending->value)
                ->when($planIds, fn ($q) => $q->whereIn('plan_id', $planIds))
                ->when($statuses, fn ($q) => $q->whereIn('status', $statuses)));
    }

    /** HTML para un destinatario: variables reemplazadas (escapadas) y enlace de baja asegurado. */
    public function renderFor(User $user): string{
        $unsubscribe = self::unsubscribeUrl($user);
        // El editor codifica las llaves dentro de los href
        $html = str_ireplace('%7Bbaja%7D', '{baja}', (string) $this->html);

        // Si el diseño no trae {baja}, se agrega un pie con el enlace
        if (! str_contains($html, '{baja}')) {
            $footer = '<p style="font-family:Arial,sans-serif;font-size:12px;color:#9ca3af;text-align:center;margin:24px 0">'
                .'¿No quieres recibir estos correos? <a href="{baja}" style="color:#9ca3af">Darte de baja</a></p>';
            $html = str_contains($html, '</body>') ? str_replace('</body>', $footer.'</body>', $html) : $html.$footer;
        }

        return strtr($html, [
            '{nombre}' => e($user->name),
            '{empresa}' => e($user->company?->name ?? ''),
            '{plan}' => e($user->company?->plan?->name ?? ''),
            '{baja}' => e($unsubscribe),
        ]);
    }

    public function subjectFor(User $user): string{
        return strtr($this->subject, [
            '{nombre}' => $user->name,
            '{empresa}' => $user->company?->name ?? '',
            '{plan}' => $user->company?->plan?->name ?? '',
        ]);
    }

    public static function unsubscribeUrl(User $user): string{
        return URL::signedRoute('correo.baja', ['user' => $user->id]);
    }
}
