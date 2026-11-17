<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model{
    use BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'payroll_items';
    protected $fillable = [
        'payroll_period_id',
        'employee_id',
        'data',
        'total',
    ];
    protected $casts = [
        'data' => 'array',
        'total' => 'decimal:2',
    ];

    public function period(): BelongsTo{
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }
}
