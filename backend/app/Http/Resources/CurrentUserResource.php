<?php

namespace App\Http\Resources;

use App\Enums\CompanyStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\BonusRule;
use App\Models\Employee;
use App\Models\Office;
use App\Models\User;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class CurrentUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $company = $this->company;
        // Mientras elige plan, la empresa aún no tiene base (ni empleados)
        $employee = $company->database ? $this->employee() : null;
        $images = new class { use functions; };

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->primaryRole()->value,
            'role_label' => $this->primaryRole()->label(),
            // Contraseña temporal: debe cambiarla y crear su PIN antes de seguir
            'must_change_password' => (bool) $this->must_change_password,
            // Publicidad en la app (plan Free); ad_free_until = días sin anuncios ganados
            'show_ads' => $this->seesAds(),
            'ad_free_until' => $this->ad_free_until?->isFuture() ? $this->ad_free_until : null,
            // Dueño y administradores pueden calificar AsistControl
            'can_rate' => $this->is_owner || $this->hasRole(Role::Admin->value),
            'permissions' => $this->is_owner
                ? array_map(fn (Permission $permission) => $permission->value, Permission::cases())
                : $this->getAllPermissions()->pluck('name'),
            // Foto de la cuenta; null si todavía no tiene
            'avatar_url' => $images->imageUrl('web.sesion.perfil.avatar.ver', $this->avatar_path),
            'employee' => $employee ? [
                'id' => $employee->id,
                'name' => $employee->fullName(),
                'employee_code' => $employee->employee_code,
                // Desde cuándo hay datos suyos: la app no deja pedir ni ver días anteriores (null = aún no checa)
                'tracked_since' => $employee->trackedSince()?->toDateString(),
                'area_id' => $employee->area_id,
                'office_id' => $employee->office_id,
                // La app muestra la oficina asignada en la pantalla de checada
                'office' => $employee->office?->only(['id', 'name', 'timezone']),
                'shift_id' => $employee->shift_id,
                'has_pin' => $employee->pin_hash !== null,
                // La app oculta "Bonos" si no hay ninguno que pueda ver
                'has_visible_bonuses' => $company->moduleAvailable('bonuses') && BonusRule::query()
                    ->where('kind', BonusRule::KIND_BONUS)
                    ->where('is_active', true)
                    ->where('visible_to_employees', true)
                    ->get()
                    ->contains(fn (BonusRule $rule) => $rule->appliesTo($employee->id)),
            ] : null,
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'logo_url' => $images->imageUrl('web.empresa.logo.ver', $company->logo_path),
                // Color de la app móvil (null = índigo de AsistControl)
                'brand_color' => $company->brand_color,
                'code' => $company->code,
                // Las que ya traen sus códigos (se fijan la primera vez); sin base aún, las del nombre
                'employee_code_prefix' => $company->database
                    ? $images->employeeCodePrefixFor($company)
                    : $images->employeeCodePrefix($company->name, $company->code),
                'timezone' => $company->timezone,
                // Pre-nómina y reportes no van antes de esta fecha
                'started_on' => $company->startedOn()->toDateString(),
                'status' => $company->status->value,
                'status_label' => $company->status->label(),
                'plan' => $company->plan->name,
                'plan_slug' => $company->plan->slug,
                'billing_interval' => $company->billing_interval,
                'onboarding' => $company->status === CompanyStatus::Onboarding,
                'trial_ends_at' => $company->trial_ends_at,
                'past_due_since' => $company->past_due_since,
                // Tarjeta del plan en el menú: próxima renovación o fin del plan cancelado
                'renews_at' => $company->renews_at,
                'plan_ends_at' => $company->plan_ends_at,
                // Módulos que el panel muestra (plan + switches del dueño)
                'modules' => $company->availableModules(),
                // Módulos que trae el plan, aunque el dueño los tenga apagados
                'plan_modules' => $company->plan->modules ?? [],
                'employees_can_use_web' => $company->employees_can_use_web,
                'payroll_enabled' => $company->moduleAvailable('payroll'),
                'bonuses_enabled' => $company->moduleAvailable('bonuses'),
                // Ajustes de bonos y pre-nómina (pantalla Configuración)
                'deduct_seventh_day' => (bool) $company->deduct_seventh_day,
                // Meta de asistencia diaria (%): el inicio marca los días debajo
                'attendance_goal' => (int) ($company->attendance_goal ?? 90),
                // Foto del lugar de trabajo al checar: días que se guarda (0 = su plan no la incluye)
                'punch_photo_days' => $company->punchPhotoDays(),
                'limits' => [
                    'employees' => $company->employeeLimit(),
                    'offices' => $company->officeLimit(),
                ],
            ],
            // Clima del encabezado: el empleado ve el de su oficina; dueño/admin
            // lo usan de respaldo si niegan la geolocalización del navegador.
            'weather_location' => $company->database ? $this->weatherLocation($employee) : null,
        ];
    }

    /**
     * Oficina del empleado (si tiene coordenadas) o, si no, la primera oficina
     * de la empresa con coordenadas (la principal primero).
     *
     * @return array{latitude: float, longitude: float, place: string}|null
     */
    private function weatherLocation(?Employee $employee): ?array
    {
        $office = $employee?->office_id ? Office::query()->find($employee->office_id) : null;

        if (! $office?->hasLocation()) {
            $office = Office::query()
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();
        }

        return $office ? [
            'latitude' => $office->latitude,
            'longitude' => $office->longitude,
            'place' => $office->name,
        ] : null;
    }
}
