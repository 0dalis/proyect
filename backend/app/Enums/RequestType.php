<?php

namespace App\Enums;

enum RequestType: string
{
    case Justification = 'justification';
    case LateArrival = 'late_arrival';
    case EarlyDeparture = 'early_departure';
    case Vacation = 'vacation';
    // Permiso con goce de sueldo (el valor 'leave' se conserva por los registros existentes)
    case Leave = 'leave';
    // Sin goce: no es falta para bonos, pero descuenta el día en pre-nómina
    case LeaveUnpaid = 'leave_unpaid';
    // Días de home office dentro del cupo mensual; al aprobarse se vuelven periodo remoto
    case HomeOffice = 'home_office';

    public function label(): string
    {
        return match ($this) {
            self::Justification => 'Justificación',
            self::LateArrival => 'Aviso de llegada tarde',
            self::EarlyDeparture => 'Salida anticipada',
            self::Vacation => 'Vacaciones',
            self::Leave => 'Permiso con goce',
            self::LeaveUnpaid => 'Permiso sin goce',
            self::HomeOffice => 'Home office',
        };
    }
}
