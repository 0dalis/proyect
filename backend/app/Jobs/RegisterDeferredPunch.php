<?php

namespace App\Jobs;

use App\Enums\AttendanceChannel;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Checada que llegó mientras la empresa se copiaba a su base dedicada.
 * Espera a que termine la copia y la registra en la base nueva con la hora
 * en que realmente se checó.
 */
class RegisterDeferredPunch implements ShouldQueue
{
    use Queueable, functions;

    /** Segundos entre reintentos mientras la copia sigue en curso. */
    public const RETRY_SECONDS = 30;

    /**
     * @param  array{latitude?: float|null, longitude?: float|null, accuracy?: float|null, device_id?: int|null, kiosk_id?: int|null, photo_path?: string|null}  $context
     */
    public function __construct(
        public int $companyId,
        public int $employeeId,
        public AttendanceChannel $channel,
        public array $context,
        public string $recordedAt,
    ) {
        $this->onQueue('deferred-punches');
    }

    /**
     * Foto que la app subió mientras la checada seguía en cola.
     */
    public static function photoKey(int $companyId, string $clientUuid): string
    {
        return "punch-photo:{$companyId}:{$clientUuid}";
    }

    private function attachPendingPhoto(AttendanceRecord $record): void
    {
        $uuid = $this->context['client_uuid'] ?? null;

        if (! $uuid || $record->photo_path) {
            return;
        }

        $pending = Cache::pull(self::photoKey($this->companyId, $uuid));

        if (($pending['employee_id'] ?? null) === $record->employee_id) {
            $record->forceFill(['photo_path' => $pending['path']])->save();
        }
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(2);
    }

    public function handle(TenantManager $tenants): void
    {
        if ($tenants->isMoving($this->companyId)) {
            $this->release(self::RETRY_SECONDS);

            return;
        }

        // Se recarga: después de la copia ya apunta a la base nueva
        $company = Company::query()->findOrFail($this->companyId);

        $tenants->run($company, function () {
            $employee = Employee::query()->find($this->employeeId);

            if (! $employee) {
                return;
            }

            try {
                $record = $this->registerAttendance($employee, $this->channel, [...$this->context, 'confirm_early_leave' => null], Carbon::parse($this->recordedAt));
                $this->attachPendingPhoto($record);
            } catch (ValidationException $e) {
                // Mismas reglas que una checada normal; si no pasa, no hay a quién avisarle
                Log::warning('Checada diferida rechazada', [
                    'company_id' => $this->companyId,
                    'employee_id' => $this->employeeId,
                    'errors' => $e->errors(),
                ]);
            }
        });
    }
}
