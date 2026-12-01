<?php

namespace App\Tenancy;

use App\Enums\DatabaseTier;
use App\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class TenantManager
{
    /**
     * Tablas intermedias sin company_id; se copian y se borran por la llave
     * de su tabla principal.
     */
    public const PIVOTS = [
        'area_manager' => ['employee_id', 'employees'],
        'announcement_employee' => ['announcement_id', 'announcements'],
    ];

    /** Tope de la marca "migrando", por si el proceso muere a medias. */
    private const MOVING_TTL_MINUTES = 30;

    private ?Company $current = null;

    public function current(): ?Company
    {
        return $this->current;
    }

    public function currentOrFail(): Company
    {
        return $this->current ?? throw new RuntimeException('No hay una empresa activa.');
    }

    /**
     * Apunta la conexión "tenant" a la base de la empresa y la marca como activa.
     */
    public function connect(Company $company): void
    {
        if ($company->database === null) {
            throw new RuntimeException("La empresa {$company->id} no tiene base de datos asignada.");
        }

        if (config('database.connections.tenant.database') !== $company->database) {
            config(['database.connections.tenant.database' => $company->database]);
            DB::purge('tenant');
        }

        $this->current = $company;
        setPermissionsTeamId($company->id);
    }

    public function forget(): void
    {
        $this->current = null;
        setPermissionsTeamId(null);
    }

    /**
     * Ejecuta un callback dentro del contexto de otra empresa y restaura el anterior.
     */
    public function run(Company $company, callable $callback): mixed
    {
        $previous = $this->current;
        $this->connect($company);

        try {
            return $callback($company);
        } finally {
            $previous ? $this->connect($previous) : $this->forget();
        }
    }

    public function databaseNameFor(Company $company): string
    {
        $prefix = config('tenancy.database_prefix');

        return match ($company->plan->database_tier) {
            DatabaseTier::Basic => $prefix.'pool_basic',
            DatabaseTier::Plus => $prefix.'pool_plus',
            DatabaseTier::Premium => $prefix.'tenant_'.$company->id,
        };
    }

    /**
     * Asigna la base según el plan, la crea si no existe y corre las migraciones de empresa.
     */
    public function provision(Company $company): void
    {
        $database = $this->databaseNameFor($company);

        $this->createAndMigrate($database);

        $company->forceFill(['database' => $database])->save();

        $this->connect($company);
    }

    /**
     * Pasa a su base dedicada a una empresa Premium que sigue en un pool,
     * conservando los IDs. Lo corre el job de la ventana programada.
     * Si algo falla, la base nueva se borra y la empresa sigue en el pool.
     */
    public function moveToDedicated(Company $company): bool
    {
        $source = $company->database;
        $target = $this->databaseNameFor($company);

        if (! $this->pendingDedicatedMove($company)) {
            return false;
        }

        $previous = $this->current;

        try {
            $this->createAndMigrate($target);
            $this->copyCompanyRows($company, $source, $target);
        } catch (Throwable $e) {
            DB::purge('tenant');
            DB::connection('central')->statement("DROP DATABASE IF EXISTS `{$target}`");
            $this->restore($previous, $company);

            throw $e;
        }

        // El pool deja de tener las filas de la empresa (aún apunta a $source)
        $this->deleteCompanyRows($company);

        $company->forceFill(['database' => $target])->save();
        $this->restore($previous, $company);

        return true;
    }

    /**
     * ¿Le toca pasar a su base dedicada en la próxima ventana?
     */
    public function pendingDedicatedMove(Company $company): bool
    {
        return $company->database !== null
            && $company->plan->database_tier === DatabaseTier::Premium
            && $company->database !== $this->databaseNameFor($company);
    }

    /**
     * Próxima ventana semanal de companies:move-to-dedicated (config tenancy.move_window).
     */
    public function nextMoveWindow(): Carbon
    {
        ['day' => $day, 'time' => $time, 'timezone' => $timezone] = config('tenancy.move_window');
        [$hour, $minute] = array_map('intval', explode(':', $time));

        $next = now($timezone)->setTime($hour, $minute);
        while ($next->dayOfWeek !== $day || $next->isPast()) {
            $next->addDay();
        }

        return $next;
    }

    /**
     * Borra las filas de la empresa en una base compartida; las demás empresas no se tocan.
     */
    public function deleteCompanyRows(Company $company): void
    {
        $this->run($company, function () use ($company) {
            $db = DB::connection('tenant');
            $schema = Schema::connection('tenant');
            $db->statement('SET FOREIGN_KEY_CHECKS=0');

            try {
                foreach (self::PIVOTS as $pivot => [$column, $parent]) {
                    if ($schema->hasTable($pivot)) {
                        $db->table($pivot)
                            ->whereIn($column, $db->table($parent)->where('company_id', $company->id)->select('id'))
                            ->delete();
                    }
                }

                foreach ($this->companyTables() as $table) {
                    $db->table($table)->where('company_id', $company->id)->delete();
                }
            } finally {
                $db->statement('SET FOREIGN_KEY_CHECKS=1');
            }
        });
    }

    /**
     * Mientras se copia la base, las checadas se encolan y el resto de las
     * escrituras responde 503 (ver InitializeTenancy y los controladores de checada).
     */
    public function isMoving(Company|int $company): bool
    {
        return Cache::has($this->movingKey($company));
    }

    public function markMoving(Company|int $company): void
    {
        Cache::put($this->movingKey($company), true, now()->addMinutes(self::MOVING_TTL_MINUTES));
    }

    public function clearMoving(Company|int $company): void
    {
        Cache::forget($this->movingKey($company));
    }

    private function movingKey(Company|int $company): string
    {
        return 'tenant-moving:'.($company instanceof Company ? $company->id : $company);
    }

    /**
     * Corre las migraciones de empresa en una base existente, sin reasignar a
     * nadie (lo usa tenants:migrate). provision() no sirve ahí: apunta la
     * empresa a la base de su plan sin copiar datos.
     */
    public function migrateDatabase(string $database): void
    {
        $previous = $this->current;
        $this->createAndMigrate($database);
        $previous ? $this->connect($previous) : $this->forget();
    }

    private function createAndMigrate(string $database): void
    {
        DB::connection('central')->statement(
            "CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );

        config(['database.connections.tenant.database' => $database]);
        DB::purge('tenant');

        Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => config('tenancy.migrations_path'),
            '--force' => true,
        ]);
    }

    /**
     * Copia dentro del mismo servidor (INSERT ... SELECT) conservando los IDs,
     * y confirma que cada tabla quedó con el mismo número de filas.
     */
    private function copyCompanyRows(Company $company, string $source, string $target): void
    {
        config(['database.connections.tenant.database' => $target]);
        DB::purge('tenant');
        $db = DB::connection('tenant');
        $tables = $this->companyTables();

        $copy = function (string $table, string $where, array $bindings) use ($db, $source, $target): void {
            $columns = implode(', ', array_map(
                fn (string $column) => "`{$column}`",
                Schema::connection('tenant')->getColumnListing($table),
            ));

            $db->insert(
                "INSERT INTO `{$target}`.`{$table}` ({$columns}) SELECT {$columns} FROM `{$source}`.`{$table}` WHERE {$where}",
                $bindings,
            );

            $expected = (int) $db->selectOne("SELECT COUNT(*) AS total FROM `{$source}`.`{$table}` WHERE {$where}", $bindings)->total;
            $copied = $db->table($table)->count();

            if ($expected !== $copied) {
                throw new RuntimeException("La copia de {$table} quedó incompleta ({$copied} de {$expected}).");
            }
        };

        $db->statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($tables as $table) {
                $copy($table, '`company_id` = ?', [$company->id]);
            }

            foreach (self::PIVOTS as $pivot => [$column, $parent]) {
                $copy($pivot, "`{$column}` IN (SELECT `id` FROM `{$source}`.`{$parent}` WHERE `company_id` = ?)", [$company->id]);
            }
        } finally {
            $db->statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /**
     * Tablas con company_id de la base a la que apunta la conexión tenant.
     *
     * @return list<string>
     */
    private function companyTables(): array
    {
        $schema = Schema::connection('tenant');

        // Sin esquema, MySQL lista las tablas de todas las bases del servidor
        return array_values(array_filter(
            $schema->getTableListing($schema->getConnection()->getDatabaseName(), schemaQualified: false),
            fn (string $table) => $table !== 'migrations' && $schema->hasColumn($table, 'company_id'),
        ));
    }

    /**
     * Vuelve a la empresa que estaba activa antes de mover (con su base nueva si era la misma).
     */
    private function restore(?Company $previous, Company $moved): void
    {
        DB::purge('tenant');
        config(['database.connections.tenant.database' => null]);

        match (true) {
            $previous === null => $this->forget(),
            $previous->is($moved) => $this->connect($moved),
            default => $this->connect($previous),
        };
    }
}
