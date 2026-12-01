<?php

namespace Database\Seeders;

use App\Traits\functions;
use App\Enums\PlanModule;
use App\Models\Plan;
use App\Models\SuperAdmin;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

/**
 * Planes, permisos, ajustes globales y super admin.
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        SystemSetting::put('trial_days', 14);
        (new class { use functions; })->ensurePermissionsExist();

        SuperAdmin::query()->updateOrCreate(
            ['email' => 'superadmin@asistcontrol.test'],
            ['name' => 'Super Admin', 'password' => 'password'],
        );

        foreach ($this->plans() as $order => $plan) {
            Plan::query()->updateOrCreate(['slug' => $plan['slug']], [...$plan, 'sort_order' => $order]);
        }
    }

    private function plans(): array
    {
        return [
            [
                'name' => 'Free', 'slug' => 'free', 'database_tier' => 'basic', 'monthly_price' => 0,
                'description' => 'Para probar con un equipo pequeño.',
                'included_employees' => 5, 'included_offices' => 1,
                'features' => ['Asistencia por app y kiosko', 'Credenciales con QR', 'Reportes básicos'],
                // Avisos y notificaciones push son de Plus y Premium
                'modules' => ['events', 'kiosks', 'reports', 'audit'],
            ],
            [
                // Oficinas null = ilimitadas: solo sirven para la geocerca; se cobra por empleados
                'name' => 'Básico', 'slug' => 'basico', 'database_tier' => 'basic', 'monthly_price' => 399,
                'description' => 'Control de asistencia completo para pymes.',
                'included_employees' => 25, 'included_offices' => null,
                'features' => ['Todo lo de Free', 'Vacaciones y permisos', 'Geocerca opcional por turno', 'Sin publicidad en la app'],
                'modules' => ['events', 'kiosks', 'reports', 'audit'],
            ],
            [
                'name' => 'Plus', 'slug' => 'plus', 'database_tier' => 'plus', 'monthly_price' => 699,
                'description' => 'Avisos, pre-nómina y bonos.',
                'included_employees' => 60, 'included_offices' => null,
                'features' => ['Todo lo de Básico', 'Avisos y notificaciones push', 'Pre-nómina y bonos', 'Base de datos Plus (separada de Free/Básico)'],
                'modules' => PlanModule::values(),
            ],
            [
                'name' => 'Premium', 'slug' => 'premium', 'database_tier' => 'premium', 'monthly_price' => 1299,
                'description' => 'Base de datos dedicada para tu empresa.',
                'included_employees' => 150, 'included_offices' => null,
                'features' => ['Todo lo de Plus', 'Base de datos dedicada', 'Soporte prioritario'],
                'modules' => PlanModule::values(),
            ],
        ];
    }
}
