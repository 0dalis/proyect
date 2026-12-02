<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Día especial que define RH: remote = se trabaja desde casa (toda la empresa
 * o algunas oficinas, p. ej. por una manifestación); office = los empleados
 * remotos deben ir a la oficina.
 */
class CompanyDay extends Model{
    use Auditable, BelongsToCompany;

    public const REMOTE = 'remote';

    public const OFFICE = 'office';

    protected $connection = 'tenant';
    protected $table = 'company_days';
    protected $fillable = [
        'date',
        'mode',
        'reason',
        'office_ids',
        'created_by',
    ];
    protected $casts = [
        'date' => 'date:Y-m-d',
        'office_ids' => 'array',
    ];

    public function appliesToOffice(?int $officeId): bool{
        return $this->office_ids === null || in_array($officeId, array_map('intval', $this->office_ids), true);
    }

    /** Día especial que le toca a esa oficina en esa fecha (el más reciente si hay varios). */
    public static function forOffice(?int $officeId, Carbon $date): ?self{
        return self::query()
            ->whereDate('date', $date->toDateString())
            ->latest('id')
            ->get()
            ->first(fn (self $day) => $day->appliesToOffice($officeId));
    }
}
