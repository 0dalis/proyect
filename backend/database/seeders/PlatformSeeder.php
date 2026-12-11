<?php

namespace Database\Seeders;

use App\Traits\functions;
use App\Enums\PlanModule;
use App\Models\Plan;
use App\Models\SuperAdmin;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

/**
 * Planes, permisos, ajustes globales y super admin. Es el único seeder para producción:
 *   php artisan db:seed --class=PlatformSeeder --force
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        SystemSetting::put('trial_days', 14);
        (new class { use functions; })->ensurePermissionsExist();

        $this->seedSuperAdmin();

        foreach ($this->plans() as $order => $plan) {
            Plan::query()->updateOrCreate(['slug' => $plan['slug']], [...$plan, 'sort_order' => $order]);
        }
    }

    /**
     * En local, la cuenta de prueba. En producción solo con SUPERADMIN_EMAIL y SUPERADMIN_PASSWORD.
     * firstOrCreate: volver a correr el seeder no le cambia la contraseña a nadie.
     */
    private function seedSuperAdmin(): void
    {
        $email = config('app.superadmin_email');
        $password = config('app.superadmin_password');

        if (! $email || ! $password) {
            if (app()->isProduction()) {
                $this->command?->warn('Sin SUPERADMIN_EMAIL/SUPERADMIN_PASSWORD: no se creó ningún Super Admin.');

                return;
            }
            [$email, $password] = ['superadmin@asistcontrol.test', 'password'];
        }

        SuperAdmin::query()->firstOrCreate(['email' => $email], ['name' => 'Super Admin', 'password' => $password]);
    }

    private function plans(): array
    {
        return [
            [
                'name' => 'Free', 'slug' => 'free', 'database_tier' => 'basic', 'monthly_price' => 0,
                'description' => 'Para probar con un equipo pequeño.',
                'included_employees' => 5, 'included_offices' => 1, 'punch_photo_days' => 0,
                'features' => ['Asistencia por app y kiosko', 'Credenciales con QR', 'Reportes básicos'],
                // Avisos y notificaciones push son de Plus y Premium
                'modules' => ['events', 'kiosks', 'reports', 'audit'],
            ],
            [
                // Oficinas null = ilimitadas: solo sirven para la geocerca; se cobra por empleados
                'name' => 'Básico', 'slug' => 'basico', 'database_tier' => 'basic', 'monthly_price' => 399,
                'description' => 'Control de asistencia completo para pymes.',
                'included_employees' => 25, 'included_offices' => null, 'punch_photo_days' => 120,
                'features' => ['Todo lo de Free', 'Vacaciones y permisos', 'Geocerca opcional por turno', 'Foto del lugar de trabajo al checar (se guarda 4 meses)', 'Sin publicidad en la app'],
                'modules' => ['events', 'kiosks', 'reports', 'audit'],
            ],
            [
                'name' => 'Plus', 'slug' => 'plus', 'database_tier' => 'plus', 'monthly_price' => 699,
                'description' => 'Avisos, pre-nómina y bonos.',
                'included_employees' => 60, 'included_offices' => null, 'punch_photo_days' => 120,
                'features' => ['Todo lo de Básico', 'Avisos y notificaciones push', 'Pre-nómina y bonos', 'Reportes programados por correo'],
                'modules' => PlanModule::values(),
            ],
            [
                'name' => 'Premium', 'slug' => 'premium', 'database_tier' => 'premium', 'monthly_price' => 1299,
                'description' => 'Para empresas con más personal.',
                'included_employees' => 150, 'included_offices' => null, 'punch_photo_days' => 365,
                'features' => ['Todo lo de Plus', 'Fotos de checada guardadas 1 año', 'Soporte prioritario'],
                'modules' => PlanModule::values(),
            ],
        ];
    }
}
