<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Plan;
use App\Models\User;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class companySettingsController extends Controller{
    use functions;

    public function update(Request $request){
        abort_unless($request->user()->is_owner, 403, 'Solo el dueño puede cambiar la configuración de la empresa.');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'employees_can_use_web' => ['sometimes', 'boolean'],
            // Séptimo día proporcional por falta injustificada (LFT art. 69)
            'deduct_seventh_day' => ['sometimes', 'boolean'],
            'timezone' => ['sometimes', 'timezone:all'],
            // Color de la app móvil de los empleados; null vuelve al de AsistControl
            'brand_color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [
            'brand_color.regex' => 'Elige un color válido (#RRGGBB).',
        ]);

        $company = $request->user()->company;

        $before = $company->only(array_keys($data));
        $company->update($data);

        $changes = collect($data)
            ->filter(fn ($value, $field) => $before[$field] != $value)
            ->map(fn ($value, $field) => ['old' => $before[$field], 'new' => $value])
            ->all();

        if ($changes) {
            $this->logActivity('settings_changed', description: 'Cambió la configuración de la empresa', changes: $changes);
        }

        return response()->json($company->only(array_keys($data)));
    }

    // Logotipo del sidebar: cualquier usuario lo ve, solo el dueño lo cambia
    public function logo(Request $request){
        $response = $this->imageResponse($request->user()->company->logo_path);

        abort_if($response === null, 404);

        return $response;
    }

    public function updateLogo(Request $request){
        abort_unless($request->user()->is_owner, 403, 'Solo el dueño puede cambiar el logotipo.');

        $data = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ], [
            'photo.required' => 'Selecciona una imagen.',
            'photo.image' => 'El logotipo debe ser una imagen.',
            'photo.mimes' => 'Usa una imagen JPG, PNG o WebP.',
            'photo.max' => 'El logotipo no puede pesar más de 2 MB.',
        ]);

        $company = $request->user()->company;

        $company->forceFill([
            'logo_path' => $this->storeImage($data['photo'], $company->id, 'logos', $company->logo_path),
        ])->save();

        $this->logActivity('settings_changed', description: 'Cambió el logotipo de la empresa');

        return response()->json([
            'message' => 'Logotipo actualizado.',
            'logo_url' => $this->imageUrl('web.empresa.logo.ver', $company->logo_path),
        ]);
    }

    public function destroyLogo(Request $request){
        abort_unless($request->user()->is_owner, 403, 'Solo el dueño puede quitar el logotipo.');

        $company = $request->user()->company;

        $this->deleteImage($company->logo_path);
        $company->forceFill(['logo_path' => null])->save();

        $this->logActivity('settings_changed', description: 'Quitó el logotipo de la empresa');

        return response()->json([
            'message' => 'Logotipo eliminado.',
            'logo_url' => null,
        ]);
    }

    // Plan contratado, consumo contra los límites y mensualidad estimada
    public function subscription(Request $request){
        abort_unless($request->user()->is_owner || $request->user()->hasRole('admin'), 403);

        $company = $request->user()->company->load('plan');

        return response()->json([
            'plan' => [
                ...$company->plan->only(['name', 'slug', 'monthly_price', 'modules']),
                'yearly_price' => $company->plan->yearlyPrice(),
                'is_free' => $company->plan->isFree(),
            ],
            'billing_interval' => $company->billing_interval,
            'past_due_since' => $company->past_due_since,
            'database_tier' => $company->plan->database_tier->label(),
            'status' => $company->status->value,
            'status_label' => $company->status->label(),
            'trial_ends_at' => $company->trial_ends_at,
            // hint: qué hacer al llegar al límite (subir de plan o plan a la medida)
            'usage' => [
                'employees' => ['used' => Employee::query()->where('status', EmployeeStatus::Active)->count(), 'limit' => $company->employeeLimit(),
                    'locked' => count($this->planSeatsLockedEmployeeIds($company)), 'hint' => $company->upgradeHint('employees')],
                'offices' => ['used' => Office::query()->count(), 'limit' => $company->officeLimit(), 'hint' => $company->upgradeHint('offices')],
            ],
            // Informativo: los usuarios de la app no tienen límite propio
            'app_users' => User::query()->where('company_id', $company->id)->whereNotNull('employee_id')
                ->where('app_access', true)->whereNull('blocked_at')->count(),
            'monthly_price' => $company->estimatedMonthlyPrice(),
            'payment_method' => $company->pm_last_four ? "{$company->pm_type} •••• {$company->pm_last_four}" : null,
            'available_plans' => Plan::query()->where('is_active', true)->where('is_public', true)->orderBy('sort_order')
                ->get(['name', 'slug', 'monthly_price', 'included_employees', 'included_offices']),
        ]);
    }
}
