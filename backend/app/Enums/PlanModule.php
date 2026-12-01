<?php

namespace App\Enums;

/**
 * Módulos que un plan puede incluir. El Super Admin los marca en Planes;
 * la API los exige con el middleware `module:<valor>` y el panel oculta su menú.
 * Agregar un módulo = un caso aquí + `module:` en sus rutas y en navigation.ts.
 */
enum PlanModule: string
{
    case Payroll = 'payroll';
    case Bonuses = 'bonuses';
    case Announcements = 'announcements';
    case Events = 'events';
    case Kiosks = 'kiosks';
    case Reports = 'reports';
    case ScheduledReports = 'scheduled_reports';
    case Audit = 'audit';

    public function label(): string
    {
        return match ($this) {
            self::Payroll => 'Pre-nómina',
            self::Bonuses => 'Bonos y prestaciones',
            self::Announcements => 'Avisos y notificaciones',
            self::Events => 'Eventos',
            self::Kiosks => 'Kioskos',
            self::Reports => 'Reportes',
            self::ScheduledReports => 'Reportes programados por correo',
            self::Audit => 'Bitácora',
        };
    }

    /** @return array<string, string> valor => etiqueta, para los checkboxes de Filament */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $module) => [$module->value => $module->label()])->all();
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
