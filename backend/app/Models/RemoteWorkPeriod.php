<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemoteWorkPeriod extends Model{
    use Auditable, BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'remote_work_periods';
    protected $fillable = [
        'employee_id',
        'starts_on',
        'ends_on',
        'weekdays',
        'reason',
    ];
    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'weekdays' => 'array',
    ];

    public function employee(): BelongsTo{
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
