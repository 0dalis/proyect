<?php

namespace Tests\Feature;

use App\Jobs\GenerateBadgeSheets;
use App\Models\SuperAdmin;
use Database\Seeders\DemoCompanySeeder;
use Database\Seeders\DemoHistorySeeder;
use Database\Seeders\DemoTodaySeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SeedersTest extends TestCase
{
    /** Como en el servidor: en producción db:seed pide confirmar si no lleva --force. */
    private function seedForced(string $seeder): void
    {
        $this->artisan('db:seed', ['--class' => $seeder, '--force' => true])->run();
    }

    public function test_running_the_platform_seeder_again_keeps_the_super_admin_password(): void
    {
        $admin = SuperAdmin::query()->where('email', 'superadmin@asistcontrol.test')->firstOrFail();
        $admin->update(['password' => 'otra-contraseña-larga']);

        $this->seed(PlatformSeeder::class);

        $this->assertTrue(Hash::check('otra-contraseña-larga', $admin->fresh()->password));
    }

    public function test_in_production_only_the_configured_super_admin_is_created(): void
    {
        SuperAdmin::query()->delete();
        $this->app['env'] = 'production';

        $this->seedForced(PlatformSeeder::class);
        $this->assertSame(0, SuperAdmin::query()->count());

        config(['app.superadmin_email' => 'dueno@asistcontrol.mx', 'app.superadmin_password' => 'una-contraseña-real']);
        $this->seedForced(PlatformSeeder::class);
        $this->assertSame(['dueno@asistcontrol.mx'], SuperAdmin::query()->pluck('email')->all());
    }

    public function test_demo_seeders_refuse_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        foreach ([DemoCompanySeeder::class, DemoHistorySeeder::class, DemoTodaySeeder::class] as $seeder) {
            try {
                $this->seedForced($seeder);
                $this->fail("{$seeder} corrió en producción");
            } catch (RuntimeException $e) {
                $this->assertSame('Este seeder es solo para desarrollo.', $e->getMessage());
            }
        }
    }

    public function test_long_jobs_use_the_long_queue_connection(): void
    {
        config(['queue.long' => 'redis-long']);

        $this->assertSame('redis-long', (new GenerateBadgeSheets(1, 'token', [], 'portrait'))->connection);
        $this->assertSame(1900, config('queue.connections.redis-long.retry_after'));
    }
}
